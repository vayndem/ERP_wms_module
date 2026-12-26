<?php

namespace Tests\Feature;

use App\Exports\GenericTableExport;
use App\Models\Bahan;
use App\Models\PemakaianBarang;
use App\Models\PermintaanPersetujuan;
use App\Models\User;
use App\Services\DataPesananService;
use App\Services\PenjualanService;
use App\Services\PersetujuanOperasiService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Concerns\DataGelombang2;
use Tests\TestCase;

class SecurityAkhirTambahanTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    public function test_usage_variance_keeps_money_from_warehouse_and_production_on_screen_and_in_exports(): void
    {
        $admin = $this->superAdmin();
        $lpb = $this->terima($this->gudangBaru(), 10, 12345);
        $bahan = Bahan::findOrFail($lpb->details->first()->id_bahan);
        $this->actingAs($admin);
        $pesananJual = app(PenjualanService::class)->buatPesanan([
            'tanggal' => today()->toDateString(),
            'pelanggan_id' => $this->pelangganBaru()->id,
            'gudang_id' => $lpb->gudang_id,
            'is_ppn' => false,
            'details' => [['bahan_id' => $bahan->id, 'jumlah' => 2, 'harga_satuan' => 20000]],
        ], $admin);
        $layanan = app(DataPesananService::class);
        $perintah = $layanan->rilis($layanan->buat($pesananJual->details->first(), [
            'tanggal' => today()->toDateString(),
            'gudang_id' => $lpb->gudang_id,
            'jumlah_rencana' => 2,
        ], $admin));
        $this->actingAs($admin)->post(route('pemakaian-barang.store'), [
            'kode' => $this->kode('NPK'),
            'kode_datapesanan' => $perintah->nomor,
            'data_pesanan_id' => $perintah->id,
            'tanggal' => today()->toDateString(),
            'id_barang' => $bahan->id,
            'id_gudang_asal' => $lpb->gudang_id,
            'jumlah' => 2,
            'status' => 'POSTED',
        ])->assertSuccessful();

        foreach ([User::ROLE_WAREHOUSE => false, User::ROLE_PRODUCTION => false, User::ROLE_ACCOUNTING => true] as $peran => $lihat) {
            $this->actingAs($this->pengguna($peran));

            $halaman = $this->get(route('varians-pemakaian.index', ['pesanan' => $perintah->id]))->assertOk();
            $lihat ? $halaman->assertSee('24.690') : $halaman->assertDontSee('24.690')->assertDontSee('12.345');
            if (!$lihat) {
                $this->assertNull($halaman->viewData('varians')['total']['nilai_aktual']);
                $this->assertNull($halaman->viewData('varians')['baris'][0]['harga_acuan']);
                $this->assertNull($halaman->viewData('ringkasan')->firstWhere('pesanan_id', $perintah->id)['nilai_aktual']);
            }

            Excel::fake();
            $this->get(route('varians-pemakaian.excel', ['pesanan' => $perintah->id]))->assertOk();
            Excel::matchByRegex();
            Excel::assertDownloaded('/^varians-pemakaian-.*\.xlsx$/', function (GenericTableExport $ekspor) use ($lihat) {
                $this->assertSame($lihat, in_array('Harga Acuan', $ekspor->headings(), true));
                $this->assertSame($lihat, str_contains(json_encode($ekspor->collection()), '24690'));
                $total = $ekspor->collection()->first(fn ($baris) => in_array('Total', (array) $baris, true));
                $this->assertNull($total);

                return true;
            });

            $this->get(route('varians-pemakaian.pdf', ['pesanan' => $perintah->id]))->assertOk();
        }
    }

    public function test_array_and_impossible_date_parameters_are_refused_instead_of_crashing(): void
    {
        $this->actingAs($this->superAdmin());

        foreach ([
            route('financial-statements.laba-rugi', ['from' => ['x']]),
            route('financial-statements.laba-rugi', ['from' => '999999-99-99']),
            url('supplier-report/excel?q[]=x'),
            url('supplier-report/excel?search[value]=x'),
            route('jurnal.index', ['date_from' => '2026-13-40']),
            route('kinerja-sales.index', ['dari' => '999999-99-99']),
            route('piutang-aging.index', ['per_tanggal' => ['x']]),
            route('pembelian.index', ['bulan' => '99']),
        ] as $alamat) {
            $this->getJson($alamat)->assertStatus(422);
            $this->get($alamat)->assertStatus(422);
        }

        $kolom = [['data' => 'nama', 'name' => 'nama', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']]];
        $tabel = fn (array $urutan) => $this->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->getJson(route('bahan.index', ['draw' => 1, 'start' => 0, 'length' => 10, 'columns' => $kolom, 'order' => [$urutan], 'search' => ['value' => '', 'regex' => 'false']]));

        $tabel(['column' => 0, 'dir' => 'desc'])->assertOk();
        $tabel(['column' => 999, 'dir' => 'asc'])->assertStatus(422);
        $this->get(route('financial-statements.laba-rugi', ['from' => today()->toDateString(), 'to' => '']))->assertOk();
    }

    public function test_a_reversed_document_cannot_be_submitted_for_reversal_again(): void
    {
        $lpb = $this->terima($this->gudangBaru(), 5, 1000);
        $ajukan = fn () => $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))
            ->post(route('wms-control.penerimaan-barang.reverse', $lpb), ['reason' => 'Salah catat penerimaan uji']);

        $ajukan()->assertSessionHasNoErrors();
        $permintaan = PermintaanPersetujuan::where('referensi_id', $lpb->id)->latest('id')->firstOrFail();
        app(PersetujuanOperasiService::class)->setujui($permintaan, $this->pengguna(User::ROLE_ACCOUNTING_MANAGER));
        $jumlah = PermintaanPersetujuan::count();

        $ajukan()->assertSessionHasErrors(['persetujuan' => 'Dokumen ini sudah dibalik.']);
        $this->assertSame($jumlah, PermintaanPersetujuan::count());
    }
}
