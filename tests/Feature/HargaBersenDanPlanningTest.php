<?php

namespace Tests\Feature;

use App\Models\Bahan;
use App\Models\ReturPenjualan;
use App\Models\StokGudang;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\LaporanPajakDjpService;
use App\Support\Rupiah;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\DataGelombang2;
use Tests\TestCase;

class HargaBersenDanPlanningTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    public function test_a_full_two_step_return_at_a_price_with_cents_nets_to_zero_in_the_vat_report(): void
    {
        $masa = today()->format('Y-m');
        $laporan = fn () => app(LaporanPajakDjpService::class)->ringkasan($masa);
        $sebelum = $laporan();

        $suratJalan = $this->pengiriman(4, true, 12505.50);
        $faktur = $this->fakturJual($suratJalan);
        $akuntan = $this->pengguna(User::ROLE_ACCOUNTING);
        $this->actingAs($akuntan)->postJson(route('faktur-penjualan.nomor-pajak', $faktur), [
            'no_faktur_pajak' => str_pad((string) random_int(1, 999999999), 17, '0', STR_PAD_LEFT),
            'tanggal_faktur_pajak' => today()->toDateString(),
        ])->assertOk();

        foreach ([1, 3] as $jumlah) {
            $this->actingAs($akuntan)->post(route('surat-jalan.retur', $suratJalan), [
                'tanggal' => today()->toDateString(),
                'alasan' => 'Barang cacat saat diterima',
                'details' => [['surat_jalan_detail_id' => $suratJalan->details->first()->id, 'jumlah' => $jumlah]],
            ])->assertSessionHasNoErrors();
            $this->actingAs($akuntan)->postJson(route('retur-penjualan.nota-retur', ReturPenjualan::where('surat_jalan_id', $suratJalan->id)->latest('id')->firstOrFail()), [
                'nomor_nota_retur' => $this->kode('NR'),
                'tanggal_nota_retur' => today()->toDateString(),
                'status_nota' => 'DISETUJUI',
            ])->assertOk();
        }

        $sesudah = $laporan();
        $baris = $sesudah['returDilaporkan']->where('nomor_faktur', $faktur->nomor)->values();

        $this->assertSame([-12505.5, -37516.5], $baris->pluck('dpp')->all());
        $this->assertSame(-(float) $faktur->total_dpp, round((float) $baris->sum('dpp'), 2));
        $this->assertSame((float) $sebelum['total_dpp_setelah_retur'], (float) $sesudah['total_dpp_setelah_retur']);
        $this->assertInvarianValid();
    }

    public function test_usage_variance_exports_carry_the_same_total_row_as_the_screen_with_cents(): void
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 12345.5);
        $bahan = Bahan::findOrFail($lpb->details->first()->id_bahan);
        $admin = $this->superAdmin();
        $this->actingAs($admin);
        $jadi = $this->bahanBaru();
        $pesanan = app(\App\Services\PenjualanService::class)->buatPesanan([
            'tanggal' => today()->toDateString(),
            'pelanggan_id' => $this->pelangganBaru()->id,
            'gudang_id' => $lpb->gudang_id,
            'is_ppn' => false,
            'details' => [['bahan_id' => $jadi->id, 'jumlah' => 1, 'harga_satuan' => 50000]],
        ], $admin);
        \App\Models\Bom::create([
            'kode' => $this->kode('BOM'), 'nama' => 'BOM uji', 'bahan_id' => $jadi->id, 'jumlah_hasil' => 1, 'status' => \App\Models\Bom::AKTIF, 'dibuat_oleh' => $admin->id,
        ])->details()->create(['bahan_id' => $bahan->id, 'jumlah' => 1]);
        $layanan = app(\App\Services\DataPesananService::class);
        $perintah = $layanan->rilis($layanan->buat($pesanan->details->first(), [
            'tanggal' => today()->toDateString(), 'gudang_id' => $lpb->gudang_id, 'jumlah_rencana' => 1,
        ], $admin));
        $this->actingAs($admin)->post(route('pemakaian-barang.store'), [
            'kode' => $this->kode('NPK'), 'kode_datapesanan' => $perintah->nomor, 'data_pesanan_id' => $perintah->id,
            'tanggal' => today()->toDateString(), 'id_barang' => $bahan->id, 'id_gudang_asal' => $lpb->gudang_id, 'jumlah' => 2, 'status' => 'POSTED',
        ])->assertSuccessful();

        $pdf = [];
        \Illuminate\Support\Facades\View::composer('reports.table-pdf', function ($view) use (&$pdf) {
            $pdf = $view->getData();
        });
        $this->get(route('varians-pemakaian.pdf', ['pesanan' => $perintah->id]))->assertOk();
        $this->assertSame(2, $pdf['rows']->count());
        $this->assertStringContainsString('Total data: 1<', view('reports.table-pdf', $pdf)->render());

        \Maatwebsite\Excel\Facades\Excel::fake();
        $this->get(route('varians-pemakaian.excel', ['pesanan' => $perintah->id]))->assertOk();
        \Maatwebsite\Excel\Facades\Excel::matchByRegex();
        \Maatwebsite\Excel\Facades\Excel::assertDownloaded('/^varians-pemakaian-.*\.xlsx$/', function ($ekspor) {
            $teks = json_encode($ekspor->collection());
            $this->assertStringContainsString('Total', $teks);
            $this->assertSame(1, substr_count($teks, '"Total"'));
            $nilai = $ekspor->collection()->flatMap(fn ($baris) => array_values((array) $baris))->all();
            foreach ([12345.5, 24691.0, 2.0, 1.0] as $angka) {
                $this->assertContains($angka, $nilai);
            }
            $terakhir = array_values((array) json_decode($teks, true));
            $this->assertContains('Total', end($terakhir));

            return true;
        });
    }

    public function test_pdf_footers_count_data_rows_and_not_the_total_row(): void
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 1000);
        $admin = $this->superAdmin();
        $this->actingAs($admin);
        $data = [];
        \Illuminate\Support\Facades\View::composer('reports.table-pdf', function ($view) use (&$data) {
            $data[] = $view->getData();
        });

        $this->get(route('lacak-pembelian.pdf', ['lpb' => $lpb->id_lpb]))->assertOk();

        $isi = end($data);
        $this->assertSame(1, $isi['rows']->filter(fn ($baris) => !empty($baris['ringkasan']))->count());
        $this->assertStringContainsString('Total data: ' . ($isi['rows']->count() - 1), view('reports.table-pdf', $isi)->render());
    }

    public function test_server_messages_show_cents_like_the_screen(): void
    {
        $faktur = new \App\Models\FakturPembelian();
        $faktur->forceFill(['ppn' => 16502.31, 'ppn_faktur_pajak' => 16502]);
        $this->assertStringContainsString('Rp 16.502,31, sedangkan di Faktur Pajak Rp 16.502.', $faktur->kalimatPeringatanPpn());

        $aset = \App\Models\Aset::firstOrFail();
        $aset->forceFill(['acquisition_date' => '2020-01-01', 'acquisition_cost' => 98765432.25, 'accumulated_depreciation' => 0.5])->save();
        $calk = json_encode(app(\App\Services\CalkService::class)->susun(today()->startOfYear(), today()));
        $this->assertMatchesRegularExpression('/Perolehan [0-9.]+,[0-9]{2} /', $calk);
    }

    public function test_money_keeps_its_cents_and_whole_amounts_stay_short(): void
    {
        $this->assertSame(['12.505,50', '50.022', '-0,50', '0'], array_map([Rupiah::class, 'angka'], [12505.5, 50022.0, -0.5, null]));
        $this->assertSame("Rp\u{00A0}1.450.000", Rupiah::tampil('1450000.00'));
    }

    public function test_the_planning_card_counts_exactly_the_rows_master_bahan_lists(): void
    {
        $gudang = $this->gudangBaru();
        $lpb = $this->terima($gudang, 10, 1000);
        $bahan = Bahan::findOrFail($lpb->details->first()->id_bahan);
        $tersedia = (float) StokGudang::where('bahan_id', $bahan->id)->sum('stok_tersedia');
        $bahan->forceFill(['planning' => $tersedia + 1, 'stok_onhand' => $tersedia + 50])->save();

        $purchasing = $this->pengguna(User::ROLE_PURCHASING);
        $kartu = app(DashboardService::class)->untuk($purchasing)['data']['tasks']->firstWhere('label', 'Bahan Di Bawah Planning');
        $daftar = $this->actingAs($purchasing)->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->getJson(route('bahan.index', ['bawah_planning' => 1, 'draw' => 1, 'start' => 0, 'length' => -1]))->assertOk()->json();
        $baris = collect($daftar['data']);

        $this->assertStringContainsString('bawah_planning=1', $kartu['url']);
        $this->assertSame($kartu['count'], $daftar['recordsFiltered']);
        $this->assertContains($bahan->id, $baris->pluck('id')->all());
        $this->assertTrue($baris->every(fn (array $item) => $item['di_bawah_planning'] && (float) $item['stok_onhand'] < (float) $item['planning']));
    }
}
