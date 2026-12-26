<?php

namespace Tests\Feature;

use App\Models\FakturPembelian;
use App\Models\KursPenutup;
use App\Models\PesananPembelian;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\DataGelombang2;
use Tests\TestCase;

class KursMinimumTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    public static function mataUangDibatasi(): array
    {
        return collect(['USD', 'EUR', 'GBP', 'CHF', 'SGD', 'AUD'])->mapWithKeys(fn ($m) => [$m => [$m]])->all();
    }

    #[DataProvider('mataUangDibatasi')]
    public function test_closing_rate_below_one_thousand_is_refused_and_one_thousand_is_accepted(string $mataUang): void
    {
        $periode = '2031-01';
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING));
        $simpan = fn (string $kode, float $kurs) => $this->from(route('revaluasi-kurs.index'))
            ->post(route('revaluasi-kurs.kurs'), ['mata_uang' => $kode, 'periode' => $periode, 'kurs' => $kurs]);

        foreach ([$mataUang, strtolower($mataUang)] as $kode) {
            $simpan($kode, 999)->assertSessionHasErrors(['kurs' => 'Kurs ' . $mataUang . ' minimal Rp 1.000 per 1 ' . $mataUang . '. Periksa lagi angka yang diisi.']);
        }
        $this->assertFalse(KursPenutup::where('periode', $periode)->exists());

        $simpan($mataUang, 1000)->assertSessionHasNoErrors();
        $this->assertSame(1000.0, (float) KursPenutup::where('periode', $periode)->where('mata_uang', $mataUang)->value('kurs'));
    }

    #[DataProvider('mataUangDibatasi')]
    public function test_purchase_invoice_rate_is_guarded_on_create_and_on_update(string $mataUang): void
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 10000);
        $valas = ['mata_uang_asing' => $mataUang, 'nilai_asing' => 100];

        $this->fakturkan($lpb, $valas + ['kurs' => 999])->assertStatus(422)->assertJsonValidationErrors('kurs');
        $id = $this->fakturkan($lpb, $valas + ['kurs' => 1000])->assertCreated()->json('data.id');
        $faktur = FakturPembelian::findOrFail($id);
        $ubah = fn (float $kurs) => $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->putJson(route('faktur-pembelian.update', $id), $valas + [
            'no_invoice' => $faktur->no_invoice,
            'kode_supplier' => PesananPembelian::where('no_po', $lpb->no_po)->value('supplier_id'),
            'lpb_ids' => [$lpb->id],
            'tanggal' => today()->toDateString(),
            'is_ppn' => 0,
            'kurs' => $kurs,
        ]);

        $ubah(999.9999)->assertStatus(422)->assertJsonValidationErrors('kurs');
        $this->assertSame(1000.0, (float) $faktur->refresh()->kurs);
        $ubah(1000)->assertOk();
    }

    public function test_other_currencies_have_no_lower_limit(): void
    {
        foreach (['JPY', 'CNY'] as $mataUang) {
            $lpb = $this->terima($this->gudangBaru(), 10, 10000);
            $this->fakturkan($lpb, ['mata_uang_asing' => $mataUang, 'kurs' => 110.5, 'nilai_asing' => 100])->assertCreated();

            $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))
                ->post(route('revaluasi-kurs.kurs'), ['mata_uang' => $mataUang, 'periode' => '2031-02', 'kurs' => 110.5])
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(2, KursPenutup::where('periode', '2031-02')->count());
    }
}
