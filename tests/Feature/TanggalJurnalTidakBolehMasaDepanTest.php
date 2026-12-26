<?php

namespace Tests\Feature;

use App\Models\AccountingSetting;
use App\Models\BiayaTambahan;
use App\Models\Jurnal;
use App\Models\LayerPersediaan;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\DataGelombang2;
use Tests\TestCase;

class TanggalJurnalTidakBolehMasaDepanTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    private const PESAN = 'tidak boleh di masa depan. Isi hari ini atau tanggal sebelumnya.';

    public function test_manual_journal_refuses_tomorrow_on_create_and_update_and_accepts_today(): void
    {
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING));
        $hariIni = today()->toDateString();
        $besok = today()->addDay()->toDateString();
        $isi = fn (string $tanggal) => [
            'tanggal' => $tanggal,
            'details' => [
                ['coa_id' => $this->kasBank(), 'debit' => 1000, 'kredit' => 0],
                ['coa_id' => AccountingSetting::accountId('HUTANG_USAHA'), 'debit' => 0, 'kredit' => 1000],
            ],
        ];
        $pesan = ['tanggal' => 'Tanggal jurnal ' . self::PESAN];
        $sebelum = Jurnal::count();

        $this->postJson(route('jurnal.store'), $isi($besok))->assertStatus(422)->assertJsonValidationErrors($pesan);
        $this->assertSame($sebelum, Jurnal::count());

        $id = $this->postJson(route('jurnal.store'), $isi($hariIni))->assertCreated()->json('data.id');
        $jurnal = Jurnal::findOrFail($id);
        $ubah = ['no_jurnal' => $jurnal->no_jurnal];
        $this->putJson(route('jurnal.update', $id), $ubah + $isi($besok))->assertStatus(422)->assertJsonValidationErrors($pesan);
        $this->putJson(route('jurnal.update', $id), $ubah + $isi($hariIni))->assertOk();
    }

    public function test_landed_cost_refuses_tomorrow_and_accepts_today(): void
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 100000);
        $layer = LayerPersediaan::where('bahan_id', $lpb->details->first()->id_bahan)->latest('id')->firstOrFail();
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING));
        $catat = fn (string $tanggal) => $this->post(route('wms-control.landed-costs.store'), [
            'date' => $tanggal, 'description' => 'Ongkos uji', 'allocation_basis' => 'VALUE', 'total_amount' => 1000,
            'credit_coa_id' => AccountingSetting::accountId(AccountingSetting::BIAYA_MASIH_HARUS_DIBAYAR), 'layer_ids' => [$layer->id],
        ]);
        $sebelum = BiayaTambahan::count();

        $catat(today()->addDay()->toDateString())->assertSessionHasErrors(['date' => 'Tanggal biaya tambahan ' . self::PESAN]);
        $this->assertSame($sebelum, BiayaTambahan::count());

        session()->forget('errors');
        $catat(today()->toDateString())->assertSessionHasNoErrors();
        $this->assertSame($sebelum + 1, BiayaTambahan::count());
    }
}
