<?php

namespace Tests\Feature;

use App\Models\AccountingPeriodLock;
use App\Models\AccountingSetting;
use App\Models\FakturPembelian;
use App\Models\Jurnal;
use App\Models\NotaDiskonPembelian;
use App\Models\PenerimaanBarang;
use App\Models\PesananPembelian;
use App\Models\ReturPembelian;
use App\Models\ReturPenjualan;
use App\Models\User;
use App\Services\ExecutiveDashboardService;
use App\Services\LaporanPajakDjpService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\DataGelombang2;
use Tests\TestCase;

class Gelombang2PutaranBlockerTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    public function test_updating_a_draft_cannot_take_over_a_receipt_billed_elsewhere(): void
    {
        $gudang = $this->gudangBaru();
        $pertama = $this->terima($gudang, 10, 100000);
        $kedua = $this->terima($gudang, 10, 100000);
        $supplier = PesananPembelian::where('no_po', $pertama->no_po)->value('supplier_id');
        PesananPembelian::where('no_po', $kedua->no_po)->update(['supplier_id' => $supplier]);
        $this->fakturkan($pertama)->assertCreated();
        $faktur = FakturPembelian::findOrFail($this->fakturkan($kedua)->assertCreated()->json('data.id'));
        PenerimaanBarang::whereKey($pertama->id)->update(['no_invoice' => null]);

        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->putJson(route('faktur-pembelian.update', $faktur->id), [
            'no_invoice' => $faktur->no_invoice,
            'lpb_ids' => [$pertama->id],
            'kode_supplier' => $supplier,
            'tanggal' => today()->toDateString(),
            'is_ppn' => 0,
        ])->assertStatus(422);

        $this->assertSame(1, DB::table('wms_faktur_pembelian_penerimaan')->where('lpb_id', $pertama->id)->count());
    }

    public function test_a_return_note_for_a_locked_return_period_is_journalled_today(): void
    {
        [$lpb, $faktur] = $this->beli();
        $lalu = today()->startOfMonth()->subDays(3);
        $retur = $this->retur($lpb, 4, $lalu->toDateString());
        AccountingPeriodLock::create([
            'period_start' => $lalu->copy()->startOfMonth()->toDateString(),
            'period_end' => $lalu->copy()->endOfMonth()->toDateString(),
            'reason' => 'Tutup buku uji',
            'locked_by' => $this->superAdmin()->id,
            'locked_at' => now(),
        ]);

        $this->nota($retur)->assertOk();

        $this->assertSame(today()->toDateString(), Jurnal::where('sumber_transaksi', 'NOTA_RETUR_PEMBELIAN')->where('reff_id', $retur->id)->firstOrFail()->tanggal->toDateString());
        $this->assertInvarianValid();
    }

    public function test_asset_dates_go_back_to_1900_and_no_further(): void
    {
        $kirim = fn (string $tanggal) => $this->actingAs($this->superAdmin())->postJson(route('aset.store'), ['acquisition_date' => $tanggal, 'depreciation_start_date' => $tanggal]);

        $kirim('1899-12-31')->assertJsonValidationErrors(['acquisition_date', 'depreciation_start_date']);
        $kirim('1900-01-01')->assertJsonMissingValidationErrors(['acquisition_date', 'depreciation_start_date']);
    }

    public function test_a_replacement_tax_invoice_is_refused_when_created_after_a_taxed_return(): void
    {
        [$lpb, $faktur] = $this->beli();
        $this->retur($lpb, 4);

        $this->buatNota($faktur, ['jenis' => 'FP_PENGGANTI', 'no_faktur_pajak_pengganti' => '01102600000000003', 'tanggal_faktur_pajak_pengganti' => today()->toDateString()])
            ->assertStatus(422);
        $this->assertSame(0, NotaDiskonPembelian::where('faktur_pembelian_id', $faktur->id)->count());
    }

    public function test_every_invoice_line_adds_up_after_discounts_returns_and_payments(): void
    {
        [$lpb, $faktur] = $this->beli(['diskon' => 10000, 'ongkir' => 25000]);
        $this->periksaRincian($faktur);
        $nota = $this->setujui($this->buatNota($faktur)->assertCreated()->json('data.id'));
        $this->periksaRincian($faktur);
        $retur = $this->retur($lpb, 4);
        $this->periksaRincian($faktur);
        $this->nota($retur)->assertOk();
        $this->bayar($faktur, 300000)->assertCreated();
        $rincian = $this->periksaRincian($faktur);

        $this->assertSame(100000.0, (float) $rincian['diskon_susulan']);
        $this->assertGreaterThan(0, $rincian['retur']);
        $this->assertSame(300000.0, (float) $rincian['pembayaran']);
    }

    public function test_a_pending_discount_note_shows_what_it_would_change(): void
    {
        [$lpb, $faktur] = $this->beli();
        $this->buatNota($faktur)->assertCreated();

        $nota = $this->detail($faktur)['nota_diskon'][0];

        $this->assertTrue($nota['perkiraan']);
        $this->assertEquals([100000, 0], [$nota['pengaruh_hutang'], $nota['pengaruh_uang_muka']]);
    }

    public function test_only_the_accounting_manager_reverses_an_approved_note_and_everything_returns(): void
    {
        [$lpb, $faktur] = $this->beli();
        $id = $this->setujui($this->buatNota($faktur)->assertCreated()->json('data.id'));
        $this->actingAs($this->superAdmin())->deleteJson(route('faktur-pembelian.destroy', $faktur->id))->assertStatus(422);

        foreach ([User::ROLE_ACCOUNTING, User::ROLE_FINANCE, User::ROLE_WAREHOUSE, User::ROLE_PURCHASING] as $peran) {
            $this->balik($id, ['alasan' => 'Salah setuju nota'], $peran)->assertForbidden();
        }
        $this->balik($id, [])->assertStatus(422)->assertJsonValidationErrors('alasan');
        $this->balik($id, ['alasan' => 'Salah setuju nota'])->assertOk();
        $this->balik($id, ['alasan' => 'Salah setuju nota'])->assertStatus(422);

        $faktur->refresh();
        $this->assertSame([1110000.0, 1110000.0, FakturPembelian::UNPAID], [(float) $faktur->grand_total, (float) $faktur->sisa_tagihan, $faktur->status]);
        $this->assertSame('REVERSED', Jurnal::where('sumber_transaksi', 'NOTA_DISKON_PEMBELIAN')->where('reff_id', $id)->value('status'));
        $this->assertSame('Salah setuju nota', $this->detail($faktur)['nota_diskon'][0]['alasan_batal']);
        $this->assertSame(1, DB::table('wms_log_audit')->where('auditable_type', NotaDiskonPembelian::class)->where('auditable_id', $id)->where('new_values', 'like', '%BATAL%')->count());
        $this->assertInvarianValid();
        $this->actingAs($this->superAdmin())->deleteJson(route('faktur-pembelian.destroy', $faktur->id))->assertOk();
        $this->assertInvarianValid();
    }

    public function test_reversing_a_note_on_a_paid_invoice_voids_its_supplier_advance_unless_used(): void
    {
        [$lpb, $faktur] = $this->beli();
        $this->bayar($faktur, 1110000)->assertCreated();
        $id = $this->setujui($this->buatNota($faktur)->assertCreated()->json('data.id'));
        $uangMuka = (int) NotaDiskonPembelian::findOrFail($id)->payment_id;

        $lain = $this->terima($this->gudangBaru(), 10, 100000);
        PesananPembelian::where('no_po', $lain->no_po)->update(['supplier_id' => $faktur->kode_supplier]);
        $fakturLain = $this->setujuiFaktur($this->fakturkan($lain)->assertCreated()->json('data.id'));
        $pakai = $this->bayar($fakturLain, 1000, ['uang_muka_sumber_payment_id' => $uangMuka, 'uang_muka_dipakai' => 50000])->assertCreated();
        $this->balik($id, ['alasan' => 'Salah setuju nota'])->assertStatus(422);

        DB::table('wms_pembayaran_faktur')->where('invoice_lpb_id', $fakturLain->id)->update(['status' => 'VOID']);
        $this->balik($id, ['alasan' => 'Salah setuju nota'])->assertOk();

        $this->assertSame('VOID', DB::table('wms_pembayaran_faktur')->where('id', $uangMuka)->value('status'));
        $this->assertSame(0.0, (float) $faktur->fresh()->sisa_tagihan);
    }

    public function test_a_note_counted_by_a_later_return_cannot_be_reversed_before_that_return(): void
    {
        [$lpb, $faktur] = $this->beli();
        $id = $this->setujui($this->buatNota($faktur)->assertCreated()->json('data.id'));
        $this->retur($lpb, 4);

        $this->balik($id, ['alasan' => 'Salah setuju nota'])->assertStatus(422);
        $this->assertSame(NotaDiskonPembelian::DISETUJUI, NotaDiskonPembelian::findOrFail($id)->status);
    }

    public function test_a_note_cannot_be_reversed_while_today_is_locked(): void
    {
        [$lpb, $faktur] = $this->beli();
        $id = $this->setujui($this->buatNota($faktur)->assertCreated()->json('data.id'));
        AccountingPeriodLock::create(['period_start' => today()->toDateString(), 'period_end' => today()->toDateString(), 'reason' => 'Tutup buku uji', 'locked_by' => $this->superAdmin()->id, 'locked_at' => now()]);

        $this->balik($id, ['alasan' => 'Salah setuju nota'])->assertStatus(422);
        $this->assertSame(NotaDiskonPembelian::DISETUJUI, NotaDiskonPembelian::findOrFail($id)->status);
    }

    public function test_warehouse_staff_never_receive_money_or_tax_values_on_purchase_returns(): void
    {
        [$lpb, $faktur] = $this->beli(['no_faktur_pajak' => '01002600000000077', 'tanggal_faktur_pajak' => today()->toDateString()]);
        $retur = $this->retur($lpb, 2);
        $gudang = $this->petugasDi(\App\Models\Gudang::findOrFail($lpb->gudang_id));
        $baris = [['lpb_detail_id' => $lpb->details->first()->id, 'jumlah_retur' => 1]];

        $jawaban = [
            $this->actingAs($gudang)->getJson(route('retur-pembelian.show', $retur))->assertOk(),
            $this->actingAs($gudang)->get(route('retur-pembelian.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk(),
            $this->actingAs($gudang)->getJson(route('retur-pembelian.get-lpb-detail', $lpb->id_lpb))->assertOk(),
            $this->actingAs($gudang)->postJson(route('retur-pembelian.pratinjau'), ['lpb_id' => $lpb->id, 'details' => $baris])->assertOk(),
            $this->actingAs($gudang)->postJson(route('retur-pembelian.store'), ['lpb_id' => $lpb->id, 'tanggal' => today()->toDateString(), 'alasan' => 'Barang tidak sesuai pesanan', 'details' => $baris])->assertCreated(),
        ];

        foreach ($jawaban as $urutan => $respons) {
            $data = $respons->json();
            unset($data['queries'], $data['input']);
            preg_match_all('/"([a-zA-Z_]*(harga|total|nilai|ppn|dpp|pajak|tagihan|diskon|hutang|amount)[a-zA-Z_]*)":/', json_encode($data), $cocok);
            $this->assertSame([], array_values(array_diff(array_unique($cocok[1]), ['bisa_lihat_nilai', 'recordsTotal', 'recordsFiltered'])), "jawaban {$urutan}");
        }

        $penuh = $this->actingAs($this->superAdmin())->getJson(route('retur-pembelian.show', $retur))->assertOk()->json('data');
        $this->assertEquals($penuh["nilai_bersih"] + $penuh["ppn_dibukukan"], $penuh["total_pengurang"]);
        $this->assertEquals((float) $penuh['total_nilai'] - $penuh['selisih_persediaan'], $penuh['total_pemasok']);
        $this->assertEquals($penuh['total_pemasok'] - $penuh['porsi_diskon'], $penuh['nilai_bersih']);
        $daftar = $this->actingAs($this->superAdmin())->get(route('retur-pembelian.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data');
        $baris = collect($daftar)->firstWhere('id', $retur->id);
        $this->assertEquals([200000, 200000], [$baris['total_pemasok'], $baris['nilai_bersih']]);
    }

    public function test_warehouse_staff_cannot_open_purchase_tracing_or_return_reversal(): void
    {
        [$lpb] = $this->beli();
        $retur = $this->retur($lpb, 2);
        $gudang = $this->petugasDi(\App\Models\Gudang::findOrFail($lpb->gudang_id));

        foreach (['lacak-pembelian.index', 'lacak-pembelian.pdf', 'lacak-pembelian.excel'] as $rute) {
            $this->actingAs($gudang)->get(route($rute, ['lpb' => $lpb->id_lpb]))->assertForbidden();
        }

        $this->actingAs($gudang)->post(route('wms-control.retur-pembelian.reverse', $retur), ['reason' => 'Retur salah input petugas'])->assertForbidden();
        $this->actingAs($gudang)->get(route('permintaan-persetujuan.index'))->assertForbidden();
        $this->assertSame(ReturPembelian::POSTED, $retur->fresh()->status);
    }

    public function test_the_supplier_chart_shows_net_purchases_paid_or_not(): void
    {
        DB::table('wms_faktur_pembelian')->update(['status' => FakturPembelian::VOID]);
        [$lpb, $faktur] = $this->beli();
        $this->bayar($faktur, 1110000)->assertCreated();
        $this->setujui($this->buatNota($faktur)->assertCreated()->json('data.id'));
        $this->nota($this->retur($lpb, 4))->assertOk();

        $grafik = app(ExecutiveDashboardService::class)->topSuppliers();
        $rincian = $grafik['rincian'][0];

        $this->assertSame(round($rincian['total_faktur'] - $rincian['diskon_susulan'] - $rincian['retur'], 2), $rincian['bersih']);
        $this->assertSame([1110000.0, 100000.0, 404000.0, 606000.0], [$rincian['total_faktur'], $rincian['diskon_susulan'] ?: 0.0, $rincian['retur'], $grafik['data'][0]]);
    }

    public function test_tax_report_cards_and_cross_month_difference_are_explained(): void
    {
        $laporan = app(LaporanPajakDjpService::class);
        $masa = today()->format('Y-m');
        $suratJalan = $this->pengiriman(4, true);
        $fakturJual = $this->fakturJual($suratJalan);
        $fakturJual->update(['no_faktur_pajak' => '01002600000000088', 'tanggal_faktur_pajak' => today()->toDateString()]);
        $this->actingAs($this->superAdmin())->post(route('surat-jalan.retur', $suratJalan), [
            'tanggal' => today()->toDateString(), 'alasan' => 'Barang tidak sesuai pesanan',
            'details' => [['surat_jalan_detail_id' => $suratJalan->details->first()->id, 'jumlah' => 1]],
        ])->assertSessionHasNoErrors();
        $retur = ReturPenjualan::where('surat_jalan_id', $suratJalan->id)->firstOrFail();
        $this->assertEquals($retur->total_retur, $retur->potong_piutang + $retur->jadi_saldo + $retur->belum_dibukukan);
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->postJson(route('retur-penjualan.nota-retur', $retur), [
            'status_nota' => 'DISETUJUI', 'nomor_nota_retur' => $this->kode('NR'), 'tanggal_nota_retur' => today()->addMonthNoOverflow()->toDateString(),
        ])->assertOk();

        $data = $laporan->ringkasan($masa);
        $rekon = $data['rekonsiliasiPpnKeluaran'];

        $this->assertEquals($data['total_ppn'] + $data['total_ppn_retur'], $data['total_ppn_setelah_retur']);
        $this->assertEquals($data['total_dpp'] + $data['total_dpp_retur'], $data['total_dpp_setelah_retur']);
        $this->assertContains($retur->nomor, array_column($rekon['penjelasan'], 'nomor'));
        $this->assertEqualsWithDelta($rekon['selisih'], array_sum(array_column($rekon['penjelasan'], 'selisih')), 0.001);
        $masukan = $data['ppnMasukan'];
        $this->assertEqualsWithDelta($masukan['bisa_dikreditkan'], collect($masukan['rincian']['faktur'])->where('bisa_dikreditkan', true)->sum('ppn'), 0.001);
        $this->assertEqualsWithDelta($masukan['belum_bisa_dikreditkan'], collect($masukan['rincian']['faktur'])->where('bisa_dikreditkan', false)->sum('ppn'), 0.001);
        $this->assertEqualsWithDelta($masukan['retur'], collect($masukan['rincian']['retur'])->sum('ppn'), 0.001);
        $this->assertEqualsWithDelta($masukan['faktur_pengganti'], collect($masukan['rincian']['faktur_pengganti'])->sum('ppn'), 0.001);

        $jual = $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->get(route('faktur-penjualan.show', $fakturJual))->assertOk()->viewData('rincian');
        $this->assertEquals($jual['dpp'] + $jual['ppn'], $jual['total_faktur']);
        $this->assertEquals($jual['total_faktur'] - $jual['retur'], $jual['total_setelah_pengurang']);
        $this->assertEquals($jual['total_setelah_pengurang'] - $jual['pembayaran'], $jual['sisa']);
        $this->assertGreaterThan(0, $jual['retur']);
    }

    public function test_exports_and_the_printed_order_carry_the_same_breakdown(): void
    {
        \Maatwebsite\Excel\Facades\Excel::fake();
        [$lpb, $faktur] = $this->beli();
        $this->setujui($this->buatNota($faktur)->assertCreated()->json('data.id'));
        $this->retur($lpb, 4);

        $this->actingAs($this->superAdmin())->get(route('faktur-pembelian.report.excel', ['search' => $faktur->no_invoice]))->assertOk();
        $this->periksaEkspor('daftar-faktur-pembelian-', function (array $baris) {
            $this->assertEqualsWithDelta($baris['total_faktur'] - $baris['diskon_susulan'] - $baris['retur'], $baris['grand_total'], 0.001);
            $this->assertEqualsWithDelta($baris['grand_total'] - $baris['pembayaran'], $baris['sisa_tagihan'], 0.001);
            $this->assertSame(100000.0, $baris['diskon_susulan']);
        });

        $po = PesananPembelian::where('no_po', $lpb->no_po)->firstOrFail();
        $po->update(['diskon' => 1000, 'ongkir' => 2500, 'total_exclude' => $po->details()->sum('exclude'), 'total_ppn' => $po->details()->sum('ppn'), 'grand_total' => (float) $po->details()->sum('include') + 1500]);
        $this->actingAs($this->superAdmin())->get(route('pembelian.report.excel', ['search' => $po->no_po]))->assertOk();
        $this->periksaEkspor('daftar-pembelian-', fn (array $baris) => $this->assertEqualsWithDelta($baris['total_exclude'] + $baris['total_ppn'] - $baris['diskon'] + $baris['ongkir'], $baris['grand_total'], 0.001));

        $cetak = new \ReflectionMethod(\App\Http\Controllers\PesananPembelianController::class, 'htmlCetak');
        $html = $cetak->invoke(app(\App\Http\Controllers\PesananPembelianController::class), $po->fresh(['supplier', 'gudang', 'details.bahan']));
        $this->assertStringContainsString('-1.000,00', $html);
        $this->assertStringContainsString('2.500,00', $html);
        $this->assertStringContainsString(number_format((float) $po->grand_total, 2, ',', '.'), $html);
    }

    private function periksaEkspor(string $awalan, \Closure $periksa): void
    {
        \Maatwebsite\Excel\Facades\Excel::matchByRegex();
        \Maatwebsite\Excel\Facades\Excel::assertDownloaded('/' . $awalan . '.*\\.xlsx/', function ($ekspor) use ($periksa) {
            $periksa($ekspor->collection()->first());

            return true;
        });
    }

    private function periksaRincian(FakturPembelian $faktur): array
    {
        $r = $this->detail($faktur)['rincian'];

        $this->assertEqualsWithDelta($r['sub_total'] - $r['diskon'] + $r['ppn'] + $r['ppn_impor'] + $r['ongkir'], $r['total_faktur'], 0.001);
        $this->assertEqualsWithDelta($r['total_faktur'] - $r['diskon_susulan'] - $r['retur'], $r['total_setelah_pengurang'], 0.001);
        $this->assertEqualsWithDelta($r['total_setelah_pengurang'] - $r['pembayaran'], $r['sisa'], 0.001);

        return $r;
    }

    private function detail(FakturPembelian $faktur): array
    {
        return $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING_MANAGER))->getJson(route('faktur-pembelian.show', $faktur->id))->assertOk()->json('data');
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

    private function nota(ReturPembelian $retur)
    {
        return $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->postJson(route('retur-pembelian.nota-retur', $retur), [
            'status_nota' => 'DISETUJUI', 'nomor_nota_retur' => $this->kode('NR'), 'tanggal_nota_retur' => today()->toDateString(),
        ]);
    }

    private function buatNota(FakturPembelian $faktur, array $lain = [])
    {
        return $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->postJson(route('faktur-pembelian.nota-diskon', $faktur->id), $lain + [
            'nomor' => $this->kode('NK'), 'tanggal' => today()->toDateString(), 'jenis' => 'TANPA_FP', 'nilai' => 100000,
        ]);
    }

    private function setujui(int $id): int
    {
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING_MANAGER))->postJson(route('nota-diskon-pembelian.setujui', $id))->assertOk();

        return $id;
    }

    private function balik(int $id, array $isi, int $peran = User::ROLE_ACCOUNTING_MANAGER)
    {
        return $this->actingAs($this->pengguna($peran))->postJson(route('nota-diskon-pembelian.balik', $id), $isi);
    }

    private function bayar(FakturPembelian $faktur, float $jumlah, array $lain = [])
    {
        return $this->actingAs($this->pengguna(User::ROLE_FINANCE))->postJson(route('pembayaran-faktur.store'), $lain + [
            'payment_number' => app(\App\Services\DocumentNumberService::class)->financial('PY'),
            'invoice_lpb_id' => $faktur->id,
            'tanggal_pembayaran' => today()->toDateString(),
            'metode_pembayaran' => 'Transfer',
            'coa_kas_bank_id' => $this->kasBank(),
            'jumlah_pembayaran' => $jumlah,
        ]);
    }
}
