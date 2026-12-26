<?php

namespace Tests\Feature;

use App\Exports\GenericTableExport;
use App\Models\Bahan;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\View;
use Maatwebsite\Excel\Excel as JenisExcel;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\DataGelombang2;
use Tests\TestCase;

class EksporExcelAngkaAsliTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    public function test_usage_variance_excel_cells_hold_the_real_numbers_including_round_thousands(): void
    {
        $lpb = $this->terima($this->gudangBaru(), 100, 6000);
        $bahan = Bahan::findOrFail($lpb->details->first()->id_bahan);
        $admin = $this->superAdmin();
        $this->actingAs($admin);
        $jadi = $this->bahanBaru();
        $pesanan = app(\App\Services\PenjualanService::class)->buatPesanan([
            'tanggal' => today()->toDateString(),
            'pelanggan_id' => $this->pelangganBaru()->id,
            'gudang_id' => $lpb->gudang_id,
            'is_ppn' => false,
            'details' => [['bahan_id' => $jadi->id, 'jumlah' => 1, 'harga_satuan' => 900000]],
        ], $admin);
        \App\Models\Bom::create([
            'kode' => $this->kode('BOM'), 'nama' => 'BOM uji', 'bahan_id' => $jadi->id, 'jumlah_hasil' => 1, 'status' => \App\Models\Bom::AKTIF, 'dibuat_oleh' => $admin->id,
        ])->details()->create(['bahan_id' => $bahan->id, 'jumlah' => 100]);
        $layanan = app(\App\Services\DataPesananService::class);
        $perintah = $layanan->rilis($layanan->buat($pesanan->details->first(), [
            'tanggal' => today()->toDateString(), 'gudang_id' => $lpb->gudang_id, 'jumlah_rencana' => 1,
        ], $admin));
        $this->post(route('pemakaian-barang.store'), [
            'kode' => $this->kode('NPK'), 'kode_datapesanan' => $perintah->nomor, 'data_pesanan_id' => $perintah->id,
            'tanggal' => today()->toDateString(), 'id_barang' => $bahan->id, 'id_gudang_asal' => $lpb->gudang_id, 'jumlah' => 94, 'status' => 'POSTED',
        ])->assertSuccessful();

        $lembar = $this->lembar($this->get(route('varians-pemakaian.excel', ['pesanan' => $perintah->id])));

        $this->assertSame(
            [100.0, 94.0, -6.0, 6000.0, 600000.0, 564000.0, -36000.0],
            array_map(fn ($kolom) => (float) $lembar->getCell($kolom . '2')->getValue(), ['B', 'C', 'D', 'E', 'F', 'G', 'H'])
        );
        $this->assertSame([600000.0, 564000.0, -36000.0], array_map(fn ($kolom) => (float) $lembar->getCell($kolom . '3')->getValue(), ['F', 'G', 'H']));
        $this->assertSame('#,##0', $lembar->getStyle('G2')->getNumberFormat()->getFormatCode());
    }

    public function test_formatted_number_columns_reach_excel_as_numbers_and_zero_is_not_left_blank(): void
    {
        $isi = Excel::raw(new GenericTableExport(
            [['key' => 'a', 'label' => 'A', 'desimal' => 2], ['key' => 'b', 'label' => 'B', 'desimal' => 2], ['key' => 'c', 'label' => 'C', 'desimal' => 6]],
            collect([['a' => 100000.0, 'b' => 0.0, 'c' => 1.234567]]),
        ), JenisExcel::XLSX);
        $lembar = $this->buka($isi);

        $this->assertSame([100000.0, 0.0, 1.234567], array_map(fn ($sel) => (float) $lembar->getCell($sel)->getValue(), ['A2', 'B2', 'C2']));
        $this->assertSame('n', $lembar->getCell('B2')->getDataType());
        $this->assertSame('#,##0', $lembar->getStyle('A2')->getNumberFormat()->getFormatCode());
        $this->assertSame('#,##0.000000', $lembar->getStyle('C2')->getNumberFormat()->getFormatCode());
    }

    public function test_receivable_aging_and_sales_performance_excel_cells_are_numbers(): void
    {
        $this->fakturJual($this->pengiriman(2, false, 50000));
        $this->actingAs($this->superAdmin());

        foreach (['piutang-aging.excel' => ['G', 'H', 'I'], 'kinerja-sales.excel' => ['C', 'E', 'F', 'G', 'H']] as $rute => $kolom) {
            $lembar = $this->lembar($this->get(route($rute))->assertOk());

            $this->assertGreaterThan(1, $lembar->getHighestRow(), $rute);
            foreach ($kolom as $huruf) {
                $this->assertSame('n', $lembar->getCell($huruf . '2')->getDataType(), $rute . ' ' . $huruf);
            }
        }
    }

    public function test_the_supplier_scorecard_ratio_has_the_same_decimals_in_pdf_as_on_screen(): void
    {
        $lpb = $this->terima($this->gudangBaru(), 26, 1000);
        $this->actingAs($this->superAdmin())->postJson(route('retur-pembelian.store'), [
            'lpb_id' => $lpb->id,
            'tanggal' => today()->toDateString(),
            'alasan' => 'Barang tidak sesuai pesanan',
            'details' => [['lpb_detail_id' => $lpb->details->first()->id, 'jumlah_retur' => 1]],
        ])->assertCreated();

        $pdf = [];
        View::composer('reports.table-pdf', function ($view) use (&$pdf) {
            $pdf = $view->getData();
        });
        $this->get(route('supplier-scorecard.pdf'))->assertOk();
        $baris = $pdf['rows']->firstWhere('supplier', $lpb->pembelian->supplier->nama);

        $this->assertSame('3,85%', $baris['rasio_retur']);
        $this->get(route('supplier-scorecard.index'))->assertOk()->assertSee('3,85%');
    }

    private function lembar($respons)
    {
        return IOFactory::load($respons->assertOk()->baseResponse->getFile()->getPathname())->getActiveSheet();
    }

    private function buka(string $isi)
    {
        $berkas = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($berkas, $isi);

        try {
            return IOFactory::load($berkas)->getActiveSheet();
        } finally {
            unlink($berkas);
        }
    }
}
