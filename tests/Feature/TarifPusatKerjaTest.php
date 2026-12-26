<?php

namespace Tests\Feature;

use App\Models\DataPesanan;
use App\Models\JamKerjaProduksi;
use App\Models\PusatKerja;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\DataGelombang2;
use Tests\TestCase;

class TarifPusatKerjaTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    public function test_only_accounting_sets_work_center_tariffs_and_production_keeps_the_rest(): void
    {
        $produksi = $this->pengguna(User::ROLE_PRODUCTION);
        $isi = fn (array $lain) => $lain + ['kode' => $this->kode('PK'), 'nama' => 'Potong Uji'];

        foreach (['tarif_tenaga_kerja_per_jam', 'tarif_overhead_per_jam'] as $kolom) {
            $kiriman = $isi([$kolom => 50000]);
            $this->actingAs($produksi)->post(route('routing-produksi.pusat-kerja'), $kiriman)->assertForbidden();
            $this->assertFalse(PusatKerja::where('kode', strtoupper($kiriman['kode']))->exists());
        }

        $kiriman = $isi(['tarif_tenaga_kerja_per_jam' => 0, 'tarif_overhead_per_jam' => '0.00']);
        $this->actingAs($produksi)->post(route('routing-produksi.pusat-kerja'), $kiriman)->assertSessionHasNoErrors();
        $pusat = PusatKerja::where('kode', strtoupper($kiriman['kode']))->firstOrFail();
        $this->assertTrue($pusat->tarifBelumDiisi());
        $halaman = $this->actingAs($produksi)->get(route('routing-produksi.index'))->assertOk();
        $this->assertTrue($halaman->viewData('pusatKerja')->firstWhere('id', $pusat->id)->tarif_belum_diisi);

        $tarif = ['tarif_tenaga_kerja_per_jam' => 50000, 'tarif_overhead_per_jam' => 20000];
        foreach ([User::ROLE_PRODUCTION, User::ROLE_WAREHOUSE, User::ROLE_PURCHASING, User::ROLE_FINANCE, User::ROLE_ACCOUNTING_MANAGER] as $peran) {
            $this->actingAs($this->pengguna($peran))->put(route('routing-produksi.pusat-kerja.tarif', $pusat), $tarif)->assertForbidden();
        }
        $this->assertTrue($pusat->fresh()->tarifBelumDiisi());

        $akuntan = $this->pengguna(User::ROLE_ACCOUNTING);
        $this->actingAs($akuntan)->get(route('routing-produksi.index'))->assertOk();
        $this->actingAs($akuntan)->put(route('routing-produksi.pusat-kerja.tarif', $pusat), $tarif)->assertSessionHasNoErrors();
        $this->assertEquals([50000, 20000], [(float) $pusat->fresh()->tarif_tenaga_kerja_per_jam, (float) $pusat->fresh()->tarif_overhead_per_jam]);
        $this->actingAs($akuntan)->putJson(route('routing-produksi.pusat-kerja.tarif', $pusat), ['tarif_tenaga_kerja_per_jam' => '1e30', 'tarif_overhead_per_jam' => -1])
            ->assertStatus(422)->assertJsonValidationErrors(['tarif_tenaga_kerja_per_jam', 'tarif_overhead_per_jam']);

        $this->actingAs($produksi)->post(route('routing-produksi.pusat-kerja.status', $pusat), ['status' => PusatKerja::NONAKTIF])->assertSessionHasNoErrors();
        $this->assertSame(PusatKerja::NONAKTIF, $pusat->fresh()->status);
        $halaman = $this->actingAs($produksi)->get(route('routing-produksi.index'))->assertOk();
        $this->assertEquals(50000, $halaman->viewData('pusatKerja')->firstWhere('id', $pusat->id)->tarif_tenaga_kerja_per_jam);
        $halaman = $this->actingAs($this->pengguna(User::ROLE_WAREHOUSE))->get(route('routing-produksi.index'))->assertOk();
        $this->assertNull($halaman->viewData('pusatKerja')->firstWhere('id', $pusat->id)->tarif_tenaga_kerja_per_jam);
        $this->assertFalse($halaman->viewData('pusatKerja')->firstWhere('id', $pusat->id)->tarif_belum_diisi);
    }

    public function test_hours_cannot_be_absorbed_into_a_work_order_while_the_tariff_is_empty(): void
    {
        $pesanan = DataPesanan::whereIn('status', [DataPesanan::DIRILIS])->firstOrFail();
        $pusat = PusatKerja::create(['kode' => $this->kode('PK'), 'nama' => 'Tanpa Tarif', 'status' => PusatKerja::AKTIF]);
        $sebelum = JamKerjaProduksi::count();

        $this->actingAs($this->superAdmin())->post(route('data-pesanan.jam-kerja', $pesanan), [
            'pusat_kerja_id' => $pusat->id, 'jam' => 2, 'tanggal' => today()->toDateString(),
        ])->assertSessionHasErrors('produksi');

        $this->assertStringContainsString('belum punya tarif', session('errors')->first('produksi'));
        $this->assertSame($sebelum, JamKerjaProduksi::count());
    }
}
