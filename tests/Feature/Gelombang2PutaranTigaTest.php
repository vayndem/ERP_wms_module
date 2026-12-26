<?php

namespace Tests\Feature;

use App\Models\Bahan;
use App\Models\FakturPembelian;
use App\Models\PenerimaanBarang;
use App\Models\PermintaanPersetujuan;
use App\Models\ReturPembelian;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\DataGelombang2;
use Tests\TestCase;

class Gelombang2PutaranTigaTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    public function test_a_fully_returned_invoice_is_paid_and_unpaid_again_after_the_return_is_reversed(): void
    {
        [$lpb, $faktur] = $this->beli();
        $retur = $this->returPenuh($lpb);

        $faktur->refresh();
        $this->assertSame([FakturPembelian::PAID, 0.0], [$faktur->status, (float) $faktur->sisa_tagihan]);
        $this->assertFalse($faktur->bisaDibayar());
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->postJson(route('faktur-pembelian.nota-diskon', $faktur->id), ['nomor' => $this->kode('NK'), 'tanggal' => today()->toDateString(), 'jenis' => 'TANPA_FP', 'nilai' => 1])
            ->assertStatus(422);
        $this->actingAs($this->superAdmin())->deleteJson(route('faktur-pembelian.destroy', $faktur->id))->assertStatus(422);
        $this->assertInvarianValid();

        $this->balik($retur);

        $faktur->refresh();
        $this->assertSame([FakturPembelian::UNPAID, 1000000.0], [$faktur->status, (float) $faktur->sisa_tagihan]);
        $this->assertInvarianValid();
    }

    public function test_a_taxed_invoice_turns_paid_only_once_the_return_note_clears_the_vat(): void
    {
        [$lpb, $faktur] = $this->beli(['is_ppn' => 1]);
        $retur = $this->returPenuh($lpb);

        $this->assertSame([FakturPembelian::UNPAID, 110000.0], [$faktur->fresh()->status, (float) $faktur->fresh()->sisa_tagihan]);
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->postJson(route('retur-pembelian.nota-retur', $retur), [
            'status_nota' => 'DISETUJUI', 'nomor_nota_retur' => $this->kode('NR'), 'tanggal_nota_retur' => today()->toDateString(),
        ])->assertOk();
        $this->assertSame([FakturPembelian::PAID, 0.0], [$faktur->fresh()->status, (float) $faktur->fresh()->sisa_tagihan]);

        $this->balik($retur);

        $this->assertSame([FakturPembelian::UNPAID, 1110000.0], [$faktur->fresh()->status, (float) $faktur->fresh()->sisa_tagihan]);
        $this->assertInvarianValid();
    }

    public function test_counting_a_material_without_stock_in_the_warehouse_says_why(): void
    {
        $gudang = $this->gudangBaru();
        $bahan = Bahan::firstOrFail();

        $this->actingAs($this->superAdmin())->postJson(route('stock-opname.store'), [
            'warehouse_id' => $gudang->id,
            'cutoff_at' => now()->toDateTimeString(),
            'items' => [['bahan_id' => $bahan->id, 'physical_quantity' => 1]],
        ])->assertStatus(422)->assertJsonPath('message', "{$bahan->nama} belum punya stok di gudang ini, jadi belum bisa diopname.");
    }

    public function test_dates_before_2000_are_rejected(): void
    {
        [$lpb, $faktur] = $this->beli(['is_ppn' => 1]);
        $this->actingAs($this->superAdmin());

        foreach (['0000-01-01', '0001-01-01', '1999-12-31'] as $tanggal) {
            $this->postJson(route('faktur-pembelian.nomor-pajak', $faktur->id), ['no_faktur_pajak' => '01002600000000009', 'tanggal_faktur_pajak' => $tanggal])
                ->assertStatus(422)->assertJsonValidationErrors('tanggal_faktur_pajak');
            $this->postJson(route('retur-pembelian.store'), ['lpb_id' => $lpb->id, 'tanggal' => $tanggal, 'alasan' => 'Barang tidak sesuai pesanan', 'details' => [['lpb_detail_id' => $lpb->details->first()->id, 'jumlah_retur' => 1]]])
                ->assertStatus(422)->assertJsonValidationErrors('tanggal');
            $this->postJson(route('stock-opname.store'), ['warehouse_id' => $lpb->gudang_id, 'cutoff_at' => $tanggal, 'items' => [['bahan_id' => $lpb->details->first()->id_bahan, 'physical_quantity' => 1]]])
                ->assertStatus(422)->assertJsonValidationErrors('cutoff_at');
        }
    }

    private function beli(array $lain = []): array
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 100000);
        $faktur = $this->setujuiFaktur($this->fakturkan($lpb, $lain)->assertCreated()->json('data.id'));

        return [$lpb->fresh('details'), $faktur];
    }

    private function returPenuh(PenerimaanBarang $lpb): ReturPembelian
    {
        $id = $this->actingAs($this->superAdmin())->postJson(route('retur-pembelian.store'), [
            'lpb_id' => $lpb->id,
            'tanggal' => today()->toDateString(),
            'alasan' => 'Barang tidak sesuai pesanan',
            'details' => [['lpb_detail_id' => $lpb->details->first()->id, 'jumlah_retur' => 10]],
        ])->assertCreated()->json('data.id');

        return ReturPembelian::findOrFail($id);
    }

    private function balik(ReturPembelian $retur): void
    {
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->post(route('wms-control.retur-pembelian.reverse', $retur), ['reason' => 'Salah catat retur uji', 'konfirmasi_nota_dibatalkan' => 1])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING_MANAGER))
            ->post(route('permintaan-persetujuan.approve', PermintaanPersetujuan::latest('id')->firstOrFail()))
            ->assertSessionHasNoErrors();
        $this->assertSame(ReturPembelian::REVERSED, $retur->fresh()->status);
    }
}
