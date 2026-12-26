<?php

namespace Tests\Feature;

use App\Exceptions\DokumenTerkunci;
use App\Models\Aset;
use App\Models\BiayaTambahan;
use App\Models\Gudang;
use App\Models\Jurnal;
use App\Models\LayerPersediaan;
use App\Models\PelepasanAset;
use App\Models\PemeriksaanKualitas;
use App\Models\PesananPengambilan;
use App\Models\ReservasiPersediaan;
use App\Models\StokGudang;
use App\Services\LandedCostService;
use App\Services\WarehouseExecutionService;
use App\Models\LokasiGudang;
use App\Models\PemeriksaanConsider;
use App\Models\StockOpname;
use App\Models\TransferGudang;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\DataGelombang1;
use Tests\TestCase;

class Gelombang1KeamananTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang1;

    public static function statusOpnameLewat(): array
    {
        return ['posted' => [StockOpname::POSTED], 'submitted' => [StockOpname::SUBMITTED]];
    }

    #[DataProvider('statusOpnameLewat')]
    public function test_posting_opname_yang_bukan_approved_dijawab_422(string $status): void
    {
        $admin = $this->superAdmin();
        $opname = StockOpname::create([
            'number' => $this->kode('SO'), 'warehouse_id' => Gudang::firstOrFail()->id,
            'cutoff_at' => now(), 'status' => $status, 'created_by' => $admin->id,
        ]);
        $sebelum = $opname->fresh()->getAttributes();

        $this->actingAs($admin)->postJson(route('stock-opname.post', $opname->id))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Hanya stock opname approved yang dapat diposting.');

        $this->assertSame($sebelum, $opname->fresh()->getAttributes());
    }

    public function test_konfirmasi_ulang_pemeriksaan_dijawab_422(): void
    {
        $admin = $this->superAdmin();
        $pemeriksaan = PemeriksaanConsider::create([
            'nomor_pemeriksaan' => $this->kode('PC'), 'tanggal' => today()->toDateString(),
            'gudang_consider_id' => $this->gudangBaru()->id, 'gudang_baik_id' => $this->gudangBaru()->id,
            'gudang_rusak_id' => $this->gudangBaru()->id,
            'status' => PemeriksaanConsider::DIKONFIRMASI, 'dibuat_oleh' => $admin->id,
        ]);
        $sebelum = $pemeriksaan->fresh()->getAttributes();

        $this->actingAs($admin)->postJson(route('pemeriksaan-considers.confirm', $pemeriksaan->id))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Pemeriksaan sudah dikonfirmasi.');

        $this->assertSame($sebelum, $pemeriksaan->fresh()->getAttributes());
    }

    public static function aksiTransferLewat(): array
    {
        return [
            'kirim ulang saat dikirim' => ['confirm', TransferGudang::DIKIRIM, 'Hanya transfer diajukan yang dapat dikonfirmasi.'],
            'kirim ulang saat diterima' => ['confirm', TransferGudang::DITERIMA, 'Hanya transfer diajukan yang dapat dikonfirmasi.'],
            'terima ulang' => ['receive', TransferGudang::DITERIMA, 'Hanya transfer dalam perjalanan yang dapat diterima.'],
        ];
    }

    #[DataProvider('aksiTransferLewat')]
    public function test_aksi_ulang_transfer_dijawab_422(string $aksi, string $status, string $pesan): void
    {
        $admin = $this->superAdmin();
        $bahan = $this->bahanBaru();
        $transfer = TransferGudang::create([
            'nomor_transfer' => $this->kode('TG'), 'tanggal' => today()->toDateString(),
            'gudang_asal_id' => $this->gudangBaru()->id, 'gudang_tujuan_id' => $this->gudangBaru()->id,
            'status' => $status, 'dibuat_oleh' => $admin->id,
        ]);
        $transfer->details()->create(['bahan_id' => $bahan->id, 'jumlah' => 1]);
        $sebelum = $transfer->fresh()->getAttributes();

        $this->actingAs($admin)->postJson(route("transfer-gudangs.{$aksi}", $transfer->id))
            ->assertStatus(422)
            ->assertJsonPath('message', $pesan);

        $this->assertSame($sebelum, $transfer->fresh()->getAttributes());
    }

    public function test_petugas_gudang_hanya_membuat_lokasi_di_gudang_yang_ditugaskan(): void
    {
        $sendiri = $this->gudangBaru();
        $lain = $this->gudangBaru();
        $petugas = $this->petugasDi($sendiri);
        $isi = fn(Gudang $gudang) => ['gudang_id' => $gudang->id, 'code' => $this->kode('LOK'), 'name' => 'Lokasi uji', 'type' => 'STORAGE'];

        $this->actingAs($petugas)->postJson(route('wms-control.locations.store'), $isi($lain))->assertForbidden();
        $this->assertSame(0, LokasiGudang::where('gudang_id', $lain->id)->count());

        $this->actingAs($petugas)->post(route('wms-control.locations.store'), $isi($sendiri))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, LokasiGudang::where('gudang_id', $sendiri->id)->count());

        $this->actingAs($this->pengguna(User::ROLE_SUPER_ADMIN))->post(route('wms-control.locations.store'), $isi($lain))->assertRedirect();
        $this->assertSame(1, LokasiGudang::where('gudang_id', $lain->id)->count());
    }

    private function reservasi(User $admin): ReservasiPersediaan
    {
        $saldo = StokGudang::whereRaw('stok_tersedia - stok_direservasi >= 1')->firstOrFail();
        $this->actingAs($admin);

        return app(WarehouseExecutionService::class)->reserve($saldo->gudang_id, $saldo->bahan_id, 1);
    }

    private function saldoReservasi(ReservasiPersediaan $reservasi): float
    {
        return (float) StokGudang::where('gudang_id', $reservasi->gudang_id)->where('bahan_id', $reservasi->bahan_id)->value('stok_direservasi');
    }

    public function test_melepas_reservasi_dua_kali_dijawab_422(): void
    {
        $admin = $this->superAdmin();
        $reservasi = $this->reservasi($admin);
        $url = route('wms-control.reservations.release', $reservasi->id);
        $this->post($url)->assertRedirect()->assertSessionHasNoErrors();
        $saldo = $this->saldoReservasi($reservasi);

        $this->postJson($url)->assertStatus(422)->assertJsonPath('message', 'Reservasi sudah tidak aktif.');

        $this->assertSame($saldo, $this->saldoReservasi($reservasi));
    }

    public function test_picking_dari_reservasi_yang_tidak_aktif_dijawab_422(): void
    {
        $admin = $this->superAdmin();
        $reservasi = $this->reservasi($admin);
        $reservasi->update(['status' => 'RELEASED']);
        $jumlah = PesananPengambilan::count();

        $this->postJson(route('wms-control.reservations.pick', $reservasi->id))
            ->assertStatus(422)->assertJsonPath('message', 'Reservasi tidak aktif.');

        $this->assertSame($jumlah, PesananPengambilan::count());
    }

    public function test_menyelesaikan_picking_dua_kali_dijawab_422(): void
    {
        $admin = $this->superAdmin();
        $reservasi = $this->reservasi($admin);
        $pick = app(WarehouseExecutionService::class)->createPick($reservasi);
        $url = route('wms-control.picking-orders.complete', $pick->id);
        $this->post($url)->assertRedirect()->assertSessionHasNoErrors();
        $diambil = (float) $reservasi->fresh()->picked_quantity;

        $this->postJson($url)->assertStatus(422)->assertJsonPath('message', 'Picking order tidak dapat diselesaikan.');

        $this->assertSame($diambil, (float) $reservasi->fresh()->picked_quantity);
    }

    public static function qcTidakBoleh(): array
    {
        return [
            'sesudah putaway' => ['PUTAWAY', 'AVAILABLE', 'QC hanya dapat dijalankan sebelum putaway, atau sebagai pemeriksaan lanjutan atas penerimaan yang masih punya QC hold.'],
            'baris masih qc hold' => ['QC_COMPLETED_WITH_HOLD', 'QC_HOLD', 'Baris ini sedang berstatus QC hold; selesaikan lewat Pemeriksaan Consider, bukan QC ulang.'],
        ];
    }

    #[DataProvider('qcTidakBoleh')]
    public function test_qc_pada_status_yang_salah_dijawab_422(string $statusTerima, string $statusStok, string $pesan): void
    {
        $lpb = $this->lpbBaru();
        $lpb->forceFill(['receiving_status' => $statusTerima])->save();
        $baris = $lpb->details()->firstOrFail();
        LayerPersediaan::create(['bahan_id' => $baris->id_bahan, 'gudang_id' => $lpb->gudang_id, 'source_type' => 'LPB_DETAIL', 'source_id' => $baris->id, 'stock_status' => $statusStok, 'transaction_date' => today(), 'initial_quantity' => 10, 'remaining_quantity' => 10, 'unit_cost' => 5000]);
        $jumlah = PemeriksaanKualitas::count();

        $this->actingAs($this->superAdmin())
            ->postJson(route('wms-control.penerimaan-barang.inspect', $lpb->id), ['decisions' => [$baris->id => ['accepted' => 10]]])
            ->assertStatus(422)->assertJsonPath('message', $pesan);

        $this->assertSame($jumlah, PemeriksaanKualitas::count());
        $this->assertSame($statusTerima, $lpb->fresh()->receiving_status);
    }

    private function biayaTambahanPosted(User $admin): BiayaTambahan
    {
        $cost = BiayaTambahan::create(['number' => $this->kode('LDC'), 'date' => today(), 'description' => 'Uji', 'allocation_basis' => 'VALUE', 'total_amount' => 1000, 'credit_coa_id' => $this->akun()[0], 'created_by' => $admin->id]);
        $cost->forceFill(['status' => 'POSTED'])->save();

        return $cost;
    }

    public function test_posting_ulang_landed_cost_dijawab_422(): void
    {
        $admin = $this->superAdmin();
        $cost = $this->biayaTambahanPosted($admin);
        $jurnal = Jurnal::count();

        $this->actingAs($admin)->postJson(route('wms-control.landed-costs.post', $cost->id))
            ->assertStatus(422)->assertJsonPath('message', 'Landed cost sudah diposting.');

        $this->assertSame($jurnal, Jurnal::count());
    }

    public function test_alokasi_ulang_landed_cost_posted_ditolak_422(): void
    {
        $cost = $this->biayaTambahanPosted($this->superAdmin());

        try {
            app(LandedCostService::class)->allocate($cost, [LayerPersediaan::firstOrFail()->id]);
            $this->fail('Alokasi dokumen posted harus ditolak.');
        } catch (DokumenTerkunci $e) {
            $this->assertSame(422, $e->getStatusCode());
        }

        $this->assertSame(0, $cost->allocations()->count());
    }

    public function test_melepas_aset_yang_sudah_tidak_aktif_dijawab_422(): void
    {
        $aset = Aset::firstOrFail();
        $aset->forceFill(['status' => 'DISPOSED'])->save();
        $sebelum = $aset->fresh()->getAttributes();
        $jumlah = PelepasanAset::count();

        $this->actingAs($this->superAdmin())
            ->postJson(route('aset.dispose', $aset->id), ['disposal_date' => today()->toDateString(), 'disposal_type' => 'WRITE_OFF', 'reason' => 'Uji'])
            ->assertStatus(422)->assertJsonPath('message', 'Aset sudah tidak aktif.');

        $this->assertSame($sebelum, $aset->fresh()->getAttributes());
        $this->assertSame($jumlah, PelepasanAset::count());
    }

    public function test_tes_hanya_boleh_berjalan_di_database_uji(): void
    {
        foreach (['wms_perf_uji2', 'wms_testing', 'wms_uji', ':memory:'] as $boleh) {
            $this->assertTrue(self::namaDatabaseUji($boleh), $boleh);
        }
        foreach (['wms_perf_uji', 'wms', 'wms_produksi'] as $ditolak) {
            $this->assertFalse(self::namaDatabaseUji($ditolak), $ditolak);
        }
    }
}
