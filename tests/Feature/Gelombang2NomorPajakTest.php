<?php

namespace Tests\Feature;

use App\Models\AccountingPeriodLock;
use App\Models\FakturPembelian;
use App\Models\FakturPenjualan;
use App\Models\Jurnal;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\Concerns\DataGelombang2;
use Tests\TestCase;

class Gelombang2NomorPajakTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function isiJual(FakturPenjualan $faktur, string $nomor, ?User $pelaku = null)
    {
        return $this->actingAs($pelaku ?? $this->pengguna(User::ROLE_ACCOUNTING))->postJson(
            route('faktur-penjualan.nomor-pajak', $faktur),
            ['no_faktur_pajak' => $nomor, 'tanggal_faktur_pajak' => today()->toDateString()]
        );
    }

    private function nomor(): string
    {
        return (string) random_int(10000000, 99999999) . random_int(100000000, 999999999);
    }

    public function test_faktur_ppn_tanpa_nomor_bisa_diposting_dan_ppn_keluaran_dibukukan(): void
    {
        $faktur = $this->fakturJual($this->pengiriman(10, true));

        $this->assertSame(FakturPenjualan::POSTED, $faktur->status);
        $this->assertSame('MENUNGGU_NOMOR', $faktur->status_nomor_pajak);
        $baris = $this->barisJurnal('FAKTUR_PENJUALAN', $faktur->id);
        $this->assertContainsEquals([0.0, 110000.0], $baris);
    }

    public function test_mengisi_nomor_tidak_menambah_jurnal_walau_periode_terkunci(): void
    {
        $faktur = $this->fakturJual($this->pengiriman(10, true));
        AccountingPeriodLock::create([
            'period_start' => today()->toDateString(), 'period_end' => today()->toDateString(), 'status' => 'LOCKED',
            'reason' => 'uji', 'locked_by' => $this->superAdmin()->id, 'locked_at' => now(),
        ]);
        $jurnal = Jurnal::count();
        $nomor = $this->nomor();

        $this->isiJual($faktur, $nomor)->assertOk();

        $this->assertSame($jurnal, Jurnal::count());
        $this->assertSame($nomor, $faktur->fresh()->no_faktur_pajak);
        $this->assertSame('LENGKAP', $faktur->fresh()->status_nomor_pajak);
    }

    public function test_nomor_ganda_atau_bukan_17_digit_ditolak_dan_hak_akses_dijaga(): void
    {
        $satu = $this->fakturJual($this->pengiriman(2, true));
        $dua = $this->fakturJual($this->pengiriman(2, true));
        $nomor = $this->nomor();
        $this->isiJual($satu, $nomor)->assertOk();

        $this->isiJual($dua, $nomor)->assertStatus(422)->assertJsonValidationErrors('no_faktur_pajak');
        $this->isiJual($dua, '010.000-26.00000001')->assertStatus(422)->assertJsonValidationErrors('no_faktur_pajak');
        $this->isiJual($dua, $this->nomor(), $this->pengguna(User::ROLE_FINANCE))->assertForbidden();

        $this->assertNull($dua->fresh()->no_faktur_pajak);
    }

    public function test_nomor_tidak_bisa_diisi_pada_draf_juga_oleh_super_admin(): void
    {
        $faktur = $this->fakturJual($this->pengiriman(2, true));
        $faktur->forceFill(['status' => FakturPenjualan::DRAFT])->save();

        $this->isiJual($faktur, $this->nomor(), $this->superAdmin())->assertStatus(422);

        $this->assertNull($faktur->fresh()->no_faktur_pajak);
    }

    public function test_laporan_menyebut_faktur_belum_bernomor_dan_menandai_lewat_tanggal_20(): void
    {
        $faktur = $this->fakturJual($this->pengiriman(2, true));
        $masa = $faktur->tanggal->format('Y-m');
        $lihat = fn () => collect($this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))
            ->get(route('laporan-pajak-djp.index', ['masa' => $masa]))->assertOk()->viewData('fakturTanpaNomor'))
            ->firstWhere('nomor', $faktur->nomor);

        $this->assertFalse($lihat()['terlambat']);

        Carbon::setTestNow($faktur->tanggal->copy()->startOfMonth()->addMonthNoOverflow()->day(21));

        $this->assertTrue($lihat()['terlambat']);
        $this->assertSame('TERLAMBAT', $faktur->fresh()->status_nomor_pajak);
        $pengingat = app(\App\Services\PengingatService::class)->fakturTanpaNomorPajak(100);
        $this->assertTrue($pengingat->contains(fn ($item) => str_contains($item['label'], $faktur->nomor)));
    }

    public function test_xml_keluaran_tetap_memuat_faktur_tanpa_nomor(): void
    {
        $faktur = $this->fakturJual($this->pengiriman(2, true));

        $xml = $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))
            ->get(route('laporan-pajak-djp.xml', ['masa' => $faktur->tanggal->format('Y-m')]))->assertOk()->getContent();

        $this->assertStringContainsString($faktur->nomor, $xml);
    }

    public function test_pembelian_tanpa_nomor_boleh_dicatat_dan_ppn_nya_belum_bisa_dikreditkan(): void
    {
        $lihat = fn () => $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))
            ->get(route('laporan-pajak-djp.index', ['masa' => today()->format('Y-m')]))->assertOk()->viewData('ppnMasukan');
        $awal = $lihat();

        $id = $this->fakturkan($this->terima($this->gudangBaru()), ['is_ppn' => 1])->assertCreated()->json('data.id');
        $faktur = $this->setujuiFaktur($id);

        $this->assertEqualsWithDelta($awal['belum_bisa_dikreditkan'] + 11000, $lihat()['belum_bisa_dikreditkan'], 0.01);
        $this->assertEqualsWithDelta($awal['bisa_dikreditkan'], $lihat()['bisa_dikreditkan'], 0.01);
        $this->assertContainsEquals([11000.0, 0.0], $this->barisJurnal('INVOICE_SUPPLIER', $id));

        $nomor = $this->nomor();
        $jurnal = Jurnal::count();
        $this->actingAs($this->pengguna(User::ROLE_PURCHASING))->postJson(route('faktur-pembelian.nomor-pajak', $id), [
            'no_faktur_pajak' => $nomor, 'tanggal_faktur_pajak' => today()->toDateString(),
        ])->assertOk();

        $this->assertSame($jurnal, Jurnal::count());
        $this->assertEqualsWithDelta($awal['bisa_dikreditkan'] + 11000, $lihat()['bisa_dikreditkan'], 0.01);
    }

    public function test_nomor_pembelian_unik_per_supplier(): void
    {
        $lpb = $this->terima($this->gudangBaru());
        $supplier = \App\Models\PesananPembelian::where('no_po', $lpb->no_po)->value('supplier_id');
        $nomor = $this->nomor();
        $lain = $this->fakturPembelianBaru(['kode_supplier' => $supplier, 'no_faktur_pajak' => $nomor, 'jenis_pajak' => 'PPN']);
        $isi = ['no_faktur_pajak' => $nomor, 'tanggal_faktur_pajak' => today()->toDateString()];

        $this->fakturkan($lpb, ['is_ppn' => 1] + $isi)->assertStatus(422)->assertJsonValidationErrors('no_faktur_pajak');
        $id = $this->fakturkan($lpb, ['is_ppn' => 1])->assertCreated()->json('data.id');
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->postJson(route('faktur-pembelian.nomor-pajak', $id), $isi)->assertStatus(403);
        $this->setujuiFaktur($id);
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->postJson(route('faktur-pembelian.nomor-pajak', $id), $isi)
            ->assertStatus(422)->assertJsonValidationErrors('no_faktur_pajak');

        $lain->forceFill(['status' => FakturPembelian::VOID])->save();
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->postJson(route('faktur-pembelian.nomor-pajak', $id), $isi)->assertOk();
    }
}
