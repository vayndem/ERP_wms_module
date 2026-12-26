<?php

namespace Tests\Feature;

use App\Models\Aset;
use App\Models\BarangTitipan;
use App\Models\CrossDock;
use App\Models\GelombangPengambilan;
use App\Models\Kit;
use App\Models\LayerPersediaan;
use App\Models\PemeriksaanConsider;
use App\Models\PengirimanSubkontrak;
use App\Models\PerakitanKit;
use App\Models\PesananPengambilan;
use App\Models\PesananPenjualan;
use App\Models\SuratJalan;
use App\Services\StokGudangService;
use App\Models\Gudang;
use App\Models\LampiranDokumen;
use App\Models\MaterialRequest;
use App\Models\PembagianGudang;
use App\Models\PengeluaranBarang;
use App\Models\ReservasiPersediaan;
use App\Models\TransferGudang;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Tests\Concerns\DataGelombang1;
use Tests\TestCase;

class Gelombang1AksesTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang1;

    public function test_kirim_memeriksa_gudang_asal_dan_terima_memeriksa_gudang_tujuan(): void
    {
        $asal = $this->gudangBaru();
        $tujuan = $this->gudangBaru();
        $petugasAsal = $this->petugasDi($asal);
        $petugasTujuan = $this->petugasDi($tujuan);
        $bahan = $this->bahanBaru();
        $transfer = TransferGudang::create([
            'nomor_transfer' => $this->kode('TG'), 'tanggal' => today()->toDateString(),
            'gudang_asal_id' => $asal->id, 'gudang_tujuan_id' => $tujuan->id,
            'status' => TransferGudang::DIAJUKAN, 'dibuat_oleh' => $petugasAsal->id,
        ]);
        $transfer->details()->create(['bahan_id' => $bahan->id, 'jumlah' => 1]);

        $this->actingAs($petugasTujuan)->post(route('transfer-gudangs.confirm', $transfer->id))->assertForbidden();
        $this->assertNotSame(403, $this->actingAs($petugasAsal)->post(route('transfer-gudangs.confirm', $transfer->id))->status());

        $transfer->forceFill(['status' => TransferGudang::DIKIRIM])->save();

        $this->actingAs($petugasAsal)->post(route('transfer-gudangs.receive', $transfer->id))->assertForbidden();
        $this->assertNotSame(403, $this->actingAs($petugasTujuan)->post(route('transfer-gudangs.receive', $transfer->id))->status());
    }

    public function test_penerimaan_barang_ditolak_untuk_petugas_gudang_lain(): void
    {
        $gudang = $this->gudangBaru();
        $po = $this->poBaru(['gudang_id' => $gudang->id]);
        $bahan = $po->details()->first()->bahan_id;
        $isi = [
            'tanggal' => today()->toDateString(), 'no_po' => $po->no_po, 'no_sj' => 'SJ-UJI',
            'details' => [['id_bahan' => $bahan, 'id_kategori' => \App\Models\KategoriBahan::firstOrFail()->id, 'jumlah_barang_diterima' => 1, 'lot_number' => 'L1', 'expires_at' => '2030-01-01']],
        ];

        $this->actingAs($this->petugasDi($this->gudangBaru()))->postJson(route('penerimaan-barang.store'), $isi)->assertForbidden();
        $this->assertDatabaseMissing('wms_penerimaan_barang', ['no_po' => $po->no_po]);

        $this->assertNotSame(403, $this->actingAs($this->petugasDi($gudang))->postJson(route('penerimaan-barang.store'), $isi)->status());
    }

    public function test_retur_qc_dan_reservasi_ditolak_untuk_petugas_gudang_lain(): void
    {
        $gudang = $this->gudangBaru();
        $lpb = $this->lpbBaru('POSTED', $gudang);
        $detail = $lpb->details()->firstOrFail();
        $luar = $this->petugasDi($this->gudangBaru());
        $dalam = $this->petugasDi($gudang);
        $permintaan = [
            [route('retur-pembelian.store'), ['lpb_id' => $lpb->id, 'tanggal' => today()->toDateString(), 'alasan' => 'uji', 'details' => [['lpb_detail_id' => $detail->id, 'jumlah_retur' => 1]]]],
            [route('wms-control.penerimaan-barang.inspect', $lpb->id), ['decisions' => [$detail->id => ['accepted' => 10]]]],
            [route('wms-control.reservations.store'), ['gudang_id' => $gudang->id, 'bahan_id' => $detail->id_bahan, 'quantity' => 1]],
        ];

        foreach ($permintaan as [$url, $isi]) {
            $this->actingAs($luar)->postJson($url, $isi)->assertForbidden();
        }
        $this->assertSame(0, ReservasiPersediaan::where('gudang_id', $gudang->id)->count());

        foreach ($permintaan as [$url, $isi]) {
            $this->assertNotSame(403, $this->actingAs($dalam)->postJson($url, $isi)->status(), $url);
        }
    }

    public function test_petugas_gudang_tidak_bisa_memberi_dirinya_akses_gudang(): void
    {
        $petugas = $this->petugasDi($this->gudangBaru());
        $lain = $this->gudangBaru();
        $punya = PembagianGudang::where('user_id', $petugas->id)->firstOrFail();

        $this->actingAs($petugas);
        $this->post(route('pembagian-gudangs.store'), ['user_id' => $petugas->id, 'gudang_id' => $lain->id, 'boleh_npk' => 1])->assertForbidden();
        $this->put(route('pembagian-gudangs.update', $punya->id), ['user_id' => $petugas->id, 'gudang_id' => $lain->id])->assertForbidden();
        $this->delete(route('pembagian-gudangs.destroy', $punya->id))->assertForbidden();
        $this->assertSame([$punya->gudang_id], PembagianGudang::where('user_id', $petugas->id)->pluck('gudang_id')->all());

        $this->actingAs($this->superAdmin())->post(route('pembagian-gudangs.store'), ['user_id' => $petugas->id, 'gudang_id' => $lain->id, 'boleh_npk' => 1])->assertSessionHasNoErrors();
        $this->assertSame(2, PembagianGudang::where('user_id', $petugas->id)->count());
    }

    public function test_persetujuan_permintaan_barang_hanya_untuk_barisnya_sendiri_dan_tidak_melebihi_diminta(): void
    {
        $bahan = $this->bahanBaru();
        $buat = function () use ($bahan) {
            $permintaan = MaterialRequest::create(['no_request' => $this->kode('REQ'), 'status' => MaterialRequest::PENDING]);
            $baris = $permintaan->details()->create(['bahan_id' => $bahan->id, 'nama_barang' => $bahan->nama, 'jumlah_minta' => 10, 'jumlah_acc' => 0]);

            return [$permintaan, $baris];
        };
        [$permintaan, $baris] = $buat();
        [$lain, $barisLain] = $buat();
        $this->actingAs($this->superAdmin());
        $url = route('request.processApprove', $permintaan->id);

        foreach ([
            [$barisLain->id => ['jumlah_acc' => 999]],
            [$baris->id => ['jumlah_acc' => 5], $barisLain->id => ['jumlah_acc' => 999]],
            [$baris->id => ['jumlah_acc' => 11]],
        ] as $items) {
            $this->postJson($url, ['items' => $items])->assertStatus(422);
        }
        $this->assertSame(MaterialRequest::PENDING, $permintaan->fresh()->status);
        $this->assertEquals(0, $barisLain->fresh()->jumlah_acc);

        $this->postJson($url, ['items' => [$baris->id => ['jumlah_acc' => 10]]])->assertSuccessful();
        $this->assertEquals(10, $baris->fresh()->jumlah_acc);
    }

    public function test_purchasing_dan_accounting_tidak_bisa_menulis_surat_keluar_barang(): void
    {
        $isi = [
            'tanggal' => today()->toDateString(), 'supplier_id' => $this->supplierBaru()->id,
            'keperluan' => array_key_first(PengeluaranBarang::KEPERLUAN), 'items' => [['deskripsi' => 'Uji']],
        ];
        $sebelum = PengeluaranBarang::count();

        foreach ([User::ROLE_PURCHASING, User::ROLE_ACCOUNTING] as $peran) {
            $this->actingAs($this->pengguna($peran))->postJson(route('pengeluaran-barang.store'), $isi)->assertForbidden();
        }
        $this->assertSame($sebelum, PengeluaranBarang::count());

        $this->actingAs($this->petugasGudang())->post(route('pengeluaran-barang.store'), $isi)->assertSessionHasNoErrors();
        $this->assertSame($sebelum + 1, PengeluaranBarang::count());
    }

    public function test_lampiran_aset_hanya_untuk_yang_boleh_melihat_nilai_aset(): void
    {
        $aset = Aset::firstOrFail();
        $lampiran = LampiranDokumen::create([
            'lampiran_type' => $aset->getMorphClass(), 'lampiran_id' => $aset->id, 'kategori' => array_key_first(LampiranDokumen::KATEGORI),
            'nama_asli' => 'uji.pdf', 'path' => 'lampiran/uji.pdf', 'disk' => 'local', 'mime' => 'application/pdf', 'ukuran' => 1, 'checksum' => str_repeat('0', 64),
        ]);
        $ditolak = [];
        foreach ([User::ROLE_PURCHASING, User::ROLE_WAREHOUSE, User::ROLE_PRODUCTION, User::ROLE_FINANCE, User::ROLE_ACCOUNTING] as $peran) {
            $pengguna = $this->pengguna($peran);
            if (!$pengguna->can('viewFinancials', $aset)) {
                $ditolak[] = $peran;
                $this->actingAs($pengguna)->get(route('lampiran.download', $lampiran->id))->assertForbidden();
            }
        }
        $this->assertContains(User::ROLE_WAREHOUSE, $ditolak);
    }

    public function test_reset_password_oleh_super_admin_memutus_sesi_lama_dan_cookie_ingat_saya(): void
    {
        $pengguna = $this->pengguna(User::ROLE_FINANCE);
        [$sesiLama, $cookie] = $this->masuk($pengguna);

        $this->actingAs($this->superAdmin())->put(route('user.update', $pengguna->id), [
            'name' => $pengguna->name, 'email' => $pengguna->email, 'type' => $pengguna->type,
            'password' => 'BaruSekali123', 'password_confirmation' => 'BaruSekali123',
        ])->assertSessionHasNoErrors();

        $this->pakaiSesi($sesiLama);
        $this->get(route('profil.show'))->assertRedirect(route('login'));

        $this->pakaiSesi([]);
        $this->withCookie(Auth::guard('web')->getRecallerName(), $cookie)->get(route('profil.show'))->assertRedirect(route('login'));
    }

    public function test_ganti_password_sendiri_memutus_sesi_lain_dan_mempertahankan_sesi_ini(): void
    {
        $pengguna = $this->pengguna(User::ROLE_FINANCE);
        [$sesiPerangkatLain, $cookie] = $this->masuk($pengguna);
        $this->pakaiSesi([]);
        $this->masuk($pengguna);

        $this->put(route('profil.password'), ['password_lama' => 'password', 'password' => 'BaruSekali123', 'password_confirmation' => 'BaruSekali123'])->assertSessionHasNoErrors();
        app('auth')->forgetGuards();
        $this->get(route('profil.show'))->assertOk();

        $this->pakaiSesi($sesiPerangkatLain);
        $this->get(route('profil.show'))->assertRedirect(route('login'));

        $this->pakaiSesi([]);
        $this->withCookie(Auth::guard('web')->getRecallerName(), $cookie)->get(route('profil.show'))->assertRedirect(route('login'));
    }

    public function test_konfirmasi_consider_butuh_tugas_di_ketiga_gudang(): void
    {
        $gudang = [];
        foreach ([Gudang::CONSIDER, Gudang::NORMAL, Gudang::RUSAK] as $jenis) {
            $gudang[$jenis] = $this->gudangBaru();
            $gudang[$jenis]->forceFill(['jenis' => $jenis, 'aktif' => true])->save();
        }
        [$consider, $baik, $rusak] = array_values($gudang);
        $bahan = $this->bahanBaru();
        LayerPersediaan::create(['bahan_id' => $bahan->id, 'gudang_id' => $consider->id, 'source_type' => 'UJI', 'source_id' => 1, 'transaction_date' => today(), 'initial_quantity' => 5, 'remaining_quantity' => 5, 'unit_cost' => 1000]);
        app(StokGudangService::class)->masuk($consider->id, $bahan->id, 5, 1000, 'UJI', 'UJI', 1, 'UJI');
        $petugas = $this->petugasDi($consider);
        $periksa = PemeriksaanConsider::create([
            'nomor_pemeriksaan' => $this->kode('PC'), 'tanggal' => today()->toDateString(),
            'gudang_consider_id' => $consider->id, 'gudang_baik_id' => $baik->id, 'gudang_rusak_id' => $rusak->id,
            'status' => PemeriksaanConsider::DRAFT, 'dibuat_oleh' => $petugas->id,
        ]);
        $periksa->details()->create(['bahan_id' => $bahan->id, 'jumlah_diperiksa' => 2, 'jumlah_baik' => 1, 'jumlah_rusak' => 1]);
        $url = route('pemeriksaan-considers.confirm', $periksa->id);

        $this->actingAs($petugas)->post($url)->assertForbidden();
        $this->assertSame(PemeriksaanConsider::DRAFT, $periksa->fresh()->status);

        foreach ([$baik, $rusak] as $lain) {
            PembagianGudang::create(['user_id' => $petugas->id, 'gudang_id' => $lain->id]);
        }
        $this->actingAs($petugas->fresh())->post($url)->assertRedirect();
        $this->assertSame(PemeriksaanConsider::DIKONFIRMASI, $periksa->fresh()->status);
    }

    public function test_posting_surat_jalan_hanya_petugas_gudangnya(): void
    {
        [$gudang, $luar, $dalam] = $this->duaPetugas();
        $pesanan = PesananPenjualan::firstOrFail();
        $surat = SuratJalan::create([
            'nomor' => $this->kode('SJ'), 'tanggal' => today()->toDateString(), 'pesanan_penjualan_id' => $pesanan->id,
            'pelanggan_id' => $pesanan->pelanggan_id, 'gudang_id' => $gudang->id, 'status' => SuratJalan::DRAFT, 'dibuat_oleh' => $dalam->id,
        ]);

        $this->actingAs($luar)->post(route('surat-jalan.post', $surat->id))->assertForbidden();
        $this->assertSame(SuratJalan::DRAFT, $surat->fresh()->status);
        $this->assertNotSame(403, $this->actingAs($dalam)->post(route('surat-jalan.post', $surat->id))->status());
    }

    public function test_perakitan_kit_hanya_petugas_gudangnya(): void
    {
        [$gudang, $luar, $dalam] = $this->duaPetugas();
        $kit = Kit::create(['kode' => $this->kode('KIT'), 'nama' => 'Kit uji', 'bahan_hasil_id' => $this->bahanBaru()->id, 'jumlah_hasil' => 1, 'aktif' => true]);
        $kit->komponen()->create(['bahan_id' => $this->bahanBaru()->id, 'jumlah' => 1]);
        $isi = ['gudang_id' => $gudang->id, 'jenis' => PerakitanKit::RAKIT, 'tanggal' => today()->toDateString(), 'jumlah_kit' => 1];

        $this->actingAs($luar)->post(route('kit.rakit', $kit->id), $isi)->assertForbidden();
        $this->assertNotSame(403, $this->actingAs($dalam)->post(route('kit.rakit', $kit->id), $isi)->status());
    }

    public function test_gelombang_pengambilan_hanya_petugas_gudangnya(): void
    {
        [$gudang, $luar, $dalam] = $this->duaPetugas();
        $pick = PesananPengambilan::create(['number' => $this->kode('PCK'), 'gudang_id' => $gudang->id, 'status' => 'RELEASED', 'created_by' => $dalam->id]);
        $isi = ['gudang_id' => $gudang->id, 'strategi' => array_key_first(GelombangPengambilan::STRATEGI), 'pick_ids' => [$pick->id]];
        $this->actingAs($luar)->post(route('gelombang-pengambilan.store'), $isi)->assertForbidden();
        $this->assertNull($pick->fresh()->gelombang_id);
        $this->actingAs($dalam)->post(route('gelombang-pengambilan.store'), $isi)->assertSessionHasNoErrors();
        $gelombang = GelombangPengambilan::findOrFail($pick->fresh()->gelombang_id);

        $aksi = [['post', route('gelombang-pengambilan.release', $gelombang->id)], ['post', route('gelombang-pengambilan.complete', $gelombang->id)], ['delete', route('gelombang-pengambilan.destroy', $gelombang->id)]];
        foreach ($aksi as [$cara, $url]) {
            $this->actingAs($luar)->{$cara}($url)->assertForbidden();
        }
        foreach ($aksi as [$cara, $url]) {
            $this->assertNotSame(403, $this->actingAs($dalam)->{$cara}($url)->status(), $url);
        }
    }

    public function test_cross_dock_hanya_petugas_penerimaan_gudangnya(): void
    {
        [$gudang, $luar, $dalam] = $this->duaPetugas();
        $gudang->forceFill(['boleh_penerimaan' => true])->save();
        $lpb = $this->lpbBaru('POSTED', $gudang);
        $detail = $lpb->details()->firstOrFail();
        $pesanan = PesananPenjualan::firstOrFail();
        $pesanan->forceFill(['status' => 'OPEN', 'gudang_id' => $gudang->id])->save();
        $baris = $pesanan->details()->firstOrFail();
        $baris->forceFill(['bahan_id' => $detail->id_bahan, 'jumlah' => 100, 'jumlah_terkirim' => 0])->save();
        app(StokGudangService::class)->masuk($gudang->id, $detail->id_bahan, 10, 5000, 'UJI', 'UJI', 1, 'UJI');
        LayerPersediaan::create(['bahan_id' => $detail->id_bahan, 'gudang_id' => $gudang->id, 'source_type' => 'UJI', 'source_id' => 1, 'transaction_date' => today(), 'initial_quantity' => 10, 'remaining_quantity' => 10, 'unit_cost' => 5000]);
        $isi = ['penerimaan_barang_detail_id' => $detail->id, 'pesanan_penjualan_detail_id' => $baris->id, 'jumlah' => 1];

        $this->actingAs($luar)->post(route('cross-dock.store'), $isi)->assertSessionHasErrors('cross_dock');
        $this->assertSame(0, CrossDock::where('gudang_id', $gudang->id)->count());
        $this->actingAs($dalam)->post(route('cross-dock.store'), $isi)->assertSessionHasNoErrors();
        $tanda = CrossDock::where('gudang_id', $gudang->id)->firstOrFail();

        $this->actingAs($luar)->post(route('cross-dock.batalkan', $tanda->id))->assertForbidden();
        $this->actingAs($dalam)->post(route('cross-dock.batalkan', $tanda->id))->assertSessionHasNoErrors();
    }

    public function test_subkontrak_hanya_petugas_transfer_gudang_asal(): void
    {
        [$gudang, $luar, $dalam] = $this->duaPetugas();
        $isi = ['tanggal' => today()->toDateString(), 'supplier_id' => $this->supplierBaru()->id, 'gudang_asal_id' => $gudang->id, 'details' => [['bahan_id' => $this->bahanBaru()->id, 'jumlah' => 1]]];
        $this->actingAs($luar)->post(route('subkontrak.store'), $isi)->assertSessionHasErrors('subkontrak');
        $this->assertStringContainsString('akses', session('errors')->first('subkontrak'));
        session()->forget('errors');
        $this->actingAs($dalam)->post(route('subkontrak.store'), $isi);
        $this->assertStringNotContainsString('akses', (string) session('errors')?->first('subkontrak'));

        $kiriman = PengirimanSubkontrak::create(['nomor' => $this->kode('SBK'), 'tanggal' => today()->toDateString(), 'supplier_id' => $this->supplierBaru()->id, 'gudang_asal_id' => $gudang->id, 'gudang_subkontrak_id' => $this->gudangBaru()->id, 'status' => PengirimanSubkontrak::DIKIRIM, 'dibuat_oleh' => $dalam->id]);
        $terima = ['tanggal' => today()->toDateString(), 'kembali' => [1 => 1]];
        $this->actingAs($luar)->post(route('subkontrak.terima', $kiriman->id), $terima)->assertForbidden();
        $this->assertNotSame(403, $this->actingAs($dalam)->post(route('subkontrak.terima', $kiriman->id), $terima)->status());
    }

    public function test_purchasing_dan_accounting_tidak_bisa_menerima_kembali_atau_mengelola_titipan(): void
    {
        $keluar = PengeluaranBarang::firstOrFail();
        $titipan = BarangTitipan::where('status', BarangTitipan::DITERIMA)->firstOrFail();
        $baru = ['supplier_id' => $this->supplierBaru()->id, 'deskripsi' => 'Titipan uji', 'tanggal_terima' => today()->toDateString()];
        $sebelum = BarangTitipan::count();

        foreach ([User::ROLE_PURCHASING, User::ROLE_ACCOUNTING] as $peran) {
            $this->actingAs($this->pengguna($peran));
            $this->post(route('pengeluaran-barang.terima', $keluar->id), ['baris' => [1 => ['status' => null]]])->assertForbidden();
            $this->post(route('barang-titipan.store'), $baru)->assertForbidden();
            $this->post(route('barang-titipan.selesai', $titipan->id), ['status' => BarangTitipan::DIKEMBALIKAN])->assertForbidden();
        }
        $this->assertSame($sebelum, BarangTitipan::count());
        $this->assertSame(BarangTitipan::DITERIMA, $titipan->fresh()->status);

        $this->actingAs($this->petugasGudang());
        $this->post(route('barang-titipan.store'), $baru)->assertSessionHasNoErrors();
        $this->post(route('barang-titipan.selesai', $titipan->id), ['status' => BarangTitipan::DIKEMBALIKAN])->assertSessionHasNoErrors();
        $this->assertSame($sebelum + 1, BarangTitipan::count());
    }

    private function duaPetugas(): array
    {
        $gudang = $this->gudangBaru();
        $gudang->forceFill(['aktif' => true, 'boleh_penerimaan' => true, 'boleh_npk' => true, 'boleh_transfer' => true])->save();

        return [$gudang, $this->petugasDi($this->gudangBaru()), $this->petugasDi($gudang)];
    }

    private function masuk(User $pengguna): array
    {
        $jawaban = $this->post(route('login.attempt'), ['email' => $pengguna->email, 'password' => 'password', 'remember' => 1]);
        $this->assertAuthenticatedAs($pengguna);
        $cookie = $jawaban->getCookie(Auth::guard('web')->getRecallerName())->getValue();
        app('auth')->forgetGuards();
        $this->get(route('profil.show'))->assertOk();
        $sesi = session()->all();

        return [$sesi, $cookie];
    }

    private function pakaiSesi(array $isi): void
    {
        session()->flush();
        session()->put($isi);
        app('auth')->forgetGuards();
    }
}
