<?php

namespace Tests\Feature;

use App\Models\FakturPembelian;
use App\Models\PemakaianBarang;
use App\Models\PenerimaanBarang;
use App\Models\PengaturanBahanGudang;
use App\Models\PesananPembelian;
use App\Models\ReturPembelian;
use App\Models\SaranPengisianUlang;
use App\Models\User;
use App\Services\AccountingReconciliationService;
use App\Services\DashboardService;
use App\Services\InventoryReversalService;
use App\Services\LacakPembelianService;
use App\Services\ReplenishmentService;
use App\Services\SupplierScorecardService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Concerns\DataGelombang2;
use Tests\TestCase;

class Gelombang2UjiUlangTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    private function retur(PenerimaanBarang $lpb, float $jumlah): ReturPembelian
    {
        $id = $this->actingAs($this->superAdmin())->postJson(route('retur-pembelian.store'), [
            'lpb_id' => $lpb->id,
            'tanggal' => today()->toDateString(),
            'alasan' => 'Barang tidak sesuai pesanan',
            'details' => [['lpb_detail_id' => $lpb->details->first()->id, 'jumlah_retur' => $jumlah]],
        ])->assertCreated()->json('data.id');

        return ReturPembelian::findOrFail($id);
    }

    private function balik(ReturPembelian $retur): void
    {
        $this->actingAs($this->superAdmin());
        app(InventoryReversalService::class)->reverseReturPembelian($retur, 'Koreksi salah catat retur', auth()->id());
    }

    public function test_tracing_ignores_reversed_returns_and_reversed_receipts(): void
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 100000);
        $retur = $this->retur($lpb, 4);
        $lacak = fn () => app(LacakPembelianService::class)->telusuri($lpb->fresh());
        $this->assertEquals([400000, 0], [$lacak()['total_retur'], $lacak()['total_tidak_terlacak']]);

        $this->balik($retur);
        $this->assertEquals([0, 1000000, 0], [$lacak()['total_retur'], $lacak()['total_sisa_stok'], $lacak()['total_tidak_terlacak']]);

        app(InventoryReversalService::class)->reverseLpb($lpb->fresh(), 'Koreksi salah catat penerimaan', auth()->id());
        $this->assertEquals([0, 0, 0], [$lacak()['total_nilai_masuk'], $lacak()['total_sisa_stok'], $lacak()['total_tidak_terlacak']]);
    }

    public function test_the_supplier_scorecard_ignores_reversed_returns(): void
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 100000);
        $supplier = PesananPembelian::where('no_po', $lpb->no_po)->value('supplier_id');
        $nilai = fn () => (float) (app(SupplierScorecardService::class)->ringkasan(today()->startOfMonth(), today()->endOfMonth(), 7)['baris']->firstWhere('supplier_id', $supplier)['nilai_retur'] ?? -1);
        $this->retur($lpb, 1);
        $dibalik = $this->retur($lpb->fresh('details'), 3);
        $this->assertSame(400000.0, $nilai());

        $this->balik($dibalik);

        $this->assertSame(100000.0, $nilai());
    }

    public function test_order_line_realisation_counts_fully_received_orders_until_they_are_billed_or_closed(): void
    {
        $progres = fn (int $peran) => collect(app(DashboardService::class)->untuk($this->pengguna($peran))['data']['progress'])->first(fn ($p) => str_starts_with($p['label'], 'Realisasi Baris PO'));
        $peran = [User::ROLE_SUPER_ADMIN, User::ROLE_PURCHASING];
        $awal = array_map($progres, $peran);

        $this->terima($this->gudangBaru(), 10, 100000);
        $this->poBaru();

        foreach ($peran as $i => $satu) {
            $this->assertEquals([$awal[$i]['selesai'] + 1, $awal[$i]['total'] + 2], [$progres($satu)['selesai'], $progres($satu)['total']]);
        }
    }

    public function test_reversed_receipts_and_usages_are_left_out_of_dashboard_and_replenishment(): void
    {
        $gudang = $this->gudangBaru();
        $hitung = fn (int $peran, string $label) => collect(app(DashboardService::class)->untuk($this->pengguna($peran))['data']['tasks'])->firstWhere('label', $label)['count'];
        $belumDitagih = fn () => [$hitung(User::ROLE_SUPER_ADMIN, 'Penerimaan Belum Ditagih'), $hitung(User::ROLE_PURCHASING, 'Penerimaan Barang Belum Ditagih')];
        $awal = $belumDitagih();
        $lpb = $this->terima($gudang, 10, 100000);
        $this->assertSame([$awal[0] + 1, $awal[1] + 1], $belumDitagih());
        $bahan = $lpb->details->first()->id_bahan;

        $this->actingAs($this->superAdmin())->post(route('pemakaian-barang.store'), [
            'tanggal' => today()->toDateString(), 'id_barang' => $bahan, 'id_gudang_asal' => $gudang->id, 'jumlah' => 6, 'status' => 'POSTED',
        ])->assertSessionHasNoErrors();
        PengaturanBahanGudang::create(['gudang_id' => $gudang->id, 'bahan_id' => $bahan, 'stok_minimum' => 1, 'stok_maksimum' => 100, 'stok_pengaman' => 1, 'titik_pemesanan' => 50, 'aktif' => true]);
        $pemakaian = function () use ($gudang, $bahan) {
            app(ReplenishmentService::class)->calculate($gudang->id);

            return (float) SaranPengisianUlang::where('gudang_id', $gudang->id)->where('bahan_id', $bahan)->value('average_daily_usage');
        };
        $this->assertGreaterThan(0, $pemakaian());

        app(InventoryReversalService::class)->reverseNpk(PemakaianBarang::latest('id')->firstOrFail(), 'Koreksi salah catat pemakaian', auth()->id());
        $this->assertSame(0.0, $pemakaian());

        app(InventoryReversalService::class)->reverseLpb($lpb->fresh(), 'Koreksi salah catat penerimaan', auth()->id());
        $this->assertSame($awal, $belumDitagih());
    }

    public function test_reconciliation_cards_name_journal_sources_in_words(): void
    {
        $sumber = array_keys((new \ReflectionClass(\App\Services\PemeriksaanDataService::class))->getConstant('DOKUMEN_JURNAL'));
        $this->assertSame([], array_values(array_diff($sumber, array_keys(AccountingReconciliationService::LABEL_SUMBER))));

        $this->terima($this->gudangBaru(), 10, 100000);
        $label = app(AccountingReconciliationService::class)->checks(true)->flatMap(fn ($c) => array_merge($c['rincian'], $c['rincian_diharapkan']))->pluck('label');

        $this->assertContains('Penerimaan barang', $label);
        $this->assertSame([], $label->filter(fn ($l) => preg_match('/^[A-Z]+(_[A-Z]+)+$|^(LPB|NPK)$/', (string) $l))->values()->all());
    }

    public function test_list_exports_write_dates_without_a_time(): void
    {
        Excel::fake();
        Excel::matchByRegex();
        $this->terima($this->gudangBaru(), 10, 100000);

        foreach (['pembelian' => 'daftar-pembelian', 'penerimaan-barang' => 'daftar-lpb', 'pemakaian-barang' => 'daftar-npk', 'jurnal' => 'daftar-jurnal'] as $rute => $berkas) {
            $this->actingAs($this->superAdmin())->get(route("{$rute}.report.excel"))->assertOk();
            Excel::assertDownloaded("/{$berkas}-.*\.xlsx/", function ($ekspor) {
                $tanggal = $ekspor->collection()->pluck('tanggal');
                $this->assertNotEmpty($tanggal->all());
                $this->assertSame([], $tanggal->reject(fn ($t) => preg_match('/^(\d{2}-\d{2}-\d{4}|-)$/', (string) $t))->values()->all());

                return true;
            });
        }
    }

    public function test_order_and_invoice_search_finds_the_status_and_amount_on_screen(): void
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 123457);
        $faktur = $this->setujuiFaktur($this->fakturkan($lpb->fresh())->assertCreated()->json('data.id'));
        DB::table('wms_pesanan_pembelian')->where('no_po', $lpb->no_po)->update(['grand_total' => 1234570]);
        $cari = function (string $rute, array $kolom, string $kata) {
            $parameter = ['draw' => 1, 'start' => 0, 'length' => -1, 'search' => ['value' => $kata, 'regex' => false]];
            foreach ($kolom as $i => $nama) {
                $parameter['columns'][$i] = ['data' => $nama, 'name' => '', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => false]];
            }

            return $this->actingAs($this->superAdmin())->getJson(route($rute, $parameter), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data');
        };
        $po = fn (string $kata) => collect($cari('pembelian.index', ['no_po', 'tanggal', 'nama', 'grand_total', 'status'], $kata))->pluck('no_po');
        $invoice = fn (string $kata) => collect($cari('faktur-pembelian.index', ['no_invoice', 'tanggal', 'supplier_nama', 'grand_total', 'sisa_tagihan', 'status_pembayaran'], $kata))->pluck('no_invoice');

        $this->assertContains($lpb->no_po, $po('1.234.570'));
        $this->assertContains($lpb->no_po, $po('Selesai'));
        $this->assertNotContains($lpb->no_po, $po('Diterima Sebagian'));
        $this->assertContains($faktur->no_invoice, $invoice('1.234.570'));
        $this->assertContains($faktur->no_invoice, $invoice('Belum'));
    }
}
