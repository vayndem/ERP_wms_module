<?php

namespace Tests\Feature;

use App\Models\AccountingSetting;
use App\Models\FakturPembelian;
use App\Models\NotaDiskonPembelian;
use App\Models\PenerimaanBarang;
use App\Models\ReturPembelian;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\DataGelombang2;
use Tests\TestCase;

class Gelombang2PutaranDuaTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    public function test_updating_an_invoice_keeps_its_receipt_marked_as_billed(): void
    {
        [$lpb, $faktur] = $this->draf();

        $this->ubah($faktur, $lpb)->assertOk();

        $this->assertSame($faktur->no_invoice, $lpb->fresh()->no_invoice);
        $this->fakturkan($lpb)->assertStatus(422);
        $this->assertInvarianValid();
    }

    public function test_a_receipt_listed_on_an_active_invoice_cannot_be_billed_again(): void
    {
        [$lpb, $faktur] = $this->draf();
        PenerimaanBarang::whereKey($lpb->id)->update(['no_invoice' => null]);

        $this->fakturkan($lpb)->assertStatus(422);
        $this->assertSame(1, DB::table('wms_faktur_pembelian_penerimaan')->where('lpb_id', $lpb->id)->count());
    }

    public function test_extreme_dates_are_rejected_instead_of_failing(): void
    {
        $tanggal = '999999-01-01';
        [$lpb, $faktur] = $this->beli();
        $retur = $this->retur($lpb, 1);
        $suratJalan = $this->pengiriman(4, true);
        $fakturJual = $this->fakturJual($suratJalan);
        $returJual = $this->actingAs($this->superAdmin())->postJson(route('surat-jalan.retur', $suratJalan), [
            'tanggal' => today()->toDateString(),
            'alasan' => 'Barang tidak sesuai pesanan',
            'details' => [['surat_jalan_detail_id' => $suratJalan->details->first()->id, 'jumlah' => 1]],
        ]);
        $returJual->assertSessionHasNoErrors();
        $returJualId = DB::table('wms_retur_penjualan')->where('surat_jalan_id', $suratJalan->id)->value('id');
        $this->actingAs($this->superAdmin());

        $this->postJson(route('faktur-pembelian.nomor-pajak', $faktur->id), ['no_faktur_pajak' => '01002600000000001', 'tanggal_faktur_pajak' => $tanggal])
            ->assertStatus(422)->assertJsonValidationErrors('tanggal_faktur_pajak');
        $this->postJson(route('faktur-penjualan.nomor-pajak', $fakturJual), ['no_faktur_pajak' => '01002600000000002', 'tanggal_faktur_pajak' => $tanggal])
            ->assertStatus(422)->assertJsonValidationErrors('tanggal_faktur_pajak');
        $this->postJson(route('faktur-pembelian.nota-diskon', $faktur->id), ['nomor' => 'NK-X', 'tanggal' => $tanggal, 'jenis' => 'TANPA_FP', 'nilai' => 1000])
            ->assertStatus(422)->assertJsonValidationErrors('tanggal');
        $this->postJson(route('retur-pembelian.nota-retur', $retur), ['status_nota' => 'DISETUJUI', 'nomor_nota_retur' => 'NR-1', 'tanggal_nota_retur' => $tanggal])
            ->assertStatus(422)->assertJsonValidationErrors('tanggal_nota_retur');
        $this->postJson(route('retur-penjualan.nota-retur', $returJualId), ['status_nota' => 'DISETUJUI', 'nomor_nota_retur' => 'NR-2', 'tanggal_nota_retur' => $tanggal])
            ->assertStatus(422)->assertJsonValidationErrors('tanggal_nota_retur');
        $this->postJson(route('retur-pembelian.store'), ['lpb_id' => $lpb->id, 'tanggal' => $tanggal, 'alasan' => 'Barang tidak sesuai pesanan', 'details' => [['lpb_detail_id' => $lpb->details->first()->id, 'jumlah_retur' => 1]]])
            ->assertStatus(422)->assertJsonValidationErrors('tanggal');
    }

    public function test_returns_after_a_discount_take_only_what_is_left_of_the_invoice(): void
    {
        foreach ([
            'TANPA_FP' => [[], 1010000.0, [360000.0, 44000.0], [540000.0, 66000.0], 0.0],
            'FP_PENGGANTI' => [['no_faktur_pajak_pengganti' => '01102600000000001', 'tanggal_faktur_pajak_pengganti' => today()->toDateString()], 999000.0, [360000.0, 39600.0], [540000.0, 59400.0], 0.0],
            'POTONG_PPH' => [['pph' => 15000, 'nomor_bukti_potong' => 'BP-7'], 1025000.0, [360000.0, 44000.0], [540000.0, 66000.0], 15000.0],
        ] as $jenis => [$lain, $hutang, $pertama, $kedua, $sisa]) {
            [$lpb, $faktur] = $this->beli();
            $this->diskon($faktur, $lain + ['jenis' => $jenis]);
            $this->assertSame($hutang, (float) $faktur->fresh()->sisa_tagihan, $jenis);

            foreach ([[4, $pertama, 40000.0], [6, $kedua, 60000.0]] as [$jumlah, $harap, $porsi]) {
                $retur = $this->retur($lpb, $jumlah);
                $jurnal = $this->barisJurnal('RETUR_PEMBELIAN', $retur->id);

                $this->assertSame($harap, [(float) $retur->nilai_bersih, (float) $retur->ppn], $jenis);
                $this->assertSame([$harap[0], 0.0], $jurnal[$this->akun(AccountingSetting::HUTANG_USAHA)], $jenis);
                $this->assertSame([$porsi, 0.0], $jurnal[$this->akun(AccountingSetting::DISKON_PEMBELIAN)], $jenis);
                $this->notaBeli($retur);
            }

            $this->assertSame($sisa, (float) $faktur->fresh()->sisa_tagihan, $jenis);
            $this->assertInvarianValid();
        }
    }

    public function test_uneven_returns_after_a_discount_add_up_to_the_exact_rest(): void
    {
        [$lpb, $faktur] = $this->beli();
        $this->diskon($faktur);
        $retur = collect([3, 3, 4])->map(fn ($jumlah) => $this->retur($lpb, $jumlah));

        $this->assertSame(900000.0, round($retur->sum(fn ($baris) => (float) $baris->nilai_bersih), 2));
        $this->assertSame(110000.0, round($retur->sum(fn ($baris) => (float) $baris->ppn), 2));
    }

    public function test_a_paid_invoice_turns_the_net_return_into_a_supplier_advance(): void
    {
        [$lpb, $faktur] = $this->beli();
        $this->actingAs($this->pengguna(User::ROLE_FINANCE))->postJson(route('pembayaran-faktur.store'), [
            'payment_number' => app(\App\Services\DocumentNumberService::class)->financial('PY'),
            'invoice_lpb_id' => $faktur->id,
            'tanggal_pembayaran' => today()->toDateString(),
            'metode_pembayaran' => 'Transfer',
            'coa_kas_bank_id' => $this->kasBank(),
            'jumlah_pembayaran' => 1110000,
        ])->assertCreated();
        $this->diskon($faktur);
        foreach ([4, 6] as $jumlah) {
            $this->notaBeli($this->retur($lpb, $jumlah));
        }

        $this->assertSame(0.0, (float) $faktur->fresh()->sisa_tagihan);
        $this->assertSame(1110000.0, (float) DB::table('wms_pembayaran_faktur')->where('invoice_lpb_id', $faktur->id)->sum('kelebihan_pembayaran'));
        $this->assertInvarianValid();
    }

    public function test_the_cost_difference_stays_apart_from_the_discount_share(): void
    {
        [$lpb, $faktur] = $this->beli();
        DB::table('wms_layer_persediaan')->where('source_type', 'LPB_DETAIL')->where('source_id', $lpb->details->first()->id)->update(['unit_cost' => 105000]);
        $this->diskon($faktur);

        $jurnal = $this->barisJurnal('RETUR_PEMBELIAN', $this->retur($lpb, 4)->id);

        $this->assertSame([40000.0, 0.0], $jurnal[$this->akun(AccountingSetting::DISKON_PEMBELIAN)]);
        $this->assertSame([20000.0, 0.0], $jurnal[$this->akun(AccountingSetting::BIAYA_ONGKIR)]);
    }

    public function test_an_unapproved_discount_does_not_change_the_return(): void
    {
        [$lpb, $faktur] = $this->beli();
        $this->diskon($faktur, [], false);

        $this->assertSame(400000.0, (float) $this->retur($lpb, 4)->nilai_bersih);
    }

    public function test_a_later_discount_is_limited_by_the_net_value_of_earlier_returns(): void
    {
        [$lpb, $faktur] = $this->beli();
        $this->diskon($faktur);
        $this->retur($lpb, 4);
        $kirim = fn ($nilai) => $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->postJson(route('faktur-pembelian.nota-diskon', $faktur->id), ['nomor' => $this->kode('NK'), 'tanggal' => today()->toDateString(), 'jenis' => 'TANPA_FP', 'nilai' => $nilai]);

        $kirim(540001)->assertStatus(422);
        $kirim(540000)->assertCreated();
    }

    public function test_a_replacement_tax_invoice_is_refused_after_a_taxed_return(): void
    {
        [$lpb, $faktur] = $this->beli();
        $nota = $this->diskon($faktur, ['jenis' => 'FP_PENGGANTI', 'no_faktur_pajak_pengganti' => '01102600000000002', 'tanggal_faktur_pajak_pengganti' => today()->toDateString()], false);
        $this->retur($lpb, 4);

        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING_MANAGER))->postJson(route('nota-diskon-pembelian.setujui', $nota))->assertStatus(422);
        $this->assertSame(NotaDiskonPembelian::MENUNGGU, NotaDiskonPembelian::findOrFail($nota)->status);
    }

    public function test_the_return_preview_matches_the_saved_return_and_writes_nothing(): void
    {
        [$lpb, $faktur] = $this->beli();
        $this->diskon($faktur);
        $isi = ['lpb_id' => $lpb->id, 'details' => [['lpb_detail_id' => $lpb->details->first()->id, 'jumlah_retur' => 4]]];

        $this->actingAs($this->pengguna(User::ROLE_FINANCE))->postJson(route('retur-pembelian.pratinjau'), $isi)->assertForbidden();
        $this->actingAs($this->superAdmin())->postJson(route('retur-pembelian.pratinjau'), $isi)->assertOk()
            ->assertJsonPath('data.ada_faktur', true)
            ->assertJsonPath('data.total_pemasok', 400000)
            ->assertJsonPath('data.porsi_diskon', 40000)
            ->assertJsonPath('data.nilai_bersih', 360000)
            ->assertJsonPath('data.ppn', 44000);
        $this->assertSame(0, ReturPembelian::where('lpb_id', $lpb->id)->count());

        $isi['details'][0]['jumlah_retur'] = 11;
        $this->actingAs($this->superAdmin())->postJson(route('retur-pembelian.pratinjau'), $isi)->assertStatus(422);

        $lain = $this->terima($this->gudangBaru(), 1, 1000);
        $this->actingAs($this->superAdmin())->postJson(route('retur-pembelian.pratinjau'), ['lpb_id' => $lpb->id, 'details' => [['lpb_detail_id' => $lain->details->first()->id, 'jumlah_retur' => 1]]])
            ->assertStatus(422);
    }

    public function test_returning_more_than_was_delivered_says_so_even_when_partly_billed(): void
    {
        $suratJalan = $this->pengiriman(4);
        $this->fakturJual($suratJalan);

        $respons = $this->actingAs($this->superAdmin())->postJson(route('surat-jalan.retur', $suratJalan), [
            'tanggal' => today()->toDateString(),
            'alasan' => 'Barang tidak sesuai pesanan',
            'details' => [['surat_jalan_detail_id' => $suratJalan->details->first()->id, 'jumlah' => 5]],
        ]);

        $respons->assertSessionHasErrors('surat_jalan');
        $this->assertStringContainsString('melebihi jumlah yang dikirim', session('errors')->first('surat_jalan'));
    }

    private function akun(string $kunci): int
    {
        return AccountingSetting::accountId($kunci);
    }

    private function beli(): array
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 100000);
        $faktur = $this->setujuiFaktur($this->fakturkan($lpb, ['is_ppn' => 1])->assertCreated()->json('data.id'));

        return [$lpb->fresh('details'), $faktur];
    }

    private function draf(): array
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 100000);
        $faktur = FakturPembelian::findOrFail($this->fakturkan($lpb)->assertCreated()->json('data.id'));

        return [$lpb, $faktur];
    }

    private function ubah(FakturPembelian $faktur, PenerimaanBarang $lpb)
    {
        return $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->putJson(route('faktur-pembelian.update', $faktur->id), [
            'no_invoice' => $faktur->no_invoice,
            'lpb_ids' => [$lpb->id],
            'kode_supplier' => $faktur->kode_supplier,
            'tanggal' => today()->toDateString(),
            'is_ppn' => 0,
        ]);
    }

    private function diskon(FakturPembelian $faktur, array $lain = [], bool $setujui = true): int
    {
        $id = $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->postJson(route('faktur-pembelian.nota-diskon', $faktur->id), $lain + [
            'nomor' => $this->kode('NK'),
            'tanggal' => today()->toDateString(),
            'jenis' => 'TANPA_FP',
            'nilai' => 100000,
        ])->assertCreated()->json('data.id');
        if ($setujui) {
            $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING_MANAGER))->postJson(route('nota-diskon-pembelian.setujui', $id))->assertOk();
        }

        return $id;
    }

    private function retur(PenerimaanBarang $lpb, float $jumlah): ReturPembelian
    {
        $id = $this->actingAs($this->superAdmin())->postJson(route('retur-pembelian.store'), [
            'lpb_id' => $lpb->id,
            'tanggal' => today()->toDateString(),
            'alasan' => 'Barang tidak sesuai pesanan',
            'details' => [['lpb_detail_id' => $lpb->details->first()->id, 'jumlah_retur' => $jumlah]],
        ])->assertCreated()->json('data.id');

        return ReturPembelian::findOrFail($id);
    }

    private function notaBeli(ReturPembelian $retur): void
    {
        if ($retur->status_nota !== ReturPembelian::NOTA_MENUNGGU) {
            return;
        }

        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->postJson(route('retur-pembelian.nota-retur', $retur), [
            'status_nota' => 'DISETUJUI',
            'nomor_nota_retur' => $this->kode('NR'),
            'tanggal_nota_retur' => today()->toDateString(),
        ])->assertOk();
    }
}
