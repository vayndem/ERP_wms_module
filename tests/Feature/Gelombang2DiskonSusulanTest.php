<?php

namespace Tests\Feature;

use App\Models\AccountingSetting;
use App\Models\FakturPembelian;
use App\Models\Jurnal;
use App\Models\NotaDiskonPembelian;
use App\Models\User;
use App\Services\LaporanPajakDjpService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\DataGelombang2;
use Tests\TestCase;

class Gelombang2DiskonSusulanTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    public function test_a_credit_note_without_tax_invoice_lowers_the_payable_and_books_purchase_discount(): void
    {
        $faktur = $this->faktur();
        $jurnalAsal = $this->barisJurnal('INVOICE_SUPPLIER', $faktur->id);
        $nota = $this->buat($faktur, ['jenis' => 'TANPA_FP'])->assertCreated()->json('data.id');

        $this->assertSame(0, Jurnal::where('sumber_transaksi', 'NOTA_DISKON_PEMBELIAN')->where('reff_id', $nota)->count());
        $this->setujui($nota)->assertOk();
        $this->setujui($nota)->assertStatus(422);

        $jurnal = $this->barisJurnal('NOTA_DISKON_PEMBELIAN', $nota);
        $this->assertSame([100000.0, 0.0], $jurnal[$this->akunSetelan(AccountingSetting::HUTANG_USAHA)]);
        $this->assertSame([0.0, 100000.0], $jurnal[$this->akunSetelan(AccountingSetting::DISKON_PEMBELIAN)]);
        $this->assertSame(1010000.0, (float) $faktur->fresh()->sisa_tagihan);
        $this->assertSame($jurnalAsal, $this->barisJurnal('INVOICE_SUPPLIER', $faktur->id));
        $this->assertSame((float) $faktur->sub_total, (float) $faktur->fresh()->sub_total);
        $this->assertSame((float) $faktur->ppn, (float) $faktur->fresh()->ppn);
        $this->assertInvarianValid();
    }

    public function test_a_replacement_tax_invoice_also_corrects_input_vat_in_the_original_period(): void
    {
        $masa = today()->format('Y-m');
        $sebelum = app(LaporanPajakDjpService::class)->ppnMasukan($masa)['faktur_pengganti'];
        $faktur = $this->faktur();

        $this->buat($faktur, ['jenis' => 'FP_PENGGANTI'])->assertStatus(422)->assertJsonValidationErrors('no_faktur_pajak_pengganti');
        $nota = $this->buat($faktur, ['jenis' => 'FP_PENGGANTI', 'no_faktur_pajak_pengganti' => '01102600000000001', 'tanggal_faktur_pajak_pengganti' => today()->toDateString()])
            ->assertCreated()->json('data.id');
        $this->setujui($nota)->assertOk();

        $jurnal = $this->barisJurnal('NOTA_DISKON_PEMBELIAN', $nota);
        $this->assertSame([111000.0, 0.0], $jurnal[$this->akunSetelan(AccountingSetting::HUTANG_USAHA)]);
        $this->assertSame([0.0, 100000.0], $jurnal[$this->akunSetelan(AccountingSetting::DISKON_PEMBELIAN)]);
        $this->assertSame([0.0, 11000.0], $jurnal[$this->akunSetelan(AccountingSetting::PPN_MASUKAN)]);
        $this->assertSame(999000.0, (float) $faktur->fresh()->sisa_tagihan);
        $this->assertSame($sebelum - 11000, app(LaporanPajakDjpService::class)->ppnMasukan($masa)['faktur_pengganti']);
        $this->assertInvarianValid();
    }

    public function test_a_discount_with_supplier_withholding_books_prepaid_income_tax(): void
    {
        $faktur = $this->faktur();

        $this->buat($faktur, ['jenis' => 'POTONG_PPH'])->assertStatus(422)->assertJsonValidationErrors(['pph', 'nomor_bukti_potong']);
        $nota = $this->buat($faktur, ['jenis' => 'POTONG_PPH', 'pph' => 15000, 'nomor_bukti_potong' => 'BP-001'])->assertCreated()->json('data.id');
        $this->setujui($nota)->assertOk();

        $jurnal = $this->barisJurnal('NOTA_DISKON_PEMBELIAN', $nota);
        $this->assertSame([85000.0, 0.0], $jurnal[$this->akunSetelan(AccountingSetting::HUTANG_USAHA)]);
        $this->assertSame([15000.0, 0.0], $jurnal[$this->akunSetelan(AccountingSetting::PPH23_DIBAYAR_DIMUKA)]);
        $this->assertSame([0.0, 100000.0], $jurnal[$this->akunSetelan(AccountingSetting::DISKON_PEMBELIAN)]);
        $this->assertSame(1025000.0, (float) $faktur->fresh()->sisa_tagihan);
        $this->assertInvarianValid();
    }

    public function test_a_credit_note_on_a_paid_invoice_becomes_a_supplier_advance(): void
    {
        $faktur = $this->faktur();
        $this->actingAs($this->pengguna(User::ROLE_FINANCE))->postJson(route('pembayaran-faktur.store'), [
            'payment_number' => app(\App\Services\DocumentNumberService::class)->financial('PY'),
            'invoice_lpb_id' => $faktur->id,
            'tanggal_pembayaran' => today()->toDateString(),
            'metode_pembayaran' => 'Transfer',
            'coa_kas_bank_id' => $this->kasBank(),
            'jumlah_pembayaran' => 1110000,
        ])->assertCreated();

        $nota = $this->buat($faktur, ['jenis' => 'TANPA_FP'])->assertCreated()->json('data.id');
        $this->setujui($nota)->assertOk();

        $nota = NotaDiskonPembelian::findOrFail($nota);
        $this->assertSame([0.0, 100000.0], [(float) $nota->porsi_hutang, (float) $nota->porsi_uang_muka]);
        $this->assertSame([100000.0, 'UANG_MUKA_SUPPLIER'], [
            (float) DB::table('wms_pembayaran_faktur')->where('id', $nota->payment_id)->value('kelebihan_pembayaran'),
            DB::table('wms_pembayaran_faktur')->where('id', $nota->payment_id)->value('jenis_selisih'),
        ]);
        $this->assertInvarianValid();
    }

    public function test_the_total_discount_cannot_exceed_the_invoice_and_access_is_checked(): void
    {
        $faktur = $this->faktur();

        $this->buat($faktur, ['nilai' => 1000001])->assertStatus(422);
        $this->buat($faktur, ['nilai' => 900000])->assertCreated();
        $this->buat($faktur, ['nilai' => 100001])->assertStatus(422);
        $this->buat($faktur, ['nilai' => 1], User::ROLE_WAREHOUSE)->assertForbidden();

        $nota = NotaDiskonPembelian::where('faktur_pembelian_id', $faktur->id)->value('id');
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->postJson(route('nota-diskon-pembelian.setujui', $nota))->assertForbidden();
        $this->actingAs($this->superAdmin())->deleteJson(route('faktur-pembelian.destroy', $faktur->id))->assertStatus(422);
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->postJson(route('nota-diskon-pembelian.batal', $nota))->assertOk();
        $this->setujui($nota)->assertStatus(422);
    }

    public function test_an_unpaid_service_invoice_withholds_on_the_amount_left_after_the_credit_note(): void
    {
        $faktur = $this->faktur();
        $faktur->update(['jenis_pph' => 'PPH23', 'dasar_pph' => 1000000, 'tarif_pph' => 2]);
        $nota = $this->buat($faktur, ['jenis' => 'TANPA_FP'])->assertCreated()->json('data.id');
        $this->setujui($nota)->assertOk();

        $this->assertSame(900000.0, $faktur->fresh()->dasarPphBerlaku());
        $this->assertFalse(NotaDiskonPembelian::findOrFail($nota)->perlu_koreksi_pph);
    }

    private function akunSetelan(string $kunci): int
    {
        return AccountingSetting::accountId($kunci);
    }

    private function faktur(): FakturPembelian
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 100000);

        return $this->setujuiFaktur($this->fakturkan($lpb, ['is_ppn' => 1])->assertCreated()->json('data.id'));
    }

    private function buat(FakturPembelian $faktur, array $lain, int $peran = User::ROLE_ACCOUNTING)
    {
        return $this->actingAs($this->pengguna($peran))->postJson(route('faktur-pembelian.nota-diskon', $faktur->id), $lain + [
            'nomor' => $this->kode('NK'),
            'tanggal' => today()->toDateString(),
            'jenis' => 'TANPA_FP',
            'nilai' => 100000,
        ]);
    }

    private function setujui(int $nota)
    {
        return $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING_MANAGER))->postJson(route('nota-diskon-pembelian.setujui', $nota));
    }
}
