<?php

namespace Tests\Feature;

use App\Models\PenerimaanBarang;
use App\Models\PermintaanPersetujuan;
use App\Models\ReturPembelian;
use App\Models\ReturPenjualan;
use App\Models\User;
use App\Services\PersetujuanOperasiService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\DataGelombang2;
use Tests\TestCase;

class Gelombang2SecurityAkhirTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    public function test_a_note_approved_after_the_request_blocks_the_reversal_until_coretax_is_confirmed(): void
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 100000);
        $this->setujuiFaktur($this->fakturkan($lpb, ['is_ppn' => 1])->assertCreated()->json('data.id'));
        $retur = $this->returBeli($lpb->fresh('details'));
        $ajukan = fn (array $lain) => $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))
            ->post(route('wms-control.retur-pembelian.reverse', $retur), $lain + ['reason' => 'Salah catat retur uji']);
        $setujui = function () {
            $permintaan = PermintaanPersetujuan::pending()->where('sub_jenis', PersetujuanOperasiService::REVERSE_RETUR)->latest('id')->firstOrFail();
            $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING_MANAGER))->post(route('permintaan-persetujuan.approve', $permintaan));

            return $permintaan->fresh();
        };

        $ajukan(['konfirmasi_nota_dibatalkan' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->postJson(route('retur-pembelian.nota-retur', $retur), [
            'status_nota' => 'DISETUJUI', 'nomor_nota_retur' => $this->kode('NR'), 'tanggal_nota_retur' => today()->toDateString(),
        ])->assertOk();

        $permintaan = $setujui();
        $this->assertSame([PermintaanPersetujuan::PENDING, ReturPembelian::POSTED], [$permintaan->status, $retur->fresh()->status]);

        app(PersetujuanOperasiService::class)->tolak($permintaan, $this->pengguna(User::ROLE_ACCOUNTING_MANAGER));
        $ajukan(['konfirmasi_nota_dibatalkan' => 1])->assertSessionHasNoErrors();
        $this->assertSame(PermintaanPersetujuan::APPROVED, $setujui()->status);
        $this->assertSame(ReturPembelian::REVERSED, $retur->fresh()->status);
        $this->assertInvarianValid();
    }

    public function test_sales_return_values_on_the_delivery_note_reach_only_invoice_viewers(): void
    {
        $suratJalan = $this->pengiriman(4, true);
        $this->actingAs($this->superAdmin())->post(route('surat-jalan.retur', $suratJalan), [
            'tanggal' => today()->toDateString(), 'alasan' => 'Barang dikembalikan pelanggan',
            'details' => [['surat_jalan_detail_id' => $suratJalan->details->first()->id, 'jumlah' => 1]],
        ])->assertSessionHasNoErrors();
        ReturPenjualan::where('surat_jalan_id', $suratJalan->id)->update(['nomor_nota_retur' => 'NR-RAHASIA-1']);
        $lihat = fn (User $pengguna) => $this->actingAs($pengguna)->get(route('surat-jalan.show', $suratJalan))->assertOk();

        foreach ([User::ROLE_WAREHOUSE, User::ROLE_PRODUCTION] as $peran) {
            $halaman = $lihat($this->petugasDi($suratJalan->gudang, $peran));
            $retur = $halaman->viewData('daftarRetur')->first();
            $this->assertFalse($halaman->viewData('lihatNilaiRetur'));
            $this->assertSame([], array_values(array_intersect(array_keys($retur->getAttributes()), ['total_dpp', 'total_ppn', 'porsi_piutang', 'porsi_saldo', 'nomor_nota_retur', 'faktur_penjualan_id'])));
            $this->assertSame([], array_values(array_intersect(array_keys($retur->details->first()->getAttributes()), ['harga_satuan', 'total_harga', 'hpp'])));
            $this->assertEquals(1, $retur->details->first()->jumlah);
            $this->assertNotNull($retur->details->first()->bahan->nama);
            $halaman->assertDontSee('NR-RAHASIA-1');
        }

        $halaman = $lihat($this->superAdmin());
        $this->assertTrue($halaman->viewData('lihatNilaiRetur'));
        $this->assertEquals(100000, $halaman->viewData('daftarRetur')->first()->total_dpp);
    }

    public function test_oversized_import_vat_and_list_filters_are_refused_instead_of_crashing(): void
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 100000);
        $faktur = $this->setujuiFaktur($this->fakturkan($lpb, ['mata_uang_asing' => 'USD', 'kurs' => 16000, 'nilai_asing' => 62.5])->assertCreated()->json('data.id'));
        $catat = fn ($jumlah) => $this->actingAs($this->superAdmin())->postJson(route('faktur-pembelian.ppn-impor', $faktur), [
            'tanggal' => today()->toDateString(), 'nomor_pib' => $this->kode('PIB'), 'jumlah' => $jumlah, 'coa_kas_bank_id' => $this->kasBank(),
        ]);

        $catat('9999999999999999')->assertStatus(422)->assertJsonValidationErrors('jumlah');
        $catat('1000000000000')->assertStatus(422);
        $catat('999999999999.99')->assertSuccessful();

        $admin = $this->superAdmin();
        foreach (['pembelian.index', 'pembelian.report.excel', 'pembelian.report.pdf'] as $rute) {
            foreach (['status_po', 'bulan', 'tahun'] as $saringan) {
                $this->actingAs($admin)->getJson(route($rute, [$saringan => ['x']]), ['X-Requested-With' => 'XMLHttpRequest'])->assertStatus(422);
            }
        }
        $this->actingAs($admin)->getJson(route('pembelian.report.excel', ['search' => ['x']]))->assertStatus(422);
    }

    private function returBeli(PenerimaanBarang $lpb): ReturPembelian
    {
        $id = $this->actingAs($this->superAdmin())->postJson(route('retur-pembelian.store'), [
            'lpb_id' => $lpb->id, 'tanggal' => today()->toDateString(), 'alasan' => 'Barang tidak sesuai pesanan',
            'details' => [['lpb_detail_id' => $lpb->details->first()->id, 'jumlah_retur' => 2]],
        ])->assertCreated()->json('data.id');

        return ReturPembelian::findOrFail($id);
    }
}
