<?php

namespace Tests\Feature;

use App\Models\FakturPembelian;
use App\Models\FakturPenjualan;
use App\Models\Gudang;
use App\Models\Jurnal;
use App\Models\PemakaianBarang;
use App\Models\PemeriksaanConsider;
use App\Models\PenerimaanBarang;
use App\Models\PesananPembelian;
use App\Models\StockOpname;
use App\Models\TransferGudang;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\DataGelombang1;
use Tests\TestCase;

class Gelombang1DokumenTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang1;

    public function test_jurnal_posted_tidak_bisa_diubah_atau_dihapus_super_admin(): void
    {
        $jurnal = $this->jurnalBaru('POSTED');
        [$debit, $kredit] = $this->akun();
        $isi = ['no_jurnal' => '26-12-JU-XII-901', 'tanggal' => today()->toDateString(), 'details' => [['coa_id' => $debit, 'debit' => 5], ['coa_id' => $kredit, 'kredit' => 5]]];

        $this->actingAs($this->superAdmin());
        $this->putJson(route('jurnal.update', $jurnal->id), $isi)->assertStatus(422);
        $this->deleteJson(route('jurnal.destroy', $jurnal->id))->assertStatus(422);

        $this->assertSame($jurnal->no_jurnal, Jurnal::findOrFail($jurnal->id)->no_jurnal);
        $this->assertEquals(1000, $jurnal->details()->sum('debit'));
    }

    public function test_baris_jurnal_posted_tidak_bisa_ditambah_diubah_atau_dihapus(): void
    {
        $jurnal = $this->jurnalBaru('POSTED');
        $baris = $jurnal->details()->first();
        [$debit] = $this->akun();

        $this->actingAs($this->superAdmin());
        $this->postJson(route('jurnal-detail.store'), ['jurnal_id' => $jurnal->id, 'coa_id' => $debit, 'debit' => 5])->assertStatus(422);
        $this->putJson(route('jurnal-detail.update', $baris->id), ['coa_id' => $debit, 'debit' => 5, 'kredit' => 0])->assertStatus(422);
        $this->deleteJson(route('jurnal-detail.destroy', $baris->id))->assertStatus(422);

        $this->assertSame(2, $jurnal->details()->count());
        $this->assertEquals(1000, $jurnal->details()->sum('debit'));
    }

    public function test_super_admin_tidak_bisa_menyetujui_jurnal_buatannya_sendiri(): void
    {
        $admin = $this->superAdmin();
        $jurnal = $this->jurnalBaru('PENDING_APPROVAL', ['created_by' => $admin->id]);

        $this->actingAs($admin)->postJson(route('jurnal.approve', $jurnal->id))->assertStatus(422);

        $this->assertSame('PENDING_APPROVAL', $jurnal->fresh()->status);
    }

    public function test_jurnal_draft_tidak_bisa_langsung_disetujui_dan_persetujuan_kedua_ditolak(): void
    {
        $this->actingAs($this->superAdmin());
        $draf = $this->jurnalBaru('DRAFT', ['created_by' => $this->superAdmin()->id]);
        $this->postJson(route('jurnal.approve', $draf->id))->assertStatus(422);
        $this->assertSame('DRAFT', $draf->fresh()->status);

        $menunggu = $this->jurnalBaru('PENDING_APPROVAL', ['created_by' => $this->superAdmin()->id]);
        $this->postJson(route('jurnal.approve', $menunggu->id))->assertOk();
        $this->postJson(route('jurnal.approve', $menunggu->id))->assertStatus(422);
        $this->assertSame('POSTED', $menunggu->fresh()->status);
    }

    public function test_tombol_jurnal_mengikuti_status_juga_untuk_super_admin(): void
    {
        $admin = $this->superAdmin();
        $posted = $this->jurnalBaru('POSTED', ['tanggal' => '2099-12-31']);
        $draf = $this->jurnalBaru('DRAFT', ['tanggal' => '2099-12-31']);
        $sistem = $this->jurnalBaru('POSTED', ['tanggal' => '2099-12-31', 'sumber_transaksi' => 'NPK']);
        $menunggu = $this->jurnalBaru('PENDING_APPROVAL', ['tanggal' => '2099-12-31', 'created_by' => $admin->id]);

        $baris = collect($this->actingAs($admin)->getJson(route('jurnal.index', ['draw' => 1, 'start' => 0, 'length' => 100]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data'))->keyBy('no_jurnal');
        $izin = fn(Jurnal $j) => array_keys(array_filter(array_intersect_key($baris[$j->no_jurnal], array_flip(['can_update', 'can_delete', 'can_post', 'can_reverse', 'can_approve']))));

        $this->assertEqualsCanonicalizing(['can_reverse'], $izin($posted));
        $this->assertEqualsCanonicalizing(['can_update', 'can_delete', 'can_post'], $izin($draf));
        $this->assertSame([], $izin($sistem));
        $this->assertSame([], $izin($menunggu));
    }

    public function test_lpb_posted_tidak_bisa_diubah_atau_dihapus_super_admin(): void
    {
        $lpb = $this->lpbBaru();
        $detail = $lpb->details()->firstOrFail();
        $isiBaris = ['id_bahan' => $detail->id_bahan, 'id_kategori' => $detail->id_kategori, 'jumlah_barang_diterima' => 3];

        $this->actingAs($this->superAdmin());
        $this->putJson(route('penerimaan-barang.update', $lpb->id_lpb), ['tanggal' => today()->toDateString(), 'no_sj' => 'GANTI', 'details' => [$isiBaris + ['id' => $detail->id]]])->assertStatus(422);
        $this->putJson(route('penerimaan-barang.details.update', [$lpb->id_lpb, $detail->id]), $isiBaris)->assertStatus(422);
        $this->deleteJson(route('penerimaan-barang.details.destroy', [$lpb->id_lpb, $detail->id]))->assertStatus(422);
        $this->deleteJson(route('penerimaan-barang.destroy', $lpb->id_lpb))->assertStatus(422);

        $this->assertSame('SJ-UJI', PenerimaanBarang::findOrFail($lpb->id)->no_sj);
        $this->assertEquals(10, $lpb->details()->sum('jumlah_barang_diterima'));
    }

    public function test_npk_posted_tidak_bisa_diubah_atau_dihapus_super_admin(): void
    {
        $npk = PemakaianBarang::where('status', PemakaianBarang::POSTED)->firstOrFail();
        $isi = [
            'kode' => $npk->kode, 'tanggal' => today()->toDateString(), 'id_barang' => $npk->id_barang,
            'id_gudang_asal' => $npk->id_gudang_asal ?: Gudang::firstOrFail()->id, 'jumlah' => 1, 'status' => 'DRAFT',
        ];

        $this->actingAs($this->superAdmin());
        $this->putJson(route('pemakaian-barang.update', $npk->id), $isi)->assertStatus(422);
        $this->deleteJson(route('pemakaian-barang.destroy', $npk->id))->assertStatus(422);

        $this->assertEquals($npk->jumlah, PemakaianBarang::findOrFail($npk->id)->jumlah);
    }

    public function test_transfer_terkirim_tidak_bisa_diubah_atau_dihapus_super_admin(): void
    {
        $transfer = TransferGudang::where('status', TransferGudang::DIKIRIM)->firstOrFail();
        $baris = $transfer->details()->firstOrFail();
        $isi = [
            'nomor_transfer' => $transfer->nomor_transfer, 'tanggal' => today()->toDateString(),
            'gudang_asal_id' => $transfer->gudang_asal_id, 'gudang_tujuan_id' => $transfer->gudang_tujuan_id,
            'details' => [['bahan_id' => $baris->bahan_id, 'jumlah' => 999]],
        ];

        $this->actingAs($this->superAdmin());
        $this->putJson(route('transfer-gudangs.update', $transfer->id), $isi)->assertStatus(422);
        $this->deleteJson(route('transfer-gudangs.destroy', $transfer->id))->assertStatus(422);
        $this->postJson(route('transfer-gudangs.submit', $transfer->id))->assertStatus(422);

        $this->assertSame(TransferGudang::DIKIRIM, $transfer->fresh()->status);
        $this->assertEquals($baris->jumlah, $transfer->details()->firstOrFail()->jumlah);
    }

    public function test_opname_posted_tidak_bisa_diubah_dihapus_atau_dikembalikan_statusnya(): void
    {
        $opname = StockOpname::where('status', StockOpname::POSTED)->firstOrFail();
        $baris = $opname->details()->firstOrFail();
        $isi = [
            'number' => $opname->number, 'warehouse_id' => $opname->warehouse_id, 'jenis' => $opname->jenis ?: 'PENUH',
            'cutoff_at' => now()->toDateTimeString(), 'items' => [['bahan_id' => $baris->bahan_id, 'physical_quantity' => 999]],
            'details' => [['bahan_id' => $baris->bahan_id, 'physical_quantity' => 999]],
        ];

        $this->actingAs($this->superAdmin());
        $this->deleteJson(route('stock-opname.destroy', $opname->id))->assertStatus(422);
        $this->postJson(route('stock-opname.submit', $opname->id))->assertStatus(422);
        $this->postJson(route('stock-opname.reject', $opname->id), ['approval_note' => 'uji'])->assertStatus(422);
        $ubah = $this->putJson(route('stock-opname.update', $opname->id), $isi);
        $this->assertSame(422, $ubah->status(), $ubah->getContent());

        $this->assertSame(StockOpname::POSTED, $opname->fresh()->status);
        $this->assertSame($opname->details()->count(), StockOpname::findOrFail($opname->id)->details()->count());
    }

    public function test_pemeriksaan_terkonfirmasi_tidak_bisa_diubah_atau_dihapus(): void
    {
        $gudang = Gudang::orderBy('id')->limit(3)->pluck('id')->all();
        while (count($gudang) < 3) {
            $gudang[] = $this->gudangBaru()->id;
        }
        $admin = $this->superAdmin();
        $periksa = PemeriksaanConsider::create([
            'nomor_pemeriksaan' => $this->kode('PC'), 'tanggal' => today()->toDateString(),
            'gudang_consider_id' => $gudang[0], 'gudang_baik_id' => $gudang[1], 'gudang_rusak_id' => $gudang[2],
            'status' => 'DIKONFIRMASI', 'dibuat_oleh' => $admin->id,
        ]);

        $this->actingAs($admin)->deleteJson(route('pemeriksaan-considers.destroy', $periksa->id))->assertStatus(422);

        $this->assertDatabaseHas('pemeriksaan_considers', ['id' => $periksa->id]);
    }

    public function test_faktur_penjualan_posted_tidak_bisa_dihapus(): void
    {
        $faktur = FakturPenjualan::firstOrFail();

        $this->actingAs($this->superAdmin())->deleteJson(route('faktur-penjualan.destroy', $faktur->id))->assertStatus(422);

        $this->assertDatabaseHas('wms_faktur_penjualan', ['id' => $faktur->id]);
    }

    public function test_po_yang_barangnya_datang_tidak_bisa_dihapus(): void
    {
        $po = $this->poBaru([], 10, 4);

        $this->actingAs($this->superAdmin())->deleteJson(route('pembelian.destroy', $po->no_po))->assertStatus(422);

        $this->assertDatabaseHas('wms_pesanan_pembelian', ['id' => $po->id]);
    }

    public function test_tombol_hapus_po_tidak_muncul_bila_ada_lpb_draf(): void
    {
        $lpb = $this->lpbBaru('DRAFT');
        $kosong = $this->poBaru();
        PesananPembelian::whereIn('no_po', [$lpb->no_po, $kosong->no_po])->update(['tanggal' => '2030-12-31']);
        $this->actingAs($this->superAdmin());

        $baris = collect($this->getJson(route('pembelian.index', ['draw' => 1, 'start' => 0, 'length' => 100]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data'))->keyBy('no_po');

        $this->assertFalse($baris[$lpb->no_po]['can_delete']);
        $this->assertTrue($baris[$kosong->no_po]['can_delete']);
        $this->deleteJson(route('pembelian.destroy', $lpb->no_po))->assertStatus(422);
    }

    public function test_po_jasa_yang_sudah_diterima_tidak_bisa_dihapus(): void
    {
        $po = \App\Models\PesananJasa::whereHas('lpbs')->firstOrFail();

        $this->actingAs($this->superAdmin())->deleteJson(route('pesanan-jasa.destroy', $po->id))->assertStatus(422);

        $this->assertDatabaseHas('wms_pesanan_pembelian', ['id' => $po->id]);
    }

    public function test_tutup_po_kedua_kali_tidak_mengurangi_stok_pesanan_lagi(): void
    {
        $po = $this->poBaru();
        $bahan = $po->details()->first()->bahan_id;

        $this->actingAs($this->superAdmin());
        $this->patchJson(route('pembelian.close', $po->no_po))->assertOk();
        $sesudah = \App\Models\Bahan::findOrFail($bahan)->planning;
        $this->patchJson(route('pembelian.close', $po->no_po))->assertStatus(422);

        $this->assertEquals($sesudah, \App\Models\Bahan::findOrFail($bahan)->planning);
    }

    public function test_dua_orang_menyetujui_jurnal_bersamaan_hanya_satu_yang_diproses(): void
    {
        $admin = $this->superAdmin();
        $jurnal = $this->jurnalBaru('PENDING_APPROVAL', ['created_by' => $this->superAdmin()->id]);
        $this->didahuluiOrangLain(Jurnal::class, 'wms_jurnal', $jurnal->id, ['status' => 'POSTED', 'posted_by' => $this->superAdmin()->id]);

        $this->actingAs($admin)->postJson(route('jurnal.approve', $jurnal->id))->assertStatus(422);

        $this->assertNotSame($admin->id, (int) $jurnal->fresh()->posted_by);
    }

    public function test_dua_orang_memposting_npk_bersamaan_hanya_satu_yang_diproses(): void
    {
        $npk = PemakaianBarang::where('status', PemakaianBarang::DRAFT)->firstOrFail();
        $admin = $this->superAdmin();
        $this->didahuluiOrangLain(PemakaianBarang::class, 'wms_pemakaian_barang', $npk->id, ['status' => PemakaianBarang::POSTED]);

        $jawaban = $this->actingAs($admin)->putJson(route('pemakaian-barang.update', $npk->id), [
            'kode' => $npk->kode, 'tanggal' => today()->toDateString(), 'id_barang' => $npk->id_barang,
            'id_gudang_asal' => $npk->id_gudang_asal ?: Gudang::firstOrFail()->id, 'jumlah' => 1, 'status' => 'POSTED',
        ]);

        $this->assertSame(422, $jawaban->status(), $jawaban->getContent());
        $this->assertStringContainsString('sudah diposting', $jawaban->json('message'));
        $this->assertEquals($npk->jumlah, $npk->fresh()->jumlah);
    }

    public function test_dua_orang_menutup_po_bersamaan_hanya_satu_yang_diproses(): void
    {
        $po = $this->poBaru();
        $bahan = $po->details()->first()->bahan_id;
        $admin = $this->superAdmin();
        $sebelum = \App\Models\Bahan::findOrFail($bahan)->planning;
        $this->didahuluiOrangLain(PesananPembelian::class, 'wms_pesanan_pembelian', $po->id, ['status' => PesananPembelian::CLOSED]);

        $this->actingAs($admin)->patchJson(route('pembelian.close', $po->no_po))->assertStatus(422);

        $this->assertEquals($sebelum, \App\Models\Bahan::findOrFail($bahan)->planning);
    }

    private function didahuluiOrangLain(string $model, string $tabel, int $id, array $perubahan): void
    {
        $sudah = false;
        $model::retrieved(function ($dokumen) use (&$sudah, $tabel, $id, $perubahan) {
            if (!$sudah && (int) $dokumen->getKey() === $id) {
                $sudah = true;
                \DB::table($tabel)->where('id', $id)->update($perubahan);
            }
        });
    }

    public function test_faktur_pembelian_yang_sudah_disetujui_tidak_bisa_diubah_siapa_pun(): void
    {
        $faktur = $this->fakturPembelianBaru();
        $isi = ['no_invoice' => $faktur->no_invoice, 'kode_supplier' => $faktur->kode_supplier, 'lpb_ids' => [$this->lpbBaru()->id], 'tanggal' => today()->toDateString(), 'is_ppn' => false];

        foreach ([$this->superAdmin(), $this->pengguna(User::ROLE_ACCOUNTING)] as $pengguna) {
            $status = $this->actingAs($pengguna)->putJson(route('faktur-pembelian.update', $faktur->id), $isi)->status();
            $this->assertContains($status, [403, 422]);
        }

        $this->assertEquals(100000, FakturPembelian::findOrFail($faktur->id)->grand_total);
    }

    public function test_faktur_pembelian_menunggu_persetujuan_bisa_diubah_accounting(): void
    {
        $sumber = FakturPembelian::firstOrFail();
        $lpb = $this->lpbBaru();
        $supplier = $lpb->pesananPembelian?->supplier_id ?? PesananPembelian::where('no_po', $lpb->no_po)->value('supplier_id');
        $faktur = $this->fakturPembelianBaru(['status' => FakturPembelian::PENDING_APPROVAL, 'kode_supplier' => $supplier]);

        $jawaban = $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->putJson(route('faktur-pembelian.update', $faktur->id), [
            'no_invoice' => $faktur->no_invoice, 'kode_supplier' => $supplier, 'lpb_ids' => [$lpb->id],
            'tanggal' => today()->toDateString(), 'is_ppn' => false, 'note' => 'sudah diubah',
        ]);

        $this->assertSame(200, $jawaban->status(), $jawaban->getContent());
        $this->assertSame('sudah diubah', FakturPembelian::findOrFail($faktur->id)->note);
    }

    public function test_tombol_faktur_dan_opname_mengikuti_status_juga_untuk_super_admin(): void
    {
        $menunggu = $this->fakturPembelianBaru(['status' => FakturPembelian::PENDING_APPROVAL, 'tanggal' => '2099-12-31']);
        $belum = $this->fakturPembelianBaru(['tanggal' => '2099-12-31']);
        $this->actingAs($this->superAdmin());
        $ajax = fn(string $rute) => collect($this->getJson(route($rute, ['draw' => 1, 'start' => 0, 'length' => 100]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data'))->keyBy('id');

        $faktur = $ajax('faktur-pembelian.index');
        $this->assertTrue($faktur[$menunggu->id]['can_approve']);
        $this->assertFalse($faktur[$menunggu->id]['can_pay']);
        $this->assertFalse($faktur[$belum->id]['can_approve']);
        $this->assertTrue($faktur[$belum->id]['can_pay']);

        $opname = $ajax('stock-opname.index')[StockOpname::where('status', StockOpname::POSTED)->firstOrFail()->id];
        foreach (['can_update', 'can_delete', 'can_submit', 'can_approve', 'can_reject', 'can_post'] as $izin) {
            $this->assertFalse($opname[$izin], $izin);
        }
    }

    public function test_tombol_opname_mengikuti_status_dan_peran(): void
    {
        $admin = $this->superAdmin();
        $sumber = StockOpname::firstOrFail();
        $opname = [];
        foreach ([StockOpname::DRAFT, StockOpname::SUBMITTED, StockOpname::APPROVED, StockOpname::REJECTED, StockOpname::POSTED] as $status) {
            $baru = $sumber->replicate();
            $baru->forceFill(['number' => $this->kode('OPN'), 'status' => $status, 'created_at' => '2030-12-31'])->save();
            $opname[$status] = $baru->id;
        }

        $data = collect($this->actingAs($admin)->getJson(route('stock-opname.index', ['draw' => 1, 'start' => 0, 'length' => 100]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data'))->keyBy('id');
        $izin = fn(string $status) => array_keys(array_filter(array_intersect_key($data[$opname[$status]], array_flip(['can_update', 'can_delete', 'can_submit', 'can_approve', 'can_reject', 'can_post', 'can_recount', 'can_cancel']))));

        $this->assertEqualsCanonicalizing(['can_update', 'can_delete', 'can_submit'], $izin(StockOpname::DRAFT));
        $this->assertEqualsCanonicalizing(['can_approve', 'can_reject'], $izin(StockOpname::SUBMITTED));
        $this->assertEqualsCanonicalizing(['can_post', 'can_recount', 'can_cancel'], $izin(StockOpname::APPROVED));
        $this->assertEqualsCanonicalizing(['can_update', 'can_submit'], $izin(StockOpname::REJECTED));
        $this->assertSame([], $izin(StockOpname::POSTED));
    }

    public function test_faktur_yang_menunggu_persetujuan_tidak_bisa_dibayar_super_admin(): void
    {
        $faktur = $this->fakturPembelianBaru(['status' => FakturPembelian::PENDING_APPROVAL]);

        $this->actingAs($this->superAdmin())->postJson(route('pembayaran-faktur.store'), [
            'invoice_lpb_id' => $faktur->id, 'tanggal_pembayaran' => today()->toDateString(), 'metode_pembayaran' => 'Transfer',
            'coa_kas_bank_id' => \App\Models\BaganAkun::where('is_active', 1)->where('is_postable', 1)->where('is_cash_bank', 1)->value('id'),
            'jumlah_pembayaran' => 1000, 'payment_number' => '26-26-PY-XII-999',
        ])->assertStatus(422);

        $this->assertEquals(100000, $faktur->fresh()->sisa_tagihan);
    }
}
