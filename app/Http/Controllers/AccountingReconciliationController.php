<?php

namespace App\Http\Controllers;

use App\Services\PemeriksaanDataService;
use App\Models\PenerimaanBarang;
use App\Models\TransferGudang;
use App\Models\DataPesanan;
use App\Models\FakturPenjualan;
use App\Models\Jurnal;
use App\Models\AccountingReconciliation;
use App\Models\FakturPembelian;
use App\Services\AccountingReconciliationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccountingReconciliationController extends Controller
{
    public function __construct(private AccountingReconciliationService $reconciliation) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', AccountingReconciliation::class);
        $financial = $request->user()->can('viewFinancials', AccountingReconciliation::class);

        $checks = $this->reconciliation->checks(true)->map(fn($check) => [
            ...$check,
            'amount' => $financial ? $check['amount'] : null,
            'expected' => $financial ? $check['expected'] : null,
            'rincian' => $financial ? $check['rincian'] : [],
            'rincian_diharapkan' => $financial ? $check['rincian_diharapkan'] : [],
        ]);

        return view('accounting_reconciliation.index', compact('checks', 'financial'));
    }

    public function show(Request $request, string $check)
    {
        $this->authorize('viewAny', AccountingReconciliation::class);
        abort_unless(in_array($check, ['stock', 'stok_gudang', 'jurnal_dokumen', 'journal', 'invoice', 'grni', 'ap', 'ar', 'saldo_pelanggan', 'transit', 'wip'], true), 404);
        $financial = $request->user()->can('viewFinancials', AccountingReconciliation::class);

        if ($check === 'stock') {
            $rows = DB::table('bahans')->leftJoinSub(
                DB::table('wms_layer_persediaan')->select('bahan_id')
                    ->selectRaw('SUM(remaining_quantity) layer_quantity')
                    ->selectRaw('SUM(remaining_quantity * unit_cost) inventory_value')->groupBy('bahan_id'),
                'layers',
                'layers.bahan_id',
                '=',
                'bahans.id'
            )->select('bahans.id', 'bahans.nama', 'bahans.stok_onhand')
                ->selectRaw('COALESCE(layers.layer_quantity,0) layer_quantity')
                ->selectRaw('COALESCE(bahans.stok_onhand,0)-COALESCE(layers.layer_quantity,0) difference')
                ->selectRaw('COALESCE(layers.inventory_value,0) inventory_value')->orderBy('bahans.nama')->get();
            $perjalanan = DB::table('wms_layer_persediaan')->where('stock_status', 'IN_TRANSIT')
                ->groupBy('bahan_id')->selectRaw('bahan_id, SUM(remaining_quantity) jumlah')->pluck('jumlah', 'bahan_id');
            $rows->each(function ($row) use ($perjalanan) {
                $jumlah = (float) ($perjalanan[$row->id] ?? 0);

                if ($jumlah > 0) {
                    $row->nama .= ' (termasuk ' . rtrim(rtrim(number_format($jumlah, 6, ',', '.'), '0'), ',') . ' dalam perjalanan)';
                }
            });
        } elseif ($check === 'stok_gudang') {
            $rows = DB::query()->fromSub(app(PemeriksaanDataService::class)->stokPerGudang(), 's')
                ->join('bahans', 'bahans.id', '=', 's.bahan_id')
                ->join('gudangs', 'gudangs.id', '=', 's.gudang_id')
                ->whereRaw('ABS(s.saldo - s.lapisan) > 0.000001')
                ->select('bahans.id', 's.saldo as stok_onhand', 's.lapisan as layer_quantity', 's.nilai as inventory_value')
                ->selectRaw("CONCAT(bahans.nama, ' - ', gudangs.nama) nama, s.saldo - s.lapisan difference")
                ->orderBy('bahans.nama')->get();
        } elseif ($check === 'jurnal_dokumen') {
            $rows = app(PemeriksaanDataService::class)->jurnalTanpaDokumen()
                ->select('id', 'no_jurnal', 'tanggal', 'sumber_transaksi', 'status', 'total_debit', 'total_kredit')
                ->selectRaw('total_debit-total_kredit difference')->orderByDesc('tanggal')->get();
        } elseif ($check === 'journal') {
            $rows = Jurnal::query()->select('id', 'no_jurnal', 'tanggal', 'sumber_transaksi', 'status', 'total_debit', 'total_kredit')
                ->selectRaw('total_debit-total_kredit difference')->latest('tanggal')->get();
        } elseif ($check === 'invoice' || $check === 'ap') {
            $rows = DB::table('wms_faktur_pembelian')->where('status', '!=', FakturPembelian::VOID)
                ->where('status', '!=', FakturPembelian::PENDING_APPROVAL)
                ->select('id', 'no_invoice', 'tanggal', 'grand_total', 'total_pembayaran', 'sisa_tagihan', 'status')
                ->selectRaw('sisa_tagihan-GREATEST(grand_total-total_pembayaran,0) difference')->orderByDesc('tanggal')->get();
        } elseif ($check === 'ar') {
            $rows = DB::table('wms_faktur_penjualan')->whereIn('status', [FakturPenjualan::POSTED, FakturPenjualan::PARTIALLY_PAID])
                ->select('id', 'nomor', 'tanggal', 'status', 'sisa_tagihan as nilai')->orderByDesc('tanggal')->get();
        } elseif ($check === 'saldo_pelanggan') {
            $rows = DB::table('wms_uang_muka_pelanggan')->where('sisa', '>', 0)
                ->select('id', 'nomor', 'tanggal', 'status', 'sisa as nilai')->orderByDesc('tanggal')->get();
        } elseif ($check === 'transit') {
            $rows = DB::table('transfer_gudangs as t')
                ->join('detail_transfer_gudangs as d', 'd.transfer_gudang_id', '=', 't.id')
                ->join('alokasi_transfer_gudangs as a', 'a.detail_transfer_gudang_id', '=', 'd.id')
                ->where(fn($query) => $query->where('t.status', TransferGudang::DIKIRIM)->orWhere('d.jumlah_selisih', '>', 0))
                ->select('t.id', 't.nomor_transfer as nomor', 't.tanggal', 't.status')
                ->selectRaw('SUM(CASE WHEN t.status = ? THEN a.total_nilai ELSE a.total_nilai / NULLIF(d.jumlah_dikirim, 0) * d.jumlah_selisih END) nilai', [TransferGudang::DIKIRIM])
                ->groupBy('t.id', 't.nomor_transfer', 't.tanggal', 't.status')->orderByDesc('t.tanggal')->get();
        } elseif ($check === 'wip') {
            $pesanan = DataPesanan::berjalan()->latest('tanggal')->get();
            $saldo = DataPesanan::saldoWipPerId($pesanan);
            $rows = $pesanan->map(fn(DataPesanan $item) => (object) [
                'id' => $item->id,
                'nomor' => $item->nomor,
                'tanggal' => $item->tanggal->toDateString(),
                'status' => $item->status,
                'nilai' => (float) ($saldo[$item->id] ?? 0),
            ]);
        } else {
            $goods = DB::table('wms_penerimaan_barang')->where('wms_penerimaan_barang.status', '!=', PenerimaanBarang::REVERSED)->join('wms_penerimaan_barang_detail', 'wms_penerimaan_barang_detail.id_lpb', '=', 'wms_penerimaan_barang.id_lpb')
                ->leftJoin('wms_faktur_pembelian_penerimaan', 'wms_faktur_pembelian_penerimaan.lpb_id', '=', 'wms_penerimaan_barang.id')
                ->leftJoin('wms_faktur_pembelian', 'wms_faktur_pembelian.id', '=', 'wms_faktur_pembelian_penerimaan.invoice_lpb_id')
                ->where(fn($query) => $query->whereNull('wms_faktur_pembelian_penerimaan.id')
                    ->orWhere('wms_faktur_pembelian.status', FakturPembelian::PENDING_APPROVAL))
                ->select('wms_penerimaan_barang.id', 'wms_penerimaan_barang.id_lpb', 'wms_penerimaan_barang.tanggal', 'wms_penerimaan_barang.no_po')
                ->selectRaw('SUM(GREATEST(wms_penerimaan_barang_detail.jumlah_barang_diterima - wms_penerimaan_barang_detail.jumlah_retur, 0) * wms_penerimaan_barang_detail.harga) amount')
                ->groupBy('wms_penerimaan_barang.id', 'wms_penerimaan_barang.id_lpb', 'wms_penerimaan_barang.tanggal', 'wms_penerimaan_barang.no_po')->get();
            $rows = $goods->sortByDesc('tanggal')->values();
        }

        return view('accounting_reconciliation.show', compact('rows', 'check', 'financial'));
    }
}
