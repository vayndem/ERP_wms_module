<?php

namespace Tests\Feature;

use App\Models\UangMukaPelanggan;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\DataGelombang2;
use Tests\TestCase;

class TanggalBayarTidakBolehMasaDepanTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    private const PESAN = 'tidak boleh di masa depan. Isi hari ini atau tanggal sebelumnya.';

    public function test_supplier_payment_refuses_tomorrow_and_accepts_today(): void
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 100000);
        $faktur = $this->setujuiFaktur($this->fakturkan($lpb)->assertCreated()->json('data.id'));
        $bayar = fn (string $tanggal) => $this->actingAs($this->pengguna(User::ROLE_FINANCE))->postJson(route('pembayaran-faktur.store'), [
            'invoice_lpb_id' => $faktur->id, 'tanggal_pembayaran' => $tanggal, 'metode_pembayaran' => 'Transfer',
            'coa_kas_bank_id' => $this->kasBank(), 'jumlah_pembayaran' => 1000,
        ]);

        $bayar(today()->addDay()->toDateString())->assertStatus(422)
            ->assertJsonValidationErrors(['tanggal_pembayaran' => 'Tanggal bayar ' . self::PESAN]);
        $bayar(today()->toDateString())->assertSuccessful();
    }

    public function test_customer_receipt_and_advance_use_refuse_tomorrow_and_accept_today(): void
    {
        $pelanggan = $this->pelangganBaru();
        $pertama = $this->fakturJual($this->pengiriman(2, false, 50000, $pelanggan));
        $kedua = $this->fakturJual($this->pengiriman(2, false, 50000, $pelanggan));
        $admin = $this->superAdmin();
        $besok = today()->addDay()->toDateString();
        $hariIni = today()->toDateString();
        $terima = fn (string $tanggal) => $this->actingAs($admin)->post(route('faktur-penjualan.bayar', $pertama), [
            'tanggal' => $tanggal, 'coa_kas_bank_id' => $this->kasBank(), 'jumlah' => (float) $pertama->sisa_tagihan + 30000,
        ]);

        $terima($besok)->assertSessionHasErrors(['tanggal' => 'Tanggal bayar ' . self::PESAN]);
        $this->assertFalse(UangMukaPelanggan::where('pelanggan_id', $pelanggan->id)->exists());
        $terima($hariIni)->assertSessionHasNoErrors();

        $uangMuka = UangMukaPelanggan::where('pelanggan_id', $pelanggan->id)->firstOrFail();
        $pakai = fn (string $tanggal) => $this->actingAs($admin)->post(route('faktur-penjualan.uang-muka', $kedua), [
            'tanggal' => $tanggal, 'uang_muka_id' => $uangMuka->id, 'jumlah' => 10000,
        ]);

        $pakai($besok)->assertSessionHasErrors(['tanggal' => 'Tanggal pemakaian uang muka ' . self::PESAN]);
        $this->assertSame(30000.0, (float) $uangMuka->refresh()->sisa);
        $pakai($hariIni)->assertSessionHasNoErrors();
        $this->assertSame(20000.0, (float) $uangMuka->refresh()->sisa);
    }

    public function test_import_vat_payment_refuses_tomorrow_and_accepts_today(): void
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 100000);
        $faktur = $this->setujuiFaktur($this->fakturkan($lpb)->assertCreated()->json('data.id'));
        $catat = fn (string $tanggal) => $this->actingAs($this->pengguna(User::ROLE_FINANCE))->postJson(route('faktur-pembelian.ppn-impor', $faktur), [
            'tanggal' => $tanggal, 'nomor_pib' => $this->kode('PIB'), 'jumlah' => 110000, 'coa_kas_bank_id' => $this->kasBank(),
        ]);

        $catat(today()->addDay()->toDateString())->assertStatus(422)
            ->assertJsonValidationErrors(['tanggal' => 'Tanggal bayar PPN impor ' . self::PESAN]);
        $catat(today()->toDateString())->assertCreated();
    }

    public function test_the_payment_date_inputs_stop_at_today(): void
    {
        $faktur = $this->fakturJual($this->pengiriman(2, false, 50000));
        $maks = 'max="' . today()->toDateString() . '"';
        $this->actingAs($this->superAdmin());

        $this->assertGreaterThanOrEqual(1, substr_count($this->get(route('faktur-penjualan.show', $faktur))->assertOk()->getContent(), $maks));
        $this->assertSame(2, substr_count($this->get(route('faktur-pembelian.index'))->assertOk()->getContent(), $maks));
    }
}
