<?php

namespace Tests\Feature;

use App\Models\Bahan;
use App\Models\FakturPembelian;
use App\Models\KategoriBahan;
use App\Models\NotaDiskonPembelian;
use App\Models\PenerimaanBarang;
use App\Models\PesananPembelian;
use App\Models\PpnImpor;
use App\Models\ReturPembelian;
use App\Models\User;
use App\Services\AccountingReconciliationService;
use App\Services\ExecutiveDashboardService;
use App\Services\LaporanPajakDjpService;
use App\Services\PlafonKreditService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\DataGelombang2;
use App\Models\PemakaianBarang;
use App\Models\PermintaanPersetujuan;
use App\Services\PersetujuanOperasiService;
use Tests\TestCase;

class Gelombang2TemuanGabunganTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    public function test_the_printed_order_lists_line_amounts_before_tax_that_add_up_to_the_tax_base(): void
    {
        $po = $this->poBaru(['ppn' => 11, 'total_exclude' => 300000, 'total_ppn' => 33000, 'grand_total' => 333000], 3);
        $po->details()->update(['harga' => 100000, 'exclude' => 300000, 'ppn' => 33000, 'include' => 333000]);
        $cetak = new \ReflectionMethod(\App\Http\Controllers\PesananPembelianController::class, 'htmlCetak');
        $html = $cetak->invoke(app(\App\Http\Controllers\PesananPembelianController::class), $po->fresh(['supplier', 'gudang', 'details.bahan']));

        $this->assertMatchesRegularExpression('/100\.000,00<\/td><td[^>]*>300\.000,00<\/td>/', $html);
        $this->assertStringContainsString('Subtotal (Rp)', $html);
        $this->assertSame(3, $this->actingAs($this->superAdmin())->getJson(route('pembelian.show', $po->no_po))->assertOk()->json('data.details.0.jumlah'));
    }

    public function test_the_inventory_trend_ignores_expense_and_work_in_progress_accounts(): void
    {
        $sebelum = last(app(ExecutiveDashboardService::class)->inventoryValueTrend()['data']);
        $beban = KategoriBahan::join('wms_bagan_akun as a', 'a.id', '=', 'kategori_bahans.coa_persediaan_id')->where('a.kategori_akun', 'BEBAN')->value('a.id');
        $this->assertNotNull($beban);
        $jurnal = $this->jurnalBaru('POSTED');
        $jurnal->details()->delete();
        $jurnal->details()->createMany([
            ['coa_id' => $beban, 'debit' => 500000, 'kredit' => 0],
            ['coa_id' => $this->kasBank(), 'debit' => 0, 'kredit' => 500000],
        ]);

        $this->assertEqualsWithDelta($sebelum, last(app(ExecutiveDashboardService::class)->inventoryValueTrend()['data']), 0.001);
    }

    public function test_return_notes_on_unnumbered_invoices_and_reversals_appear_in_input_vat(): void
    {
        [$lpb, $faktur] = $this->beli();
        $masa = now()->format('Y-m');
        $awal = app(LaporanPajakDjpService::class)->ppnMasukan($masa);
        $retur = $this->retur($lpb, 4);
        $this->nota($retur)->assertOk();
        $sesudah = app(LaporanPajakDjpService::class)->ppnMasukan($masa);
        $ppn = (float) $retur->fresh()->ppn;

        $this->assertGreaterThan(0, $ppn);
        $this->assertEqualsWithDelta($awal['total_masukan'] - $ppn, $sesudah['total_masukan'], 0.001);
        $this->assertEqualsWithDelta($awal['retur_belum_bernomor'] - $ppn, $sesudah['retur_belum_bernomor'], 0.001);
        $this->assertContains($retur->no_retur, array_column($sesudah['rincian']['retur'], 'nomor'));
        $this->assertSame($faktur->no_invoice, last($sesudah['rincian']['retur'])['nomor_faktur']);

        $this->ajukanBalik($retur, [])->assertSessionHasErrors('konfirmasi_nota_dibatalkan');
        $this->ajukanBalik($retur, ['konfirmasi_nota_dibatalkan' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING_MANAGER))
            ->post(route('permintaan-persetujuan.approve', \App\Models\PermintaanPersetujuan::latest('id')->firstOrFail()))
            ->assertSessionHasNoErrors();
        $dibalik = app(LaporanPajakDjpService::class)->ppnMasukan($masa);
        $baris = collect($dibalik['rincian']['retur'])->where('nomor', $retur->no_retur)->values();

        $this->assertCount(2, $baris);
        $this->assertEqualsWithDelta(0, $baris->sum('ppn'), 0.001);
        $this->assertStringStartsWith('Dibalik ', $baris[1]['keterangan']);
        $this->assertNull($dibalik['peringatan']);
        $this->assertEqualsWithDelta($awal['total_masukan'], $dibalik['total_masukan'], 0.001);
    }

    public function test_a_reversal_in_a_later_month_is_reported_as_a_timing_difference(): void
    {
        [$lpb] = $this->beli(['tanggal' => today()->startOfMonth()->subDays(3)->toDateString()]);
        $lalu = today()->startOfMonth()->subDays(2)->toDateString();
        $retur = $this->retur($lpb, 4, $lalu);
        $this->nota($retur, $lalu)->assertOk();
        $this->ajukanBalik($retur, ['konfirmasi_nota_dibatalkan' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING_MANAGER))
            ->post(route('permintaan-persetujuan.approve', \App\Models\PermintaanPersetujuan::latest('id')->firstOrFail()))
            ->assertSessionHasNoErrors();
        $ppn = (float) $retur->fresh()->ppn;

        foreach ([substr($lalu, 0, 7) => -$ppn, now()->format('Y-m') => $ppn] as $masa => $nilai) {
            $hasil = app(LaporanPajakDjpService::class)->ppnMasukan($masa);
            $baris = collect($hasil['beda_waktu'])->firstWhere('nomor', $retur->no_retur);
            $this->assertEqualsWithDelta($nilai, $baris['ppn'], 0.001, $masa);
            $this->assertNotNull($hasil['peringatan']);
        }
    }

    public function test_invoice_details_list_every_return_behind_the_deduction(): void
    {
        [$lpb, $faktur] = $this->beli();
        $this->retur($lpb, 2);
        $this->retur($lpb->fresh('details'), 1);
        $data = $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->getJson(route('faktur-pembelian.show', $faktur->id))->assertOk()->json('data');

        $this->assertCount(2, $data['daftar_retur']);
        $this->assertEqualsWithDelta($data['rincian']['retur'], array_sum(array_column($data['daftar_retur'], 'pengurang_hutang')), 0.001);
        $this->assertEqualsWithDelta($data['rincian']['uang_muka_dari_retur'], array_sum(array_column($data['daftar_retur'], 'jadi_uang_muka')), 0.001);
    }

    public function test_the_export_carries_the_breakdown_and_dates_without_time(): void
    {
        \Maatwebsite\Excel\Facades\Excel::fake();
        \Maatwebsite\Excel\Facades\Excel::matchByRegex();
        [, $faktur] = $this->beli(['diskon' => 10000, 'ongkir' => 25000]);
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->get(route('faktur-pembelian.report.excel'))->assertOk();

        \Maatwebsite\Excel\Facades\Excel::assertDownloaded('/daftar-faktur-pembelian-.*\.xlsx/', function ($ekspor) use ($faktur) {
            $baris = $ekspor->collection()->firstWhere('no_invoice', $faktur->no_invoice);
            $this->assertMatchesRegularExpression('/^\d{2}-\d{2}-\d{4}$/', $baris['tanggal']);
            $this->assertEqualsWithDelta($baris['sub_total'] - $baris['diskon'] + $baris['ppn'] + $baris['ppn_impor'] + $baris['ongkir'], $baris['total_faktur'], 0.001);
            $this->assertContains('Retur Jadi Uang Muka', $ekspor->headings());

            return true;
        });
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->get(route('faktur-pembelian.report.pdf'))->assertOk();
    }

    public function test_deleting_a_discount_note_advance_names_the_note(): void
    {
        [, $faktur] = $this->beli();
        $this->bayar($faktur, (float) $faktur->grand_total)->assertCreated();
        $nomor = $this->kode('NK');
        $id = $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->postJson(route('faktur-pembelian.nota-diskon', $faktur->id), [
            'nomor' => $nomor, 'tanggal' => today()->toDateString(), 'jenis' => 'TANPA_FP', 'nilai' => 100000,
        ])->assertCreated()->json('data.id');
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING_MANAGER))->postJson(route('nota-diskon-pembelian.setujui', $id))->assertOk();

        $pesan = $this->actingAs($this->pengguna(User::ROLE_FINANCE))
            ->deleteJson(route('pembayaran-faktur.destroy', NotaDiskonPembelian::findOrFail($id)->payment_id))
            ->assertStatus(422)->json('message');

        $this->assertStringContainsString("nota diskon pemasok {$nomor}", $pesan);
    }

    public function test_reconciliation_cards_and_customer_balances_add_up(): void
    {
        $this->beli();

        foreach (app(AccountingReconciliationService::class)->checks(true) as $kartu) {
            foreach (['amount' => 'rincian', 'expected' => 'rincian_diharapkan'] as $angka => $rincian) {
                if ($kartu[$angka] !== null) {
                    $this->assertEqualsWithDelta($kartu[$angka], array_sum(array_column($kartu[$rincian], 'nilai')), 0.05, "{$kartu['key']} {$angka}");
                }
            }
        }

        $halaman = $this->actingAs($this->superAdmin())->get(route('pelanggan.index'))->assertOk();
        $this->assertEqualsWithDelta((float) DB::table('wms_uang_muka_pelanggan')->sum('sisa'), $halaman->viewData('totalSaldoPelanggan'), 0.001);
    }

    public function test_input_vat_on_imports_is_recorded_apart_from_the_supplier_debt(): void
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 100000);
        $this->fakturkan($lpb, ['ppn_impor' => 50000])->assertStatus(422)->assertJsonValidationErrors('ppn_impor');
        $faktur = $this->setujuiFaktur($this->fakturkan($lpb, ['is_ppn' => 0])->assertCreated()->json('data.id'));
        $hutang = (float) $faktur->sisa_tagihan;
        $isi = ['tanggal' => today()->toDateString(), 'nomor_pib' => $this->kode('PIB'), 'jumlah' => 110000, 'coa_kas_bank_id' => $this->kasBank()];
        $masa = now()->format('Y-m');
        $awal = app(LaporanPajakDjpService::class)->ppnMasukan($masa)['impor'];

        $this->actingAs($this->pengguna(User::ROLE_PURCHASING))->postJson(route('faktur-pembelian.ppn-impor', $faktur), $isi)->assertForbidden();
        $this->actingAs($this->pengguna(User::ROLE_FINANCE))->postJson(route('faktur-pembelian.ppn-impor', $faktur), ['jumlah' => 0] + $isi)->assertStatus(422);
        $id = $this->actingAs($this->pengguna(User::ROLE_FINANCE))->postJson(route('faktur-pembelian.ppn-impor', $faktur), $isi)->assertCreated()->json('data.id');
        $this->actingAs($this->pengguna(User::ROLE_FINANCE))->postJson(route('faktur-pembelian.ppn-impor', $faktur), $isi)->assertStatus(422);

        $this->assertEqualsWithDelta($hutang, (float) $faktur->fresh()->sisa_tagihan, 0.001);
        $baris = $this->barisJurnal('PPN_IMPOR', $id);
        $this->assertNotEmpty($baris);
        $this->assertEqualsWithDelta($awal + 110000, app(LaporanPajakDjpService::class)->ppnMasukan($masa)['impor'], 0.001);
        $this->assertInvarianValid();
        $this->actingAs($this->superAdmin())->deleteJson(route('faktur-pembelian.destroy', $faktur->id))->assertStatus(422);

        $this->actingAs($this->pengguna(User::ROLE_FINANCE))->postJson(route('faktur-pembelian.ppn-impor.batal', $id), ['alasan' => 'x'])->assertStatus(422);
        $this->actingAs($this->pengguna(User::ROLE_FINANCE))->postJson(route('faktur-pembelian.ppn-impor.batal', $id), ['alasan' => 'Salah nomor PIB'])->assertOk();
        $this->assertSame(PpnImpor::BATAL, PpnImpor::findOrFail($id)->status);
        $this->assertEqualsWithDelta($awal, app(LaporanPajakDjpService::class)->ppnMasukan($masa)['impor'], 0.001);
        $this->assertInvarianValid();
    }

    public function test_the_credit_limit_counts_tax_the_same_at_every_stage(): void
    {
        $pelanggan = $this->pelangganBaru();
        $layanan = app(PlafonKreditService::class);
        $suratJalan = $this->pengiriman(4, true, 36000, $pelanggan);
        $terkirim = $layanan->eksposur($pelanggan);
        $this->assertEqualsWithDelta(159840, $terkirim['total'], 0.001);
        $this->assertEqualsWithDelta(159840, $terkirim['terkirim_belum_faktur'], 0.001);

        $this->fakturJual($suratJalan);
        $this->assertEqualsWithDelta(159840, $layanan->eksposur($pelanggan)['total'], 0.001);

        $pelanggan->update(['plafon_kredit' => 100000]);
        $this->artisan('wms:periksa-plafon')->expectsOutputToContain($pelanggan->nama)->assertSuccessful();
    }

    public function test_purchase_order_status_follows_receipts_invoices_and_reversal(): void
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 100000);
        $status = fn () => PesananPembelian::where('no_po', $lpb->no_po)->denganStatusPo()->first()->status_po;
        $this->assertSame('DITERIMA', $status());

        PesananPembelian::where('no_po', $lpb->no_po)->first()->details()->update(['jumlah' => 20]);
        $this->assertSame('SEBAGIAN', $status());
        PesananPembelian::where('no_po', $lpb->no_po)->first()->details()->update(['jumlah' => 10]);

        $faktur = $this->setujuiFaktur($this->fakturkan($lpb)->assertCreated()->json('data.id'));
        $this->assertSame('SELESAI', $status());
        $this->actingAs($this->superAdmin())->deleteJson(route('faktur-pembelian.destroy', $faktur->id))->assertOk();
        $this->assertSame('DITERIMA', $status());

        app(\App\Services\InventoryReversalService::class)->reverseLpb($lpb->fresh(), 'Koreksi integration test LPB', $this->superAdmin()->id);
        $this->assertSame('TERBUKA', $status());

        $semua = PesananPembelian::count();
        $jumlah = collect(array_keys(PesananPembelian::STATUS_PO))->sum(fn ($kode) => PesananPembelian::berstatusPo($kode)->count());
        $this->assertSame($semua, $jumlah);

        $daftar = $this->actingAs($this->superAdmin())
            ->getJson(route('pembelian.index', ['status_po' => 'TERBUKA_SEMUA', 'length' => -1]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $this->assertSame(PesananPembelian::berstatusPo('TERBUKA_SEMUA')->count(), $daftar->json('recordsTotal'));
        $this->assertContains($daftar->json('data.0.status_po_label'), ['Terbuka', 'Diterima Sebagian']);
    }

    public function test_a_return_whose_reversal_awaits_approval_is_marked_and_cannot_be_requested_twice(): void
    {
        [$lpb] = $this->beli();
        $retur = $this->retur($lpb, 2);
        $baris = fn () => collect($this->actingAs($this->superAdmin())
            ->getJson(route('retur-pembelian.index', ['length' => -1]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->json('data'))->firstWhere('no_retur', $retur->no_retur);
        $this->assertSame([true, false], [$baris()['can_balik'], $baris()['menunggu_pembalikan']]);

        $this->ajukanBalik($retur, [])->assertSessionHasNoErrors();
        $this->assertSame([false, true], [$baris()['can_balik'], $baris()['menunggu_pembalikan']]);
        $this->ajukanBalik($retur, [])->assertSessionHasErrors('persetujuan');
        $permintaan = PermintaanPersetujuan::where('sub_jenis', PersetujuanOperasiService::REVERSE_RETUR)->where('referensi_id', $retur->id)->get();
        $this->assertCount(1, $permintaan);

        app(PersetujuanOperasiService::class)->tolak($permintaan->first(), $this->superAdmin());
        $this->assertSame([true, false], [$baris()['can_balik'], $baris()['menunggu_pembalikan']]);
    }

    public function test_receipts_and_usages_waiting_for_reversal_are_marked_and_cannot_be_requested_twice(): void
    {
        $lpb = $this->terima($this->gudangBaru());
        $npk = PemakaianBarang::where('status', PemakaianBarang::POSTED)->latest()->firstOrFail();
        $akuntan = $this->pengguna(User::ROLE_ACCOUNTING);
        $tanda = function () use ($akuntan, $lpb, $npk) {
            $halaman = $this->actingAs($akuntan)->get(route('wms-control.index'))->assertOk();

            return [
                $halaman->viewData('reversibleLpbs')->firstWhere('id', $lpb->id)->menunggu_pembalikan,
                $halaman->viewData('reversibleNpks')->firstWhere('id', $npk->id)->menunggu_pembalikan,
            ];
        };
        $ajukan = fn (string $rute, $dokumen) => $this->actingAs($akuntan)->post(route($rute, $dokumen), ['reason' => 'Koreksi pencatatan dokumen uji']);
        $this->assertSame([false, false], $tanda());

        foreach ([['wms-control.penerimaan-barang.reverse', $lpb], ['wms-control.pemakaian-barang.reverse', $npk]] as [$rute, $dokumen]) {
            $ajukan($rute, $dokumen)->assertSessionHasNoErrors();
            $ajukan($rute, $dokumen)->assertSessionHasErrors('persetujuan');
            $this->assertSame(1, PermintaanPersetujuan::pending()->where('referensi_type', $dokumen->getMorphClass())->where('referensi_id', $dokumen->id)->count());
        }

        $this->assertSame([true, true], $tanda());
    }

    public function test_a_sales_return_with_several_lines_restores_every_line(): void
    {
        $gudang = $this->gudangBaru();
        $pertama = $this->terima($gudang, 10, 100000);
        $kedua = $this->terima($gudang, 10, 50000);
        $admin = $this->superAdmin();
        $this->actingAs($admin);
        $layanan = app(\App\Services\PenjualanService::class);
        $pesanan = $layanan->buatPesanan([
            'tanggal' => today()->toDateString(), 'pelanggan_id' => $this->pelangganBaru()->id, 'gudang_id' => $gudang->id, 'is_ppn' => 0,
            'details' => collect([$pertama, $kedua])->map(fn ($lpb) => ['bahan_id' => $lpb->details->first()->id_bahan, 'jumlah' => 6, 'harga_satuan' => 150000])->all(),
        ], $admin);
        $suratJalan = $layanan->postingSuratJalan($layanan->buatSuratJalan($pesanan, [
            'tanggal' => today()->toDateString(),
            'details' => $pesanan->details->map(fn ($d) => ['pesanan_penjualan_detail_id' => $d->id, 'jumlah' => 6])->all(),
        ], $admin), $admin)->load('details');
        $stok = fn () => $suratJalan->details->map(fn ($d) => (float) \App\Models\StokGudang::where('gudang_id', $gudang->id)->where('bahan_id', $d->bahan_id)->value('stok_tersedia'))->all();
        $retur = fn (int $jumlah) => $this->post(route('surat-jalan.retur', $suratJalan), [
            'tanggal' => today()->toDateString(), 'alasan' => 'Barang dikembalikan pelanggan',
            'details' => $suratJalan->details->map(fn ($d) => ['surat_jalan_detail_id' => $d->id, 'jumlah' => $jumlah])->all(),
        ]);
        $this->assertSame([4.0, 4.0], $stok());

        $retur(2)->assertSessionHasNoErrors()->assertRedirect();
        $retur(1)->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame([7.0, 7.0], $stok());
        $this->assertSame(4, \App\Models\LayerPersediaan::where('source_type', 'RETUR_PENJUALAN_DETAIL')->where('gudang_id', $gudang->id)->count());
        $this->assertInvarianValid();
    }

    private function beli(array $lain = []): array
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 100000);
        $faktur = $this->setujuiFaktur($this->fakturkan($lpb, $lain + ['is_ppn' => 1])->assertCreated()->json('data.id'));

        return [$lpb->fresh('details'), $faktur];
    }

    private function retur(PenerimaanBarang $lpb, float $jumlah, ?string $tanggal = null): ReturPembelian
    {
        $id = $this->actingAs($this->superAdmin())->postJson(route('retur-pembelian.store'), [
            'lpb_id' => $lpb->id,
            'tanggal' => $tanggal ?? today()->toDateString(),
            'alasan' => 'Barang tidak sesuai pesanan',
            'details' => [['lpb_detail_id' => $lpb->details->first()->id, 'jumlah_retur' => $jumlah]],
        ])->assertCreated()->json('data.id');

        return ReturPembelian::findOrFail($id);
    }

    private function nota(ReturPembelian $retur, ?string $tanggal = null)
    {
        return $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->postJson(route('retur-pembelian.nota-retur', $retur), [
            'status_nota' => 'DISETUJUI', 'nomor_nota_retur' => $this->kode('NR'), 'tanggal_nota_retur' => $tanggal ?? today()->toDateString(),
        ]);
    }

    private function ajukanBalik(ReturPembelian $retur, array $lain)
    {
        return $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))
            ->post(route('wms-control.retur-pembelian.reverse', $retur), $lain + ['reason' => 'Salah catat retur uji']);
    }

    private function bayar(FakturPembelian $faktur, float $jumlah)
    {
        return $this->actingAs($this->pengguna(User::ROLE_FINANCE))->postJson(route('pembayaran-faktur.store'), [
            'payment_number' => app(\App\Services\DocumentNumberService::class)->financial('PY'),
            'invoice_lpb_id' => $faktur->id,
            'tanggal_pembayaran' => today()->toDateString(),
            'metode_pembayaran' => 'Transfer',
            'coa_kas_bank_id' => $this->kasBank(),
            'jumlah_pembayaran' => $jumlah,
        ]);
    }
}
