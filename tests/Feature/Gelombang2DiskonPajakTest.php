<?php

namespace Tests\Feature;

use App\Models\AccountingSetting;
use App\Models\FakturPembelian;
use App\Models\KategoriJasa;
use App\Models\PenerimaanBarang;
use App\Models\PenerimaanJasaDetail;
use App\Models\PesananJasaDetail;
use App\Models\PesananPembelian;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\DataGelombang2;
use Tests\TestCase;

class Gelombang2DiskonPajakTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    public function test_a_discount_printed_on_the_tax_invoice_lowers_the_vat_base(): void
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 100000);

        $id = $this->fakturkan($lpb, ['is_ppn' => 1, 'diskon' => 100000, 'diskon_di_faktur_pajak' => 1])
            ->assertCreated()->json('data.id');
        $faktur = $this->setujuiFaktur($id);

        $this->assertSame([900000.0, 99000.0, 999000.0], [(float) $faktur->dpp_ppn, (float) $faktur->ppn, (float) $faktur->grand_total]);

        $jurnal = $this->barisJurnal('INVOICE_SUPPLIER', $faktur->id);
        $this->assertSame([99000.0, 0.0], $jurnal[AccountingSetting::accountId(AccountingSetting::PPN_MASUKAN)]);
        $this->assertSame([0.0, 100000.0], $jurnal[AccountingSetting::accountId(AccountingSetting::DISKON_PEMBELIAN)]);
        $this->assertSame([0.0, 999000.0], $jurnal[AccountingSetting::accountId(AccountingSetting::HUTANG_USAHA)]);
    }

    public function test_a_discount_outside_the_tax_invoice_keeps_the_vat_base_and_editing_recalculates(): void
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 100000);
        $nomor = $this->kode('INV');

        $id = $this->fakturkan($lpb, ['no_invoice' => $nomor, 'is_ppn' => 1, 'diskon' => 100000])
            ->assertCreated()->json('data.id');
        $faktur = FakturPembelian::findOrFail($id);
        $this->assertSame([1000000.0, 110000.0, 1010000.0], [(float) $faktur->dpp_ppn, (float) $faktur->ppn, (float) $faktur->grand_total]);

        $this->ubah($faktur, $lpb, ['is_ppn' => 1, 'diskon' => 100000, 'diskon_di_faktur_pajak' => 1])->assertOk();

        $faktur->refresh();
        $this->assertSame([900000.0, 99000.0, 999000.0], [(float) $faktur->dpp_ppn, (float) $faktur->ppn, (float) $faktur->grand_total]);
        $this->assertTrue($faktur->diskon_di_faktur_pajak);
    }

    public function test_a_discount_above_the_goods_value_is_refused(): void
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 100000);
        $sebelum = FakturPembelian::count();

        $this->fakturkan($lpb, ['diskon' => 1000001])->assertStatus(422)->assertJsonPath('success', false);

        $this->assertSame($sebelum, FakturPembelian::count());
        $this->assertNull($lpb->fresh()->no_invoice);
    }

    public function test_the_service_withholding_base_takes_only_service_lines_after_their_discount_share(): void
    {
        $lpb = $this->denganJasa($this->terima($this->gudangBaru(), 10, 100000), 1000000);

        $id = $this->fakturkan($lpb, ['jenis_pph' => 'PPH23'])->assertCreated()->json('data.id');
        $faktur = FakturPembelian::findOrFail($id);
        $this->assertSame(1000000.0, (float) $faktur->dasar_pph);
        $this->assertSame(20000.0, round((float) $faktur->dasar_pph * (float) $faktur->tarif_pph / 100, 2));

        foreach (['PPH23' => 950000.0, 'PPH22' => 950000.0, 'PPH4A2' => 1000000.0] as $jenis => $dasar) {
            $this->ubah($faktur->fresh(), $lpb, ['jenis_pph' => $jenis, 'diskon' => 100000])->assertOk();
            $this->assertSame($dasar, (float) $faktur->fresh()->dasar_pph, $jenis);
        }
    }

    public function test_service_withholding_without_a_service_line_is_refused_on_store_and_update(): void
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 100000);

        foreach (['PPH23', 'PPH4A2'] as $jenis) {
            $this->fakturkan($lpb, ['jenis_pph' => $jenis])->assertStatus(422)->assertJsonPath('success', false);
        }
        $this->assertNull($lpb->fresh()->no_invoice);

        $id = $this->fakturkan($lpb)->assertCreated()->json('data.id');
        $this->ubah(FakturPembelian::findOrFail($id), $lpb, ['jenis_pph' => 'PPH23'])->assertStatus(422);
        $this->assertNull(FakturPembelian::findOrFail($id)->jenis_pph);
    }

    public function test_vat_is_rounded_to_whole_rupiah_on_purchase_and_sales_documents(): void
    {
        foreach (['1000.55' => 110.0, '1049.99' => 115.0, '1050' => 116.0] as $harga => $ppn) {
            $lpb = $this->denganJasa($this->terima($this->gudangBaru(), 1, 1000), round((float) $harga - 1000, 2));
            $id = $this->fakturkan($lpb, ['is_ppn' => 1])->assertCreated()->json('data.id');
            $beli = FakturPembelian::findOrFail($id);
            $this->assertSame($ppn, (float) $beli->ppn, "beli {$harga}");
            $this->assertSame(round((float) $harga + $ppn, 2), (float) $beli->grand_total);

            $jual = $this->fakturJual($this->pengiriman(1, true, (float) $harga));
            $this->assertSame((float) $harga, (float) $jual->total_dpp);
            $this->assertSame($ppn, (float) $jual->total_ppn, "jual {$harga}");
            $this->assertSame(round((float) $harga + $ppn, 2), (float) $jual->grand_total);
        }
        $this->assertInvarianValid();
    }

    public function test_a_different_vat_on_the_suppliers_tax_invoice_warns_without_blocking_approval(): void
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 100000);

        $jawaban = $this->fakturkan($lpb, ['is_ppn' => 1, 'ppn_faktur_pajak' => 110001])->assertCreated();
        $this->assertStringContainsString('110.001', $jawaban->json('peringatan'));
        $id = $jawaban->json('data.id');

        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->getJson(route('faktur-pembelian.show', $id))
            ->assertOk()
            ->assertJsonPath('data.peringatan_ppn.ppn_sistem', 110000)
            ->assertJsonPath('data.peringatan_ppn.selisih', 1);

        $this->assertSame(110000.0, (float) $this->setujuiFaktur($id)->ppn);

        $lain = $this->terima($this->gudangBaru(), 10, 100000);
        $this->fakturkan($lain, ['is_ppn' => 1, 'ppn_faktur_pajak' => 110000])->assertCreated()->assertJsonPath('peringatan', null);
    }

    private function ubah(FakturPembelian $faktur, PenerimaanBarang $lpb, array $lain)
    {
        return $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->putJson(route('faktur-pembelian.update', $faktur->id), $lain + [
            'no_invoice' => $faktur->no_invoice,
            'lpb_ids' => [$lpb->id],
            'kode_supplier' => $faktur->kode_supplier,
            'tanggal' => today()->toDateString(),
            'is_ppn' => 0,
        ]);
    }

    private function denganJasa(PenerimaanBarang $lpb, float $nilai): PenerimaanBarang
    {
        $kategori = KategoriJasa::where('code', '!=', KategoriJasa::PRODUCTION)->firstOrFail();
        $kategori->update(['perlakuan' => KategoriJasa::BEBAN]);
        $jasa = PesananJasaDetail::create([
            'pembelian_id' => PesananPembelian::where('no_po', $lpb->no_po)->value('id'),
            'service_category_id' => $kategori->id,
            'service_type' => $kategori->code,
            'description' => 'Jasa uji',
            'quantity' => 1,
            'unit' => 'JOB',
            'unit_price' => $nilai,
            'subtotal' => $nilai,
        ]);
        PenerimaanJasaDetail::create(['lpb_id' => $lpb->id, 'service_po_detail_id' => $jasa->id, 'progress_percent' => 100, 'amount' => $nilai]);

        return $lpb;
    }
}
