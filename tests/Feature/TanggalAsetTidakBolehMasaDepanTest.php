<?php

namespace Tests\Feature;

use App\Models\AccountingSetting;
use App\Models\Aset;
use App\Models\BaganAkun;
use App\Models\KategoriAset;
use App\Models\PelepasanAset;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\DataGelombang2;
use Tests\TestCase;

class TanggalAsetTidakBolehMasaDepanTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    private const PESAN = 'tidak boleh di masa depan. Isi hari ini atau tanggal sebelumnya.';

    public function test_cash_acquisition_refuses_tomorrow_on_create_and_update_while_credit_stays_free(): void
    {
        $this->actingAs($this->superAdmin());
        $besok = today()->addDay()->toDateString();
        $pesan = ['acquisition_date' => 'Tanggal perolehan tunai ' . self::PESAN];
        $sebelum = Aset::count();

        $this->post(route('aset.store'), $this->isian('CASH', $besok))->assertSessionHasErrors($pesan);
        $this->assertSame($sebelum, Aset::count());

        $this->post(route('aset.store'), $this->isian('CASH', today()->toDateString()))->assertSessionHasNoErrors();
        $aset = Aset::latest('id')->firstOrFail();
        $this->put(route('aset.update', $aset), $this->isian('CASH', $besok))->assertSessionHasErrors($pesan);
        $this->assertSame(today()->toDateString(), $aset->fresh()->acquisition_date->toDateString());

        session()->forget('errors');
        $this->post(route('aset.store'), $this->isian('CREDIT', $besok))->assertSessionDoesntHaveErrors('acquisition_date');
    }

    public function test_every_disposal_type_refuses_tomorrow_and_accepts_today(): void
    {
        $this->actingAs($this->superAdmin());
        $kas = BaganAkun::where('is_cash_bank', 1)->where('is_active', 1)->where('is_postable', 1)->value('id');

        foreach ([
            PelepasanAset::WRITE_OFF => [],
            PelepasanAset::SALE => ['proceeds' => 500000, 'cash_bank_coa_id' => $kas],
            PelepasanAset::TRADE_IN => ['proceeds' => 500000, 'supplier_id' => Supplier::firstOrFail()->id],
        ] as $jenis => $lain) {
            $this->post(route('aset.store'), $this->isian('CASH', today()->toDateString()))->assertSessionHasNoErrors();
            $aset = Aset::latest('id')->firstOrFail();
            $lepas = fn (string $tanggal) => $this->postJson(route('aset.dispose', $aset), $lain + [
                'disposal_date' => $tanggal, 'disposal_type' => $jenis, 'reason' => 'Uji tanggal',
            ]);

            $lepas(today()->addDay()->toDateString())->assertStatus(422)
                ->assertJsonValidationErrors(['disposal_date' => 'Tanggal pelepasan aset ' . self::PESAN]);
            $this->assertSame('ACTIVE', $aset->fresh()->status, $jenis);
            $lepas(today()->toDateString())->assertRedirect();
            $this->assertNotSame('ACTIVE', $aset->fresh()->status, $jenis);
        }
    }

    public function test_the_asset_journal_and_cost_forms_stop_at_today(): void
    {
        $this->actingAs($this->superAdmin());
        $hariIni = today()->toDateString();
        $maks = 'max="' . $hariIni . '"';
        $this->post(route('aset.store'), $this->isian('CASH', $hariIni))->assertSessionHasNoErrors();
        $aset = Aset::latest('id')->firstOrFail();

        $this->get(route('aset.edit', $aset))->assertOk()->assertSee("jenis === 'CASH' ? '{$hariIni}' : null", false);
        $this->get(route('aset.show', $aset))->assertOk()->assertSee($maks, false);
        $this->get(route('jurnal.create'))->assertOk()->assertSee($maks, false);
        $this->get(route('wms-control.index'))->assertOk()->assertSee($maks, false);
    }

    private function isian(string $jenis, string $tanggal): array
    {
        $akun = $jenis === 'CASH'
            ? BaganAkun::where('is_cash_bank', 1)->where('is_active', 1)->where('is_postable', 1)->value('id')
            : AccountingSetting::accountId('HUTANG_USAHA');

        return [
            'kategori_aset_id' => KategoriAset::where('is_active', true)->value('id'),
            'name' => 'Aset uji tanggal', 'condition' => 'BAIK',
            'acquisition_date' => $tanggal, 'acquisition_type' => $jenis, 'acquisition_credit_coa_id' => $akun,
            'acquisition_cost' => 1000000, 'residual_value' => 0,
        ];
    }
}
