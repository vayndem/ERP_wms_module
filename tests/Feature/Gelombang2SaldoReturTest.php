<?php

namespace Tests\Feature;

use App\Models\AccountingSetting;
use App\Models\FakturPenjualan;
use App\Models\ReturPenjualan;
use App\Models\SuratJalan;
use App\Models\UangMukaPelanggan;
use App\Models\User;
use App\Services\PiutangAgingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\DataGelombang2;
use Tests\TestCase;

class Gelombang2SaldoReturTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    public function test_a_full_return_of_a_paid_vat_invoice_becomes_balance_in_two_stages(): void
    {
        [$suratJalan, $faktur] = $this->jual(1110000);

        $retur = $this->returJual($suratJalan, 10);

        $this->assertSame(1000000.0, UangMukaPelanggan::saldoPelanggan($faktur->pelanggan_id));
        $jurnal = $this->barisJurnal('RETUR_PENJUALAN', $retur->id);
        $this->assertSame([0.0, 1000000.0], $jurnal[$this->akunSetelan(AccountingSetting::UANG_MUKA_PELANGGAN)]);
        $this->assertArrayNotHasKey($this->akunSetelan(AccountingSetting::PIUTANG_USAHA), $jurnal);
        $this->assertInvarianValid();

        $this->nota($retur)->assertOk();

        $this->assertSame(1110000.0, UangMukaPelanggan::saldoPelanggan($faktur->pelanggan_id));
        $this->assertSame(1, UangMukaPelanggan::where('retur_penjualan_id', $retur->id)->count());
        $tahapDua = $this->barisJurnal('NOTA_RETUR_PENJUALAN', $retur->id);
        $this->assertSame([0.0, 110000.0], $tahapDua[$this->akunSetelan(AccountingSetting::UANG_MUKA_PELANGGAN)]);
        $this->assertSame([FakturPenjualan::PAID, 1110000.0], [$faktur->fresh()->status, (float) $faktur->fresh()->grand_total]);
        $this->assertInvarianValid();
    }

    public function test_a_rejected_return_note_leaves_the_balance_without_the_vat(): void
    {
        [$suratJalan, $faktur] = $this->jual(1110000);
        $retur = $this->returJual($suratJalan, 10);

        $this->nota($retur, ['status_nota' => 'DITOLAK', 'alasan_tolak_nota' => 'Data pembeli salah'])->assertOk();

        $this->assertSame(1000000.0, UangMukaPelanggan::saldoPelanggan($faktur->pelanggan_id));
        $this->assertInvarianValid();
    }

    public function test_a_partly_paid_invoice_reduces_the_receivable_first(): void
    {
        [$suratJalan, $faktur] = $this->jual(610000);

        $retur = $this->returJual($suratJalan, 10);

        $this->assertSame([500000.0, 500000.0], [(float) $retur->porsi_piutang, (float) $retur->porsi_saldo]);
        $this->assertSame(0.0, (float) $faktur->fresh()->sisa_tagihan);
        $this->assertSame(500000.0, UangMukaPelanggan::saldoPelanggan($faktur->pelanggan_id));

        $this->nota($retur)->assertOk();

        $this->assertSame(610000.0, UangMukaPelanggan::saldoPelanggan($faktur->pelanggan_id));
        $this->assertSame(0.0, (float) $faktur->fresh()->sisa_tagihan);
        $this->assertNull(app(PiutangAgingService::class)->laporan(today())['baris']->firstWhere('faktur_id', $faktur->id));
        $this->assertInvarianValid();
    }

    public function test_the_balance_can_be_spent_once_only_by_its_customer_under_a_row_lock(): void
    {
        [$suratJalan, $faktur] = $this->jual(1110000);
        $retur = $this->returJual($suratJalan, 10);
        $saldo = UangMukaPelanggan::where('retur_penjualan_id', $retur->id)->firstOrFail();

        $orangLain = $this->fakturJual($this->pengiriman(20, false));
        $this->pakai($orangLain, $saldo, 1000)->assertSessionHasErrors();

        $tagihan = $this->fakturJual($this->pengiriman(20, false, 100000, $faktur->pelanggan));
        $this->pakai($tagihan, $saldo, 1000001)->assertSessionHasErrors();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->pakai($tagihan, $saldo, 1000000)->assertSessionHasNoErrors();
        $kunci = collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => str_contains($sql, 'for update'));
        DB::disableQueryLog();
        $this->assertTrue($kunci->contains(fn ($sql) => str_contains($sql, 'wms_uang_muka_pelanggan')));

        $this->pakai($tagihan, $saldo, 1)->assertSessionHasErrors();
        $this->assertSame(UangMukaPelanggan::TERPAKAI, $saldo->fresh()->status);
        $this->assertInvarianValid();

        $this->nota($retur)->assertOk();
        $this->assertSame([UangMukaPelanggan::AKTIF, 110000.0], [$saldo->fresh()->status, (float) $saldo->fresh()->sisa]);
        $this->assertInvarianValid();
    }

    public function test_a_paid_invoice_without_vat_moves_the_whole_value_at_once(): void
    {
        $suratJalan = $this->pengiriman(10, false);
        $faktur = $this->fakturJual($suratJalan);
        $this->bayar($faktur, 1000000);

        $retur = $this->returJual($suratJalan, 10);

        $this->assertSame(ReturPenjualan::NOTA_TIDAK_PERLU, $retur->status_nota);
        $this->assertSame(1000000.0, UangMukaPelanggan::saldoPelanggan($faktur->pelanggan_id));
        $this->assertInvarianValid();
    }

    public function test_the_balance_reconciliation_card_opens_its_detail(): void
    {
        [$suratJalan] = $this->jual(1110000);
        $this->returJual($suratJalan, 10);

        $baris = $this->actingAs($this->superAdmin())->get(route('reconciliation.show', 'saldo_pelanggan'))
            ->assertOk()->viewData('rows');

        $this->assertTrue($baris->contains(fn ($item) => (float) $item->nilai === 1000000.0));
    }

    private function akunSetelan(string $kunci): int
    {
        return AccountingSetting::accountId($kunci);
    }

    private function jual(float $dibayar): array
    {
        $suratJalan = $this->pengiriman(10, true);
        $faktur = $this->fakturJual($suratJalan);
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->postJson(route('faktur-penjualan.nomor-pajak', $faktur), [
            'no_faktur_pajak' => str_pad((string) random_int(1, 999999999), 17, '0', STR_PAD_LEFT),
            'tanggal_faktur_pajak' => today()->toDateString(),
        ])->assertOk();
        $this->bayar($faktur, $dibayar);

        return [$suratJalan, $faktur->fresh()];
    }

    private function bayar(FakturPenjualan $faktur, float $jumlah): void
    {
        $this->actingAs($this->superAdmin())->post(route('faktur-penjualan.bayar', $faktur), [
            'tanggal' => today()->toDateString(),
            'coa_kas_bank_id' => $this->kasBank(),
            'jumlah' => $jumlah,
        ])->assertSessionHasNoErrors();
    }

    private function pakai(FakturPenjualan $faktur, UangMukaPelanggan $saldo, float $jumlah)
    {
        $this->app['session']->forget('errors');

        return $this->actingAs($this->superAdmin())->post(route('faktur-penjualan.uang-muka', $faktur), [
            'uang_muka_id' => $saldo->id,
            'jumlah' => $jumlah,
            'tanggal' => today()->toDateString(),
        ]);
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

    private function nota(ReturPenjualan $retur, array $lain = [])
    {
        return $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->postJson(route('retur-penjualan.nota-retur', $retur), $lain + [
            'nomor_nota_retur' => $this->kode('NR'),
            'tanggal_nota_retur' => today()->toDateString(),
            'status_nota' => 'DISETUJUI',
        ]);
    }
}
