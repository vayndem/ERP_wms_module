<?php

namespace Tests\Feature;

use App\Models\AccountingSetting;
use App\Models\BaganAkun;
use App\Models\FakturPembelian;
use App\Models\FakturPenjualan;
use App\Models\Gudang;
use App\Models\Jurnal;
use App\Models\LayerPersediaan;
use App\Models\Pelanggan;
use App\Models\PemakaianBarang;
use App\Models\PenerimaanBarang;
use App\Models\PermintaanPersetujuan;
use App\Models\PesananPembelian;
use App\Models\ReturPembelian;
use App\Models\ReturPenjualan;
use App\Models\RevaluasiKurs;
use App\Models\StockOpname;
use App\Models\StokGudang;
use App\Models\SuratJalan;
use App\Models\TransferGudang;
use App\Models\User;
use App\Services\AccountingReconciliationService;
use App\Services\FakturPenjualanService;
use App\Services\PenjualanService;
use App\Services\RevaluasiKursService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\DataGelombang1;
use Tests\TestCase;

class Gelombang2Test extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang1;

    private function periksa(string $kunci): int
    {
        $hasil = app(AccountingReconciliationService::class)->checks()->firstWhere('key', $kunci);

        $this->assertNotNull($hasil, "Pemeriksaan {$kunci} tidak ada.");

        return (int) $hasil['invalid'];
    }

    private function terima(Gudang $gudang, float $jumlah = 10, float $harga = 10000, ?int $bahanId = null): PenerimaanBarang
    {
        $po = $this->poBaru(['gudang_id' => $gudang->id], $jumlah);
        $po->details()->update(['harga' => $harga, 'exclude' => $jumlah * $harga, 'include' => $jumlah * $harga]);
        if ($bahanId) {
            $po->details()->update(['bahan_id' => $bahanId]);
        }

        $this->actingAs($this->superAdmin())->postJson(route('penerimaan-barang.store'), [
            'tanggal' => today()->toDateString(),
            'no_po' => $po->no_po,
            'no_sj' => 'SJ-G2',
            'details' => [[
                'id_bahan' => $po->details()->first()->bahan_id,
                'id_kategori' => \App\Models\Bahan::findOrFail($po->details()->first()->bahan_id)->kategori,
                'jumlah_barang_diterima' => $jumlah,
            ]],
        ])->assertSuccessful();

        return PenerimaanBarang::with('details')->where('no_po', $po->no_po)->firstOrFail();
    }

    private function retur(PenerimaanBarang $lpb, float $jumlah, array $baris = [])
    {
        return $this->actingAs($this->superAdmin())->postJson(route('retur-pembelian.store'), [
            'lpb_id' => $lpb->id,
            'tanggal' => today()->toDateString(),
            'alasan' => 'Barang dikembalikan ke pemasok',
            'details' => [$baris + ['lpb_detail_id' => $lpb->details->first()->id, 'jumlah_retur' => $jumlah]],
        ]);
    }

    private function fakturkan(PenerimaanBarang $lpb, array $lain = [])
    {
        return $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->postJson(route('faktur-pembelian.store'), $lain + [
            'no_invoice' => $this->kode('INV'),
            'lpb_ids' => [$lpb->id],
            'kode_supplier' => PesananPembelian::where('no_po', $lpb->no_po)->value('supplier_id'),
            'tanggal' => today()->toDateString(),
            'is_ppn' => 0,
        ]);
    }

    private function setujuiFaktur(int $id): void
    {
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING_MANAGER))
            ->postJson(route('faktur-pembelian.approve', $id))->assertOk();
    }

    private function tolakSebagian(PenerimaanBarang $lpb, float $diterima): void
    {
        $this->actingAs($this->superAdmin())->post(route('wms-control.penerimaan-barang.inspect', $lpb), [
            'decisions' => [$lpb->details->first()->id => ['accepted' => $diterima, 'reason' => 'cacat']],
        ])->assertSessionHasNoErrors();
    }

    private function balik(string $route, $dokumen)
    {
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))
            ->post(route($route, $dokumen), ['reason' => 'Pembalikan untuk pengujian'])
            ->assertSessionHasNoErrors();

        $permintaan = PermintaanPersetujuan::latest('id')->firstOrFail();

        return $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING_MANAGER))
            ->post(route('permintaan-persetujuan.approve', $permintaan));
    }

    private function saldoStok(int $gudangId, int $bahanId): float
    {
        return (float) StokGudang::where('gudang_id', $gudangId)->where('bahan_id', $bahanId)->value('stok_tersedia');
    }

    public function test_a3_faktur_hanya_menagih_barang_yang_tidak_diretur(): void
    {
        $lpb = $this->terima($this->gudangBaru());
        $this->retur($lpb, 2)->assertCreated();

        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))
            ->getJson(route('faktur-pembelian.get-lpb-detail', $lpb->id_lpb))
            ->assertOk()->assertJsonFragment(['jumlah_retur' => 2])->assertJsonFragment(['jumlah_ditagih' => 8]);

        $faktur = FakturPembelian::findOrFail($this->fakturkan($lpb)->assertCreated()->json('data.id'));
        $this->assertEqualsWithDelta(80000, (float) $faktur->grand_total, 0.01);
        $this->setujuiFaktur($faktur->id);

        $jurnal = Jurnal::where('sumber_transaksi', 'INVOICE_SUPPLIER')->where('reff_id', $faktur->id)->firstOrFail();
        $this->assertEqualsWithDelta((float) $jurnal->total_debit, (float) $jurnal->total_kredit, 0.01);
        $this->assertEqualsWithDelta(80000, (float) $jurnal->total_debit, 0.01);
        $this->assertSame(0, $this->periksa('grni'));
    }

    public function test_a3_lpb_yang_diretur_seluruhnya_tidak_bisa_difakturkan(): void
    {
        $lpb = $this->terima($this->gudangBaru());
        $this->retur($lpb, 10)->assertCreated();

        $respons = $this->fakturkan($lpb)->assertStatus(422);

        $this->assertStringContainsString('sudah diretur', $respons->json('message'));
        $this->assertNull($lpb->fresh()->no_invoice);
    }

    public function test_a4_retur_barang_ditolak_qc_memotong_gudang_consider(): void
    {
        $gudang = $this->gudangBaru();
        $lpb = $this->terima($gudang);
        $this->tolakSebagian($lpb, 6);

        $detail = $lpb->details->first();
        $ditolak = LayerPersediaan::where('source_id', $detail->id)->where('source_type', 'like', 'QC_REJECT_%')->firstOrFail();

        $isi = $this->actingAs($this->superAdmin())->getJson(route('retur-pembelian.get-lpb-detail', $lpb->id_lpb))->assertOk();
        $this->assertEqualsCanonicalizing(['BAIK', 'DITOLAK_QC'], array_column($isi->json('items'), 'kondisi'));

        $sebelum = $this->saldoStok($ditolak->gudang_id, $detail->id_bahan);
        $respons = $this->retur($lpb, 4, ['layer_id' => $ditolak->id])->assertCreated();

        $this->assertEqualsWithDelta(6, $this->saldoStok($gudang->id, $detail->id_bahan), 0.000001);
        $this->assertEqualsWithDelta($sebelum - 4, $this->saldoStok($ditolak->gudang_id, $detail->id_bahan), 0.000001);
        $this->assertEqualsWithDelta(0, (float) $ditolak->fresh()->remaining_quantity, 0.000001);

        $retur = ReturPembelian::findOrFail($respons->json('data.id'));
        $this->balik('wms-control.retur-pembelian.reverse', $retur)->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(4, (float) $ditolak->fresh()->remaining_quantity, 0.000001);
        $this->assertEqualsWithDelta(6, $this->saldoStok($gudang->id, $detail->id_bahan), 0.000001);
        $this->assertSame(0, $this->periksa('stok_gudang'));
    }

    public function test_b5_faktur_dengan_retur_aktif_tidak_bisa_dibatalkan(): void
    {
        $lpb = $this->terima($this->gudangBaru());
        $id = $this->fakturkan($lpb)->assertCreated()->json('data.id');
        $this->setujuiFaktur($id);
        $this->retur($lpb, 2)->assertCreated();

        $this->actingAs($this->superAdmin())->deleteJson(route('faktur-pembelian.destroy', $id))
            ->assertStatus(422)->assertJsonFragment(['success' => false]);

        $this->assertNotSame(FakturPembelian::VOID, FakturPembelian::findOrFail($id)->status);
    }

    public function test_b6_penerimaan_yang_ditolak_qc_tidak_bisa_dibalik(): void
    {
        $gudang = $this->gudangBaru();
        $lpb = $this->terima($gudang);
        $this->terima($gudang, bahanId: $lpb->details->first()->id_bahan);
        $this->tolakSebagian($lpb, 6);

        $this->balik('wms-control.penerimaan-barang.reverse', $lpb)->assertSessionHasErrors('persetujuan');

        $this->assertSame(PenerimaanBarang::POSTED, $lpb->fresh()->status);
        $this->assertEqualsWithDelta(16, $this->saldoStok($gudang->id, $lpb->details->first()->id_bahan), 0.000001);
    }

    public function test_b7_npk_dari_perintah_kerja_batal_tidak_bisa_dibalik(): void
    {
        $lpb = $this->terima($this->gudangBaru());
        $bahanId = $lpb->details->first()->id_bahan;
        $admin = $this->superAdmin();
        $pelanggan = Pelanggan::create(['kode' => $this->kode('CUST'), 'nama' => 'PT Uji', 'termin_hari' => 30, 'is_active' => true]);
        $this->actingAs($admin);
        $pesanan = app(PenjualanService::class)->buatPesanan([
            'tanggal' => today()->toDateString(),
            'pelanggan_id' => $pelanggan->id,
            'gudang_id' => $lpb->gudang_id,
            'is_ppn' => false,
            'details' => [['bahan_id' => $this->bahanBaru()->id, 'jumlah' => 4, 'harga_satuan' => 100000]],
        ], $admin);
        $layanan = app(\App\Services\DataPesananService::class);
        $perintah = $layanan->rilis($layanan->buat($pesanan->details->first(), [
            'tanggal' => today()->toDateString(), 'gudang_id' => $lpb->gudang_id, 'jumlah_rencana' => 4,
        ], $admin));

        $this->actingAs($admin)->post(route('pemakaian-barang.store'), [
            'data_pesanan_id' => $perintah->id,
            'tanggal' => today()->toDateString(),
            'id_barang' => $bahanId,
            'id_gudang_asal' => $lpb->gudang_id,
            'jumlah' => 2,
            'status' => 'POSTED',
        ])->assertSessionHasNoErrors();
        $npk = PemakaianBarang::where('data_pesanan_id', $perintah->id)->firstOrFail();
        $layanan->batalkan($perintah->fresh(), app(\App\Services\WmsAccountingService::class));

        $this->balik('wms-control.pemakaian-barang.reverse', $npk)->assertSessionHasErrors('persetujuan');

        $this->assertEqualsWithDelta(8, $this->saldoStok($lpb->gudang_id, $bahanId), 0.000001);
    }

    private function opnameDisetujui(PenerimaanBarang $lpb): StockOpname
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->post(route('stock-opname.store'), [
            'warehouse_id' => $lpb->gudang_id,
            'cutoff_at' => now()->toDateTimeString(),
            'items' => [['bahan_id' => $lpb->details->first()->id_bahan, 'physical_quantity' => 9, 'reason' => 'selisih hitung']],
        ])->assertSessionHasNoErrors();
        $opname = StockOpname::where('warehouse_id', $lpb->gudang_id)->firstOrFail();
        $this->actingAs($admin)->postJson(route('stock-opname.submit', $opname))->assertOk();
        $this->actingAs($admin)->postJson(route('stock-opname.approve', $opname), ['items' => $opname->details()->pluck('id')->map(fn ($id) => ['id' => $id])->all()])->assertOk();

        return $opname->fresh();
    }

    public function test_b8_opname_macet_bisa_dihitung_ulang(): void
    {
        $lpb = $this->terima($this->gudangBaru());
        $opname = $this->opnameDisetujui($lpb);
        $this->retur($lpb, 2)->assertCreated();

        $this->actingAs($this->superAdmin())->postJson(route('stock-opname.post', $opname))->assertStatus(422);
        $this->actingAs($this->superAdmin())->postJson(route('stock-opname.recount', $opname))->assertOk();

        $opname->refresh();
        $this->assertSame(StockOpname::DRAFT, $opname->status);
        $this->assertEqualsWithDelta(8, (float) $opname->details()->first()->system_quantity, 0.000001);
        $this->assertNull($opname->details()->first()->physical_confirmed_at);
    }

    public function test_b8_opname_bisa_dibatalkan_dengan_alasan(): void
    {
        $lpb = $this->terima($this->gudangBaru());
        $opname = $this->opnameDisetujui($lpb);

        $this->actingAs($this->superAdmin())->postJson(route('stock-opname.cancel', $opname), [])->assertStatus(422);
        $this->actingAs($this->superAdmin())->postJson(route('stock-opname.cancel', $opname), ['approval_note' => 'Hitungan salah gudang'])->assertOk();

        $this->assertSame(StockOpname::CANCELLED, $opname->fresh()->status);
    }

    public function test_opname_approved_tidak_bisa_diubah_atau_dihapus_super_admin(): void
    {
        $lpb = $this->terima($this->gudangBaru());
        $opname = $this->opnameDisetujui($lpb);
        $admin = $this->superAdmin();
        $isi = [
            'warehouse_id' => $opname->warehouse_id,
            'cutoff_at' => now()->toDateTimeString(),
            'items' => [['bahan_id' => $lpb->details->first()->id_bahan, 'physical_quantity' => 1, 'reason' => 'ubah']],
        ];

        $this->actingAs($admin)->get(route('stock-opname.edit', $opname))->assertRedirect()->assertSessionHasErrors('dokumen');
        $this->actingAs($admin)->putJson(route('stock-opname.update', $opname), $isi)->assertStatus(422);
        $this->actingAs($admin)->deleteJson(route('stock-opname.destroy', $opname))->assertStatus(422);
        $this->actingAs($admin)->postJson(route('stock-opname.submit', $opname))->assertStatus(422);
        $this->actingAs($admin)->postJson(route('stock-opname.reject', $opname), ['approval_note' => 'uji'])->assertStatus(422);

        $this->assertSame(StockOpname::APPROVED, $opname->fresh()->status);
        $this->assertEqualsWithDelta(9, (float) $opname->details()->first()->physical_quantity, 0.000001);
    }

    public function test_b9_barang_kurang_saat_transfer_dicatat_dan_dibebankan_setelah_disetujui(): void
    {
        $lpb = $this->terima($this->gudangBaru());
        $bahanId = $lpb->details->first()->id_bahan;
        $admin = $this->superAdmin();
        $tujuan = $this->gudangBaru();

        $this->actingAs($admin)->post(route('transfer-gudangs.store'), [
            'tanggal' => today()->toDateString(),
            'gudang_asal_id' => $lpb->gudang_id,
            'gudang_tujuan_id' => $tujuan->id,
            'details' => [['bahan_id' => $bahanId, 'jumlah' => 5]],
        ])->assertSessionHasNoErrors();
        $transfer = TransferGudang::where('gudang_tujuan_id', $tujuan->id)->firstOrFail();
        $this->actingAs($admin)->post(route('transfer-gudangs.submit', $transfer));
        $this->actingAs($admin)->post(route('transfer-gudangs.confirm', $transfer));
        $this->actingAs($admin)->post(route('transfer-gudangs.receive', $transfer), [
            'received' => [$transfer->details()->first()->id => 3],
            'notes' => 'Dua hilang di jalan',
        ])->assertSessionHasNoErrors();

        $permintaan = PermintaanPersetujuan::where('jenis', PermintaanPersetujuan::SELISIH_TRANSFER)->latest('id')->firstOrFail();
        $this->assertNull(Jurnal::where('sumber_transaksi', 'TRANSFER_SELISIH')->where('reff_id', $transfer->id)->first());
        $this->assertSame(0, $this->periksa('transit'));

        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING_MANAGER))
            ->post(route('permintaan-persetujuan.approve', $permintaan))->assertSessionHasNoErrors();

        $jurnal = Jurnal::where('sumber_transaksi', 'TRANSFER_SELISIH')->where('reff_id', $transfer->id)->firstOrFail();
        $this->assertEqualsWithDelta(20000, (float) $jurnal->total_debit, 0.01);
        $this->assertEqualsWithDelta(20000, (float) $jurnal->total_kredit, 0.01);
        $this->assertSame(0, $this->periksa('transit'));
    }

    public function test_b10_cetak_po_dari_daftar_memuat_barang_jumlah_dan_harga(): void
    {
        $po = $this->poBaru(jumlah: 7);

        $this->actingAs($this->superAdmin())->get(route('pembelian.cetak', $po->no_po))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $html = (new \ReflectionMethod(\App\Http\Controllers\PesananPembelianController::class, 'htmlCetak'))
            ->invoke(app(\App\Http\Controllers\PesananPembelianController::class), $po->load('supplier', 'gudang', 'details.bahan'));
        $this->assertStringContainsString($po->details->first()->bahan->nama, $html);
        $this->assertStringContainsString('5.000,00', $html);
    }

    public function test_b15_periode_lebih_lama_tidak_bisa_direvaluasi_lagi(): void
    {
        $faktur = $this->fakturPembelianBaru(['mata_uang_asing' => 'USD', 'kurs' => 15000, 'nilai_asing' => 6.67]);
        $pengguna = $this->pengguna(User::ROLE_ACCOUNTING);
        $lama = now()->subMonthsNoOverflow(8)->format('Y-m');
        app(RevaluasiKursService::class)->simpanKurs(['mata_uang' => 'USD', 'periode' => $lama, 'kurs' => 16000], $pengguna);
        RevaluasiKurs::create([
            'periode' => now()->format('Y-m'), 'tanggal' => today(), 'faktur_pembelian_id' => $faktur->id,
            'mata_uang' => 'USD', 'valas_beredar' => 1, 'kurs_lama' => 1, 'kurs_baru' => 1,
            'nilai_lama' => 1, 'nilai_baru' => 1, 'selisih' => 0, 'dibuat_oleh' => $pengguna->id,
        ]);

        $this->actingAs($pengguna)->post(route('revaluasi-kurs.posting'), ['periode' => $lama])
            ->assertSessionHasErrors('revaluasi');

        $this->assertStringContainsString('sudah direvaluasi', session('errors')->first('revaluasi'));
        $this->assertFalse(RevaluasiKurs::where('periode', $lama)->exists());
    }

    public function test_c1_stok_kurang_menampilkan_alasannya(): void
    {
        $lpb = $this->terima($this->gudangBaru());

        $respons = $this->actingAs($this->superAdmin())->postJson(route('pemakaian-barang.store'), [
            'tanggal' => today()->toDateString(),
            'id_barang' => $lpb->details->first()->id_bahan,
            'id_gudang_asal' => $lpb->gudang_id,
            'jumlah' => 999,
            'status' => 'POSTED',
        ])->assertStatus(422);

        $this->assertNotSame('Server Error', $respons->json('message'));
        $this->assertFalse(PemakaianBarang::where('id_gudang_asal', $lpb->gudang_id)->exists());
    }

    public function test_c8_cari_po_dengan_nama_supplier(): void
    {
        $po = $this->poBaru();
        $nama = $po->supplier()->first()->nama;

        $data = $this->actingAs($this->superAdmin())->getJson(route('pembelian.index', [
            'draw' => 1, 'start' => 0, 'length' => 10,
            'columns' => [['data' => 'nama', 'name' => 'nama', 'searchable' => 'true', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']]],
            'search' => ['value' => $nama, 'regex' => 'false'],
        ]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data');

        $this->assertSame([$po->no_po], array_column($data, 'no_po'));
    }

    public function test_c15_form_penerimaan_tidak_menawarkan_po_jasa(): void
    {
        $barang = $this->poBaru();
        $jasa = $this->poBaru(['document_type' => 'SERVICE']);

        $daftar = $this->actingAs($this->superAdmin())->get(route('penerimaan-barang.create'))
            ->assertOk()->viewData('pos')->pluck('no_po');

        $this->assertContains($barang->no_po, $daftar);
        $this->assertNotContains($jasa->no_po, $daftar);
    }

    public function test_pemeriksaan_stok_gudang_menemukan_selisih_dengan_lapisan(): void
    {
        $lpb = $this->terima($this->gudangBaru());
        $sebelum = $this->periksa('stok_gudang');

        StokGudang::where('gudang_id', $lpb->gudang_id)->where('bahan_id', $lpb->details->first()->id_bahan)->increment('stok_tersedia', 3);

        $this->assertSame($sebelum + 1, $this->periksa('stok_gudang'));
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->get(route('reconciliation.show', 'stok_gudang'))->assertOk();
    }

    public function test_pemeriksaan_jurnal_tanpa_dokumen(): void
    {
        $sebelum = $this->periksa('jurnal_dokumen');
        $jurnal = $this->jurnalBaru('POSTED', ['sumber_transaksi' => 'LPB', 'reff_id' => 987654321]);

        $this->assertSame($sebelum + 1, $this->periksa('jurnal_dokumen'));
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->get(route('reconciliation.show', 'jurnal_dokumen'))
            ->assertOk()->assertSee($jurnal->no_jurnal);
    }

    public function test_grni_tidak_menghitung_penerimaan_yang_dibalik(): void
    {
        $lpb = $this->terima($this->gudangBaru());

        $this->balik('wms-control.penerimaan-barang.reverse', $lpb)->assertSessionHasNoErrors();

        $this->assertSame(PenerimaanBarang::REVERSED, $lpb->fresh()->status);
        $this->assertSame(0, $this->periksa('grni'));
    }

    private function bayar(array $lain)
    {
        $faktur = $this->fakturPembelianBaru();

        return [$faktur, $this->actingAs($this->pengguna(User::ROLE_FINANCE))->postJson(route('pembayaran-faktur.store'), $lain + [
            'invoice_lpb_id' => $faktur->id,
            'tanggal_pembayaran' => today()->toDateString(),
            'metode_pembayaran' => 'Transfer',
            'coa_kas_bank_id' => BaganAkun::where('is_cash_bank', 1)->where('is_active', 1)->where('is_postable', 1)->value('id'),
        ])];
    }

    public function test_bayar_melebihi_sisa_dijawab_422_dengan_alasan(): void
    {
        [$faktur, $respons] = $this->bayar(['jumlah_pembayaran' => 150000]);

        $respons->assertStatus(422);
        $this->assertStringContainsString('melebihi sisa tagihan', $respons->json('message'));
        $this->assertEqualsWithDelta(100000, (float) $faktur->fresh()->sisa_tagihan, 0.01);
    }

    public function test_uang_muka_tanpa_kelebihan_bayar_dijawab_422_dengan_alasan(): void
    {
        [, $respons] = $this->bayar([
            'jumlah_pembayaran' => 50000,
            'selisih_bayar' => 1000,
            'jenis_selisih' => 'UANG_MUKA_SUPPLIER',
            'coa_selisih_id' => BaganAkun::where('is_active', 1)->where('is_postable', 1)->where('is_cash_bank', 0)->where('kode_akun', 'like', '1%')->orderByDesc('kode_akun')->value('id'),
        ]);

        $respons->assertStatus(422);
        $this->assertStringContainsString('Jenis uang muka', $respons->json('message'));
    }

    public function test_pesan_validasi_uang_berbahasa_indonesia(): void
    {
        [, $respons] = $this->bayar(['jumlah_pembayaran' => '1.000,50']);

        $respons->assertStatus(422);
        $this->assertStringContainsString('harus berupa angka', $respons->json('errors.jumlah_pembayaran.0'));
    }

    public function test_form_biasa_kembali_dengan_alasan_dan_isian(): void
    {
        $lpb = $this->terima($this->gudangBaru());
        $this->tolakSebagian($lpb, 6);

        $this->actingAs($this->superAdmin())->from('/asal')->post(route('wms-control.penerimaan-barang.inspect', $lpb), [
            'decisions' => [999999999 => ['accepted' => 1]],
        ])->assertRedirect('/asal')->assertSessionHasErrors('dokumen')->assertSessionHasInput('decisions');
    }

    public function test_kesalahan_tak_terduga_tetap_500_tanpa_pesan_dalam(): void
    {
        config(['app.debug' => false]);
        $this->mock(RevaluasiKursService::class)->shouldReceive('posting')->andThrow(new \RuntimeException('rahasia-dalam'));

        $respons = $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))
            ->postJson(route('revaluasi-kurs.posting'), ['periode' => now()->format('Y-m')]);

        $respons->assertStatus(500);
        $this->assertStringNotContainsString('rahasia-dalam', $respons->getContent());
    }

    private function pengiriman(float $jumlah = 4): SuratJalan
    {
        $lpb = $this->terima($this->gudangBaru());
        $admin = $this->superAdmin();
        $this->actingAs($admin);
        $pelanggan = Pelanggan::create(['kode' => $this->kode('CUST'), 'nama' => 'PT Pembeli', 'termin_hari' => 30, 'is_active' => true]);
        $layanan = app(PenjualanService::class);
        $pesanan = $layanan->buatPesanan([
            'tanggal' => today()->toDateString(),
            'pelanggan_id' => $pelanggan->id,
            'gudang_id' => $lpb->gudang_id,
            'is_ppn' => false,
            'details' => [['bahan_id' => $lpb->details->first()->id_bahan, 'jumlah' => $jumlah, 'harga_satuan' => 100000]],
        ], $admin);
        $suratJalan = $layanan->buatSuratJalan($pesanan, [
            'tanggal' => today()->toDateString(),
            'details' => [['pesanan_penjualan_detail_id' => $pesanan->details->first()->id, 'jumlah' => $jumlah]],
        ], $admin);

        return $layanan->postingSuratJalan($suratJalan, $admin)->load('details');
    }

    private function fakturJual(SuratJalan $suratJalan, ?float $jumlah = null, bool $posting = true): FakturPenjualan
    {
        $akuntan = $this->pengguna(User::ROLE_ACCOUNTING);
        $this->actingAs($akuntan);
        $layanan = app(FakturPenjualanService::class);
        $faktur = $layanan->buatDariSuratJalan($suratJalan, ['tanggal' => today()->toDateString()], $akuntan);
        if ($jumlah !== null) {
            $faktur->details()->first()->update(['jumlah' => $jumlah, 'total_harga' => $jumlah * 100000]);
            $faktur = $layanan->hitungTotal($faktur->load('details'));
        }

        return $posting ? $layanan->posting($faktur, $akuntan) : $faktur;
    }

    private function lunasi(FakturPenjualan $faktur): void
    {
        $this->actingAs($this->superAdmin())->post(route('faktur-penjualan.bayar', $faktur), [
            'tanggal' => today()->toDateString(),
            'coa_kas_bank_id' => BaganAkun::where('is_cash_bank', 1)->where('is_active', 1)->where('is_postable', 1)->value('id'),
            'jumlah' => (float) $faktur->sisa_tagihan,
        ])->assertSessionHasNoErrors();
    }

    private function returJual(SuratJalan $suratJalan, float $jumlah)
    {
        return $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->post(route('surat-jalan.retur', $suratJalan), [
            'tanggal' => today()->toDateString(),
            'alasan' => 'Barang tidak sesuai pesanan',
            'details' => [['surat_jalan_detail_id' => $suratJalan->details->first()->id, 'jumlah' => $jumlah]],
        ]);
    }

    public function test_a2_retur_sebelum_faktur_mengurangi_yang_ditagih(): void
    {
        $suratJalan = $this->pengiriman(3);
        $this->returJual($suratJalan, 1)->assertSessionHasNoErrors();

        $faktur = $this->fakturJual($suratJalan);

        $this->assertEqualsWithDelta(200000, (float) $faktur->grand_total, 0.01);
    }

    public function test_a2_retur_menyesuaikan_faktur_draf(): void
    {
        $suratJalan = $this->pengiriman(3);
        $faktur = $this->fakturJual($suratJalan, posting: false);

        $this->returJual($suratJalan, 1)->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(200000, (float) $faktur->fresh()->grand_total, 0.01);

        $this->returJual($suratJalan, 2)->assertSessionHasNoErrors();
        $this->assertNull(FakturPenjualan::find($faktur->id));
    }

    public function test_a2_retur_faktur_lunas_menjadi_saldo_pelanggan(): void
    {
        $suratJalan = $this->pengiriman(4);
        $lunas = $this->fakturJual($suratJalan, 2);
        $this->lunasi($lunas);
        $this->fakturJual($suratJalan);

        $this->returJual($suratJalan, 1)->assertSessionHasNoErrors();

        $retur = ReturPenjualan::where('surat_jalan_id', $suratJalan->id)->firstOrFail();
        $this->assertSame($lunas->id, (int) $retur->faktur_penjualan_id);
        $this->assertSame([0.0, 100000.0], [(float) $retur->porsi_piutang, (float) $retur->porsi_saldo]);
        $this->assertSame(FakturPenjualan::PAID, $lunas->fresh()->status);
        $this->assertSame(200000.0, (float) $lunas->fresh()->grand_total);
    }

    public function test_a2_pemeriksa_data_lama_hanya_mendaftar_retur_yang_tetap_tertagih(): void
    {
        $benar = $this->pengiriman(3);
        $this->returJual($benar, 1)->assertSessionHasNoErrors();
        $this->lunasi($this->fakturJual($benar));

        $lama = $this->pengiriman(3);
        $this->lunasi($this->fakturJual($lama));
        $retur = ReturPenjualan::create([
            'nomor' => $this->kode('RJL'), 'tanggal' => today()->toDateString(), 'surat_jalan_id' => $lama->id,
            'pelanggan_id' => $lama->pelanggan_id, 'status' => ReturPenjualan::POSTED, 'alasan' => 'Data sebelum perbaikan',
            'dibuat_oleh' => $this->superAdmin()->id,
        ]);
        $retur->details()->create([
            'surat_jalan_detail_id' => $lama->details->first()->id, 'bahan_id' => $lama->details->first()->bahan_id,
            'jumlah' => 1, 'harga_satuan' => 100000, 'total_harga' => 100000, 'hpp' => 10000,
        ]);
        $jumlah = DB::table('wms_retur_penjualan')->count();
        $sah = ReturPenjualan::where('surat_jalan_id', $benar->id)->value('nomor');

        $this->artisan('wms:periksa-retur-lunas')
            ->expectsOutputToContain($retur->nomor)
            ->doesntExpectOutputToContain($sah)
            ->assertSuccessful();

        $this->assertSame($jumlah, DB::table('wms_retur_penjualan')->count());
    }

    public function test_a2_retur_tetap_boleh_untuk_faktur_yang_belum_lunas(): void
    {
        $suratJalan = $this->pengiriman(3);
        $faktur = $this->fakturJual($suratJalan);

        $this->returJual($suratJalan, 1)->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(200000, (float) $faktur->fresh()->grand_total, 0.01);
    }
}
