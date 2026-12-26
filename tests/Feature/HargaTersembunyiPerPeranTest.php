<?php

namespace Tests\Feature;

use App\Models\DataPesanan;
use App\Models\Kit;
use App\Models\MaterialRequest;
use App\Models\PenerimaanBarang;
use App\Models\PesananPembelianDetail;
use App\Models\PesananPenjualan;
use App\Models\PusatKerja;
use App\Models\RequestDetail;
use App\Models\SuratJalan;
use App\Models\User;
use App\Services\DataPesananService;
use App\Services\SerapanProduksiService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\DataGelombang2;
use Tests\TestCase;

class HargaTersembunyiPerPeranTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    private const HARGA = '123.457';

    private const PERAN_TANPA_HARGA = [User::ROLE_WAREHOUSE, User::ROLE_PRODUCTION];

    public function test_sales_order_and_delivery_note_pages_carry_no_price_for_warehouse_and_production(): void
    {
        $suratJalan = $this->pengiriman(4, true, 123457);
        $pesanan = $suratJalan->pesanan;
        $halaman = [
            route('pesanan-penjualan.index'),
            route('pesanan-penjualan.show', $pesanan),
            route('surat-jalan.index'),
            route('surat-jalan.show', $suratJalan),
        ];

        foreach (self::PERAN_TANPA_HARGA as $peran) {
            $petugas = $this->petugasDi($suratJalan->gudang, $peran);

            foreach ($halaman as $alamat) {
                $respons = $this->actingAs($petugas)->get($alamat)->assertOk();
                $this->assertDoesNotMatchRegularExpression('/123\.457|493\.828|10\.000|40\.000/', $this->tanpaToken($respons->getContent()), $alamat);
            }

            $order = $this->actingAs($petugas)->get(route('pesanan-penjualan.show', $pesanan))->viewData('pesanan');
            $this->assertNull($order->grand_total);
            $this->assertNull($order->details->first()->harga_satuan);
            $this->assertEquals(4, $order->details->first()->jumlah);
            $kirim = $this->actingAs($petugas)->get(route('surat-jalan.show', $suratJalan))->viewData('suratJalan');
            $this->assertNull($kirim->total_hpp);
            $this->assertNull($kirim->details->first()->harga_satuan);
            $this->assertNull($kirim->details->first()->alokasi->first()->layer->unit_cost);
        }

        $this->actingAs($this->pengguna(User::ROLE_PURCHASING))->get(route('pesanan-penjualan.show', $pesanan))->assertOk()->assertSee(self::HARGA);
        $this->assertEquals(123457, $pesanan->fresh()->details()->first()->harga_satuan);
        $this->assertEquals(40000, $suratJalan->fresh()->total_hpp);
    }

    public function test_work_order_pages_and_messages_carry_no_cost_for_production_and_warehouse(): void
    {
        $suratJalan = $this->pengiriman(4, false, 123457);
        $admin = $this->superAdmin();
        $this->actingAs($admin);
        $pesananJual = PesananPenjualan::findOrFail($suratJalan->pesanan_penjualan_id);
        $pesananJual->update(['status' => PesananPenjualan::OPEN]);
        $layanan = app(DataPesananService::class);
        $kerja = $layanan->rilis($layanan->buat($pesananJual->details()->first(), [
            'tanggal' => today()->toDateString(), 'gudang_id' => $suratJalan->gudang_id, 'jumlah_rencana' => 1,
        ], $admin));
        $pusat = PusatKerja::create([
            'kode' => $this->kode('PK'), 'nama' => 'Jahit Uji', 'gudang_id' => $suratJalan->gudang_id,
            'tarif_tenaga_kerja_per_jam' => 77771, 'tarif_overhead_per_jam' => 33331, 'status' => PusatKerja::AKTIF,
        ]);
        app(SerapanProduksiService::class)->catat($kerja, $pusat, ['jam' => 1, 'tanggal' => today()->toDateString()], $admin);
        $rahasia = '/77\.771|33\.331|111\.102|123\.457/';

        foreach (self::PERAN_TANPA_HARGA as $peran) {
            $petugas = $this->petugasDi($suratJalan->gudang, $peran);

            foreach ([route('data-pesanan.index'), route('data-pesanan.create'), route('data-pesanan.show', $kerja), route('routing-produksi.index')] as $alamat) {
                if ($alamat === route('routing-produksi.index') && $peran === User::ROLE_PRODUCTION) {
                    continue;
                }

                $respons = $this->actingAs($petugas)->get($alamat);

                if ($respons->status() === 403) {
                    continue;
                }

                $respons->assertOk();
                $this->assertDoesNotMatchRegularExpression($rahasia, $this->tanpaToken($respons->getContent()), $alamat);
            }

            $lihat = $this->actingAs($petugas)->get(route('data-pesanan.show', $kerja))->assertOk();
            $this->assertNull($lihat->viewData('totalBiaya'));
            $this->assertNull($lihat->viewData('saldoWip'));
            $this->assertNull($lihat->viewData('serapan')['total']);
            $this->assertEquals(1, $lihat->viewData('serapan')['total_jam']);
        }

        $this->actingAs($admin)->get(route('data-pesanan.show', $kerja))->assertSee('77.771')->assertSee('111.102');

        $produksi = $this->petugasDi($suratJalan->gudang, User::ROLE_PRODUCTION);
        $this->actingAs($produksi)->post(route('data-pesanan.selesaikan', $kerja), ['jumlah_selesai' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Perintah kerja selesai.', session('success'));
        $this->assertEquals(111102, DataPesanan::findOrFail($kerja->id)->biaya_per_unit);
    }

    public function test_json_answers_drop_price_keys_for_warehouse_and_production(): void
    {
        $gudang = $this->gudangBaru();
        $lpb = $this->terima($gudang, 10, 123457);
        $baris = PesananPembelianDetail::where('no_po', $lpb->no_po)->firstOrFail();

        foreach (self::PERAN_TANPA_HARGA as $peran) {
            $petugas = $this->petugasDi($gudang, $peran);
            $permintaan = MaterialRequest::create(['no_request' => $this->kode('REQ'), 'requested_by' => $petugas->id, 'status' => MaterialRequest::APPROVED]);
            $detail = RequestDetail::create(['request_id' => $permintaan->id, 'bahan_id' => $baris->bahan_id, 'nama_barang' => 'Barang uji', 'jumlah_minta' => 10]);
            $baris->update(['request_detail_id' => $detail->id]);

            $daftar = $this->actingAs($petugas)->getJson(route('request.index', ['draw' => 1, 'start' => 0, 'length' => -1]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
            $po = collect($daftar->json('data'))->firstWhere('id', $permintaan->id)['details'][0]['pembelian_details'][0];
            $this->assertSame($baris->id, $po['id']);
            $this->assertSame([], array_values(array_intersect(array_keys($po), ['harga', 'exclude', 'include', 'ppn'])));

            $penerimaan = $this->actingAs($petugas)->getJson(route('penerimaan-barang.show', $lpb->id));
            if ($penerimaan->status() === 200) {
                $this->assertStringNotContainsString('123457', $penerimaan->getContent());
            }
        }

        $pembeli = $this->pengguna(User::ROLE_PURCHASING);
        $daftar = $this->actingAs($pembeli)->getJson(route('request.index', ['draw' => 1, 'start' => 0, 'length' => -1]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $this->assertStringContainsString('"harga":', $daftar->getContent());
    }

    public function test_sales_return_and_kit_messages_name_no_amount_for_warehouse(): void
    {
        $suratJalan = $this->pengiriman(2, false, 123457);
        $kit = Kit::create(['kode' => $this->kode('KIT'), 'nama' => 'Kit Uji', 'bahan_hasil_id' => $this->bahanBaru()->id, 'jumlah_hasil' => 1, 'aktif' => true]);
        $komponen = $this->terima($suratJalan->gudang, 5, 123457)->details->first()->id_bahan;
        $kit->komponen()->create(['bahan_id' => $komponen, 'jumlah' => 1]);
        $gudang = $this->petugasDi($suratJalan->gudang);

        $this->actingAs($gudang)->post(route('kit.rakit', $kit), [
            'gudang_id' => $suratJalan->gudang_id, 'jumlah_kit' => 1, 'tanggal' => today()->toDateString(), 'jenis' => 'RAKIT',
        ])->assertSessionHasNoErrors();
        $this->assertStringEndsWith('diposting.', session('success'));
        $halaman = $this->actingAs($gudang)->get(route('kit.index'))->assertOk();
        $this->assertNull($halaman->viewData('perakitan')->first()->nilai_total);
    }

    private function tanpaToken(string $html): string
    {
        return preg_replace('/[A-Za-z0-9+\/=]{40,}/', '', $html);
    }
}
