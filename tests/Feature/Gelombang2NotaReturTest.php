<?php

namespace Tests\Feature;

use App\Models\AccountingSetting;
use App\Models\Bahan;
use App\Models\FakturPembelian;
use App\Models\FakturPenjualan;
use App\Models\Jurnal;
use App\Models\PenerimaanBarang;
use App\Models\ReturPembelian;
use App\Models\ReturPenjualan;
use App\Models\SuratJalan;
use App\Models\User;
use App\Services\LaporanPajakDjpService;
use App\Services\PiutangAgingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\DataGelombang2;
use Tests\TestCase;

class Gelombang2NotaReturTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    public function test_a_sales_return_books_the_base_first_and_the_vat_only_when_the_return_note_is_approved(): void
    {
        [$suratJalan, $faktur] = $this->jualBerNomor(10, 100000);

        $retur = $this->returJual($suratJalan, 4);

        $this->assertSame([400000.0, 44000.0, ReturPenjualan::NOTA_MENUNGGU], [(float) $retur->total_dpp, (float) $retur->total_ppn, $retur->status_nota]);
        $this->assertArrayNotHasKey($this->akunSetelan(AccountingSetting::PPN_KELUARAN), $this->barisJurnal('RETUR_PENJUALAN', $retur->id));
        $this->assertSame([1110000.0 - 400000, 710000.0], [(float) $faktur->fresh()->grand_total, (float) $faktur->fresh()->sisa_tagihan]);
        $this->assertInvarianValid();
        $tahapSatu = $this->barisJurnal('RETUR_PENJUALAN', $retur->id);

        $this->nota($retur)->assertOk();
        $this->nota($retur)->assertStatus(422);

        $this->assertSame(1, Jurnal::where('sumber_transaksi', 'NOTA_RETUR_PENJUALAN')->where('reff_id', $retur->id)->count());
        $tahapDua = $this->barisJurnal('NOTA_RETUR_PENJUALAN', $retur->id);
        $this->assertSame([44000.0, 0.0], $tahapDua[$this->akunSetelan(AccountingSetting::PPN_KELUARAN)]);
        $this->assertSame([0.0, 44000.0], $tahapDua[$this->akunSetelan(AccountingSetting::PIUTANG_USAHA)]);
        $this->assertSame($tahapSatu, $this->barisJurnal('RETUR_PENJUALAN', $retur->id));
        $this->assertSame(666000.0, (float) $faktur->fresh()->sisa_tagihan);
        $this->assertInvarianValid();
    }

    public function test_three_partial_returns_add_up_to_exactly_the_invoice_vat(): void
    {
        [$suratJalan, $faktur] = $this->jualBerNomor(3, 33341);
        $this->assertSame(11003.0, (float) $faktur->total_ppn);

        $ppn = collect([1, 1, 1])->map(fn ($jumlah) => (float) $this->returJual($suratJalan, $jumlah)->total_ppn);

        $this->assertSame((float) $faktur->total_ppn, (float) $ppn->sum());
        ReturPenjualan::where('faktur_penjualan_id', $faktur->id)->get()->each(fn ($retur) => $this->nota($retur)->assertOk());
        $this->assertSame([0.0, 0.0], [(float) $faktur->fresh()->grand_total, (float) $faktur->fresh()->sisa_tagihan]);
        $this->assertInvarianValid();
    }

    public function test_the_return_note_waits_for_the_tax_number_and_only_accounting_may_fill_it(): void
    {
        $suratJalan = $this->pengiriman(5, true);
        $this->fakturJual($suratJalan);
        $retur = $this->returJual($suratJalan, 1);

        $this->nota($retur)->assertStatus(422);
        $this->assertSame(ReturPenjualan::NOTA_MENUNGGU, $retur->fresh()->status_nota);
        $this->assertNull($retur->fresh()->nomor_nota_retur);

        $this->nota($retur, [], User::ROLE_WAREHOUSE)->assertForbidden();
        $this->nota($retur, ['status_nota' => 'DITOLAK'])->assertStatus(422)->assertJsonValidationErrors('alasan_tolak_nota');
        $this->nota($retur, ['status_nota' => 'DITOLAK', 'alasan_tolak_nota' => 'Data pembeli salah'])->assertOk();
        $this->assertSame(0, Jurnal::where('sumber_transaksi', 'NOTA_RETUR_PENJUALAN')->where('reff_id', $retur->id)->count());

        $this->nomorPajak($retur->faktur);
        $this->nota($retur->fresh())->assertOk();
        $this->assertSame(ReturPenjualan::NOTA_DISETUJUI, $retur->fresh()->status_nota);
        $this->assertNull($retur->fresh()->alasan_tolak_nota);
    }

    public function test_a_return_of_an_invoice_without_vat_or_before_invoicing_needs_no_note(): void
    {
        $tanpaPpn = $this->pengiriman(5, false);
        $this->fakturJual($tanpaPpn);
        $this->assertSame(ReturPenjualan::NOTA_TIDAK_PERLU, $this->returJual($tanpaPpn, 1)->status_nota);

        $belumDitagih = $this->pengiriman(5, true);
        $retur = $this->returJual($belumDitagih, 1);
        $this->assertSame([ReturPenjualan::NOTA_TIDAK_PERLU, 0.0], [$retur->status_nota, (float) $retur->total_ppn]);
        $this->nota($retur)->assertStatus(422);
    }

    public function test_aging_between_the_two_stages_ties_out_with_the_ledger(): void
    {
        [$suratJalan, $faktur] = $this->jualBerNomor(10, 100000);
        $this->travelTo(today()->addDays(1));
        $retur = $this->returJual($suratJalan, 4);
        $this->travelBack();
        $selisihAwal = app(PiutangAgingService::class)->laporan(today())['tie_out']['selisih'];
        $this->assertSame($selisihAwal, app(PiutangAgingService::class)->laporan(today()->addDays(1))['tie_out']['selisih']);

        $this->nota($retur)->assertOk();
        $baris = app(PiutangAgingService::class)->laporan(today()->addDays(1))['baris']->firstWhere('faktur_id', $faktur->id);
        $this->assertSame(666000.0, $baris['sisa']);
        $baris = app(PiutangAgingService::class)->laporan(today())['baris']->firstWhere('faktur_id', $faktur->id);
        $this->assertSame(1110000.0, $baris['sisa']);
    }

    public function test_the_vat_report_lists_approved_returns_as_minus_lines_and_holds_the_rest(): void
    {
        $masa = today()->format('Y-m');
        $sebelum = app(LaporanPajakDjpService::class)->ringkasan($masa);
        [$suratJalan, $faktur] = $this->jualBerNomor(10, 145000);
        $retur = $this->returJual($suratJalan, 2);

        $laporan = app(LaporanPajakDjpService::class)->ringkasan($masa);
        $tertahan = $laporan['returBelumBisaDilaporkan']->firstWhere('nomor', $retur->nomor);
        $this->assertSame([-290000.0, -31900.0], [$tertahan['dpp'], $tertahan['ppn']]);
        $this->assertNotEmpty($tertahan['alasan']);
        $this->assertNull($laporan['returDilaporkan']->firstWhere('nomor', $retur->nomor));

        $this->nota($retur)->assertOk();
        $laporan = app(LaporanPajakDjpService::class)->ringkasan($masa);
        $baris = $laporan['returDilaporkan']->firstWhere('nomor', $retur->nomor);
        $this->assertSame([-290000.0, -31900.0], [$baris['dpp'], $baris['ppn']]);
        $this->assertSame($laporan['rekonsiliasiPpnKeluaran']['ppn_spt'], $laporan['total_ppn_setelah_retur']);
        $this->assertSame($sebelum['rekonsiliasiPpnKeluaran']['selisih'], $laporan['rekonsiliasiPpnKeluaran']['selisih']);
        $this->assertStringNotContainsString($retur->nomor, app(LaporanPajakDjpService::class)->xmlFakturKeluaran($masa));
        $this->assertSame((float) $faktur->total_dpp, (float) $faktur->fresh()->total_dpp);
    }

    public function test_a_return_note_dated_in_another_month_is_held(): void
    {
        [$suratJalan] = $this->jualBerNomor(10, 100000);
        $retur = $this->returJual($suratJalan, 2);

        $this->nota($retur, ['tanggal_nota_retur' => today()->addMonthNoOverflow()->toDateString()])->assertOk();

        $laporan = app(LaporanPajakDjpService::class)->ringkasan(today()->format('Y-m'));
        $this->assertNotNull($laporan['returBelumBisaDilaporkan']->firstWhere('nomor', $retur->nomor));
    }

    public function test_a_purchase_return_reduces_the_payable_by_the_supplier_price_in_both_directions(): void
    {
        foreach ([1500.0, -500.0] as $geser) {
            [$lpb, $invoice] = $this->beli(10, 10000, ['is_ppn' => 1, 'diskon' => 10000, 'diskon_di_faktur_pajak' => 1]);
            $lapisan = DB::table('wms_layer_persediaan')->where('source_type', 'LPB_DETAIL')->where('source_id', $lpb->details->first()->id);
            $lapisan->update(['unit_cost' => 10000 + $geser]);
            $stokSebelum = (float) $lapisan->value('remaining_quantity');

            $retur = $this->returBeli($lpb, 4);
            $jurnal = $this->barisJurnal('RETUR_PEMBELIAN', $retur->id);

            $this->assertSame([36000.0, 0.0], $jurnal[$this->akunSetelan(AccountingSetting::HUTANG_USAHA)]);
            $this->assertSame([4000.0, 0.0], $jurnal[$this->akunSetelan(AccountingSetting::DISKON_PEMBELIAN)]);
            $selisih = 4 * (10000 + $geser) - 40000;
            $this->assertSame([max($selisih, 0.0), max(-$selisih, 0.0)], $jurnal[$this->akunSetelan(AccountingSetting::BIAYA_ONGKIR)]);
            $this->assertSame([36000.0, 3960.0, ReturPembelian::NOTA_MENUNGGU], [(float) $retur->dpp, (float) $retur->ppn, $retur->status_nota]);
            $this->assertSame($stokSebelum - 4, (float) $lapisan->value('remaining_quantity'));
            $this->assertSame(99900.0 - 36000, (float) $invoice->fresh()->sisa_tagihan);

            $this->notaBeli($retur)->assertOk();
            $this->notaBeli($retur)->assertStatus(422);
            $tahapDua = $this->barisJurnal('NOTA_RETUR_PEMBELIAN', $retur->id);
            $this->assertSame([3960.0, 0.0], $tahapDua[$this->akunSetelan(AccountingSetting::HUTANG_USAHA)]);
            $this->assertSame([0.0, 3960.0], $tahapDua[$this->akunSetelan(AccountingSetting::PPN_MASUKAN)]);
            $this->assertSame($jurnal, $this->barisJurnal('RETUR_PEMBELIAN', $retur->id));
            $this->assertSame(99900.0 - 39960, (float) $invoice->fresh()->sisa_tagihan);
        }
    }

    public function test_returns_on_a_paid_invoice_create_two_separate_supplier_advances_and_reversal_cancels_both(): void
    {
        [$lpb, $invoice] = $this->beli(10, 10000, ['is_ppn' => 1]);
        $this->actingAs($this->pengguna(User::ROLE_FINANCE))->postJson(route('pembayaran-faktur.store'), [
            'payment_number' => app(\App\Services\DocumentNumberService::class)->financial('PY'),
            'invoice_lpb_id' => $invoice->id,
            'tanggal_pembayaran' => today()->toDateString(),
            'metode_pembayaran' => 'Transfer',
            'coa_kas_bank_id' => $this->kasBank(),
            'jumlah_pembayaran' => 111000,
        ])->assertCreated();

        $retur = $this->returBeli($lpb, 4);
        $this->notaBeli($retur)->assertOk();
        $retur->refresh();

        $this->assertNotNull($retur->advance_payment_id);
        $this->assertNotNull($retur->ppn_advance_payment_id);
        $this->assertNotSame($retur->advance_payment_id, $retur->ppn_advance_payment_id);
        $this->assertSame([40000.0, 4400.0], DB::table('wms_pembayaran_faktur')
            ->whereIn('id', [$retur->advance_payment_id, $retur->ppn_advance_payment_id])
            ->orderBy('id')->pluck('kelebihan_pembayaran')->map(fn ($nilai) => (float) $nilai)->all());

        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->post(route('wms-control.retur-pembelian.reverse', $retur), ['reason' => 'Salah catat retur uji', 'konfirmasi_nota_dibatalkan' => 1])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING_MANAGER))
            ->post(route('permintaan-persetujuan.approve', \App\Models\PermintaanPersetujuan::latest('id')->firstOrFail()))
            ->assertSessionHasNoErrors();

        $this->assertSame(ReturPembelian::REVERSED, $retur->fresh()->status);
        $this->assertSame(['VOID', 'VOID'], DB::table('wms_pembayaran_faktur')
            ->whereIn('id', [$retur->advance_payment_id, $retur->ppn_advance_payment_id])->pluck('status')->all());
        $this->assertSame('REVERSED', Jurnal::where('sumber_transaksi', 'NOTA_RETUR_PEMBELIAN')->where('reff_id', $retur->id)->value('status'));
        $this->assertInvarianValid();
    }

    public function test_a_return_before_the_supplier_invoice_reduces_grni_without_vat(): void
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 10000);
        $retur = $this->returBeli($lpb, 4);

        $this->assertSame([ReturPembelian::NOTA_TIDAK_PERLU, 0.0], [$retur->status_nota, (float) $retur->ppn]);
        $this->notaBeli($retur)->assertStatus(422);
        $this->assertInvarianValid();
    }

    private function akunSetelan(string $kunci): int
    {
        return AccountingSetting::accountId($kunci);
    }

    private function jualBerNomor(float $jumlah, float $harga): array
    {
        $suratJalan = $this->pengiriman($jumlah, true, $harga);
        $faktur = $this->fakturJual($suratJalan);
        $this->nomorPajak($faktur);

        return [$suratJalan, $faktur->fresh()];
    }

    private function nomorPajak(FakturPenjualan $faktur): void
    {
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->postJson(route('faktur-penjualan.nomor-pajak', $faktur), [
            'no_faktur_pajak' => str_pad((string) random_int(1, 999999999), 17, '0', STR_PAD_LEFT),
            'tanggal_faktur_pajak' => today()->toDateString(),
        ])->assertOk();
    }

    private function returJual(SuratJalan $suratJalan, float $jumlah): ReturPenjualan
    {
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->post(route('surat-jalan.retur', $suratJalan), [
            'tanggal' => today()->toDateString(),
            'alasan' => 'Barang cacat saat diterima',
            'details' => [['surat_jalan_detail_id' => $suratJalan->details->first()->id, 'jumlah' => $jumlah]],
        ])->assertSessionHasNoErrors();

        return ReturPenjualan::where('surat_jalan_id', $suratJalan->id)->latest('id')->firstOrFail();
    }

    private function nota(ReturPenjualan $retur, array $lain = [], int $peran = User::ROLE_ACCOUNTING)
    {
        return $this->actingAs($this->pengguna($peran))->postJson(route('retur-penjualan.nota-retur', $retur), $lain + [
            'nomor_nota_retur' => $this->kode('NR'),
            'tanggal_nota_retur' => today()->toDateString(),
            'status_nota' => 'DISETUJUI',
        ]);
    }

    private function notaBeli(ReturPembelian $retur)
    {
        return $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->postJson(route('retur-pembelian.nota-retur', $retur), [
            'nomor_nota_retur' => $this->kode('NR'),
            'tanggal_nota_retur' => today()->toDateString(),
            'status_nota' => 'DISETUJUI',
        ]);
    }

    private function beli(float $jumlah, float $harga, array $lain): array
    {
        $lpb = $this->terima($this->gudangBaru(), $jumlah, $harga);
        $id = $this->fakturkan($lpb, $lain)->assertCreated()->json('data.id');

        return [$lpb->fresh('details'), $this->setujuiFaktur($id)];
    }

    private function returBeli(PenerimaanBarang $lpb, float $jumlah): ReturPembelian
    {
        $id = $this->actingAs($this->superAdmin())->postJson(route('retur-pembelian.store'), [
            'lpb_id' => $lpb->id,
            'tanggal' => today()->toDateString(),
            'alasan' => 'Barang tidak sesuai pesanan',
            'details' => [['lpb_detail_id' => $lpb->details->first()->id, 'jumlah_retur' => $jumlah]],
        ])->assertCreated()->json('data.id');

        return ReturPembelian::findOrFail($id);
    }
}
