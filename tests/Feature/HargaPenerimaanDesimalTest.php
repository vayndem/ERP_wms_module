<?php

namespace Tests\Feature;

use App\Models\Bahan;
use App\Models\PenerimaanBarang;
use App\Models\PesananPembelian;
use App\Models\User;
use App\Services\DashboardService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\DataGelombang2;
use Tests\TestCase;

class HargaPenerimaanDesimalTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    public function test_a_price_with_cents_is_the_same_on_the_order_receipt_invoice_and_return(): void
    {
        $gudang = $this->gudangBaru();
        $asal = $this->poBaru(['gudang_id' => $gudang->id], 4);
        $bahan = Bahan::findOrFail($asal->details()->first()->bahan_id);
        $supplier = $asal->supplier_id;

        $this->actingAs($this->superAdmin())->postJson(route('pembelian.store'), [
            'tanggal' => today()->toDateString(),
            'supplier_id' => $supplier,
            'gudang_id' => $gudang->id,
            'is_ppn' => 1,
            'details' => [['bahan_id' => $bahan->id, 'jumlah' => 4, 'harga' => 12505.50]],
        ])->assertCreated();
        $po = PesananPembelian::latest('id')->firstOrFail();
        $this->assertSame([50022.0, 5502.0, 55524.0], [(float) $po->total_exclude, (float) $po->total_ppn, (float) $po->grand_total]);

        $this->actingAs($this->superAdmin())->postJson(route('penerimaan-barang.store'), [
            'tanggal' => today()->toDateString(),
            'no_po' => $po->no_po,
            'no_sj' => 'SJ-SEN',
            'details' => [['id_bahan' => $bahan->id, 'id_kategori' => $bahan->kategori, 'jumlah_barang_diterima' => 4]],
        ])->assertSuccessful();
        $lpb = PenerimaanBarang::with('details')->where('no_po', $po->no_po)->firstOrFail();
        $this->assertSame(12505.5, (float) $lpb->details->first()->harga);

        $faktur = $this->setujuiFaktur($this->fakturkan($lpb, ['is_ppn' => 1])->assertCreated()->json('data.id'));
        $this->assertSame([50022.0, 5502.0], [(float) $faktur->sub_total, (float) $faktur->ppn]);

        $idRetur = $this->actingAs($this->superAdmin())->postJson(route('retur-pembelian.store'), [
            'lpb_id' => $lpb->id,
            'tanggal' => today()->toDateString(),
            'alasan' => 'Barang tidak sesuai pesanan',
            'details' => [['lpb_detail_id' => $lpb->details->first()->id, 'jumlah_retur' => 4]],
        ])->assertCreated()->json('data.id');
        $this->assertSame(50022.0, (float) \App\Models\ReturPembelian::findOrFail($idRetur)->dpp);
        $this->artisan('wms:periksa-harga-penerimaan')->expectsOutputToContain('Tidak ada')->assertSuccessful();
        $this->assertInvarianValid();
    }

    public function test_order_vat_is_whole_rupiah_like_the_invoice_and_the_lines_add_up(): void
    {
        $asal = $this->poBaru([], 1);
        $bahan = $asal->details()->first()->bahan_id;

        $this->actingAs($this->superAdmin())->postJson(route('pembelian.store'), [
            'tanggal' => today()->toDateString(),
            'supplier_id' => $asal->supplier_id,
            'gudang_id' => $asal->gudang_id,
            'is_ppn' => 1,
            'details' => [
                ['bahan_id' => $bahan, 'jumlah' => 3, 'harga' => 33333],
                ['bahan_id' => $bahan, 'jumlah' => 4, 'harga' => 12505.50],
            ],
        ])->assertCreated();
        $po = PesananPembelian::latest('id')->firstOrFail();

        $this->assertSame([150021.0, 16502.0, 166523.0], [(float) $po->total_exclude, (float) $po->total_ppn, (float) $po->grand_total]);
        $this->assertSame((float) $po->total_ppn, (float) $po->details()->sum('ppn'));
        $this->assertSame((float) $po->total_include, (float) $po->details()->sum('include'));
    }

    public function test_the_planning_card_is_on_screen_for_purchasing_and_the_warehouse_with_the_listed_count(): void
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 1000);
        $bahan = Bahan::findOrFail($lpb->details->first()->id_bahan);
        $tersedia = (float) \App\Models\StokGudang::where('bahan_id', $bahan->id)->sum('stok_tersedia');
        $bahan->forceFill(['planning' => $tersedia])->save();
        $sebelum = Bahan::diBawahPlanning()->count();
        $bahan->forceFill(['planning' => $tersedia + 1])->save();

        foreach ([User::ROLE_SUPER_ADMIN, User::ROLE_PURCHASING, User::ROLE_WAREHOUSE] as $peran) {
            $pengguna = $this->pengguna($peran);
            $kartu = app(DashboardService::class)->untuk($pengguna)['data']['dashboard']['kpi']->firstWhere('label', 'Bahan Di Bawah Planning');

            $this->assertNotNull($kartu);
            $this->assertSame($sebelum + 1, $kartu['count']);
            $this->assertStringContainsString('bawah_planning=1', $kartu['url']);
            $this->actingAs($pengguna)->get(route('dashboard'))->assertOk()->assertSee('Bahan Di Bawah Planning');
        }
    }
}
