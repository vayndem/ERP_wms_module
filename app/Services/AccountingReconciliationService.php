<?php

namespace App\Services;

use App\Exceptions\AturanBisnis;
use App\Models\AccountingSetting;
use App\Models\DataPesanan;
use App\Models\FakturPembelian;
use App\Models\FakturPenjualan;
use App\Models\PenerimaanBarang;
use App\Models\ReturPembelian;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccountingReconciliationService
{
    public const LABEL_SUMBER = [
        'ASSET_ACQUISITION' => 'Perolehan aset',
        'ASSET_DEPRECIATION' => 'Penyusutan aset',
        'ASSET_DISPOSAL' => 'Pelepasan aset',
        'FAKTUR_PENJUALAN' => 'Faktur penjualan',
        'INVOICE_SUPPLIER' => 'Faktur pembelian dari pemasok',
        'LANDED_COST' => 'Biaya tambahan pembelian',
        'LPB' => 'Penerimaan barang',
        'MANUAL' => 'Jurnal manual',
        'NOTA_RETUR_PEMBELIAN' => 'Nota retur pembelian',
        'NOTA_RETUR_PENJUALAN' => 'Nota retur penjualan',
        'NOTA_DISKON_PEMBELIAN' => 'Nota diskon pembelian',
        'NPK' => 'Pemakaian barang',
        'PAJAK_PENGHASILAN' => 'Pajak penghasilan',
        'PELUNASAN_HUTANG' => 'Pelunasan utang pemasok',
        'PPN_IMPOR' => 'PPN impor',
        'PEMBATALAN_PERINTAH_KERJA' => 'Pembatalan perintah kerja',
        'PENERIMAAN_PEMBAYARAN' => 'Penerimaan pembayaran pelanggan',
        'PERAKITAN_KIT' => 'Perakitan kit',
        'RETUR_PEMBELIAN' => 'Retur pembelian',
        'RETUR_PENJUALAN' => 'Retur penjualan',
        'REVALUASI_KURS' => 'Revaluasi kurs',
        'REVERSAL' => 'Pembalikan jurnal',
        'SERAPAN_PRODUKSI' => 'Serapan biaya produksi',
        'STOCK_OPNAME' => 'Stock opname',
        'SURAT_JALAN' => 'Pengiriman barang (surat jalan)',
        'TRANSFER_GUDANG' => 'Transfer gudang',
        'TRANSFER_GUDANG_KIRIM' => 'Pengiriman transfer gudang',
        'TRANSFER_SELISIH' => 'Selisih transfer gudang',
    ];

    public function __construct(private PemeriksaanDataService $pemeriksaan) {}

    public function checks(bool $rinci = false): Collection
    {
        $stock = DB::table('bahans')
            ->leftJoinSub(
                DB::table('wms_layer_persediaan')->select('bahan_id')
                    ->selectRaw('SUM(remaining_quantity) layer_quantity')
                    ->selectRaw('SUM(remaining_quantity * unit_cost) inventory_value')
                    ->groupBy('bahan_id'),
                'layers',
                'layers.bahan_id',
                '=',
                'bahans.id'
            )
            ->selectRaw('COUNT(*) total_rows')
            ->selectRaw('SUM(CASE WHEN ABS(COALESCE(bahans.stok_onhand,0)-COALESCE(layers.layer_quantity,0)) <= 0.000001 THEN 0 ELSE 1 END) invalid_rows')
            ->selectRaw('SUM(COALESCE(layers.inventory_value,0)) inventory_value')
            ->first();

        $stokGudang = DB::query()->fromSub($this->pemeriksaan->stokPerGudang(), 's')
            ->selectRaw('COUNT(*) total_rows')
            ->selectRaw('SUM(CASE WHEN ABS(saldo - lapisan) <= 0.000001 THEN 0 ELSE 1 END) invalid_rows')
            ->first();

        $jurnalYatim = $this->pemeriksaan->jurnalTanpaDokumen()->count();

        $journal = DB::table('wms_jurnal')->whereIn('status', ['POSTED', 'REVERSED'])
            ->selectRaw('COUNT(*) total_rows')
            ->selectRaw('SUM(CASE WHEN ABS(COALESCE(total_debit,0)-COALESCE(total_kredit,0)) <= 0.01 THEN 0 ELSE 1 END) invalid_rows')
            ->first();

        $invoice = DB::table('wms_faktur_pembelian')->where('status', '!=', FakturPembelian::VOID)
            ->where('status', '!=', FakturPembelian::PENDING_APPROVAL)
            ->selectRaw('COUNT(*) total_rows')
            ->selectRaw('SUM(CASE WHEN ABS(COALESCE(sisa_tagihan,0) - GREATEST(COALESCE(grand_total,0)-COALESCE(total_pembayaran,0),0)) <= 0.01 THEN 0 ELSE 1 END) invalid_rows')
            ->selectRaw('SUM(COALESCE(sisa_tagihan,0)) outstanding')
            ->first();

        $belumDitagih = fn ($query) => $query
            ->leftJoin('wms_faktur_pembelian_penerimaan', 'wms_faktur_pembelian_penerimaan.lpb_id', '=', 'wms_penerimaan_barang.id')
            ->leftJoin('wms_faktur_pembelian', 'wms_faktur_pembelian.id', '=', 'wms_faktur_pembelian_penerimaan.invoice_lpb_id')
            ->where('wms_penerimaan_barang.status', '!=', PenerimaanBarang::REVERSED)
            ->where(fn ($syarat) => $syarat->whereNull('wms_faktur_pembelian_penerimaan.id')
                ->orWhere('wms_faktur_pembelian.status', FakturPembelian::PENDING_APPROVAL));

        $diterima = (float) $belumDitagih(DB::table('wms_penerimaan_barang_detail')
            ->join('wms_penerimaan_barang', 'wms_penerimaan_barang.id_lpb', '=', 'wms_penerimaan_barang_detail.id_lpb'))
            ->sum(DB::raw('wms_penerimaan_barang_detail.jumlah_barang_diterima * wms_penerimaan_barang_detail.harga'));
        $diretur = (float) $belumDitagih(DB::table('wms_retur_pembelian_detail')
            ->join('wms_retur_pembelian', 'wms_retur_pembelian.id', '=', 'wms_retur_pembelian_detail.retur_pembelian_id')
            ->join('wms_penerimaan_barang', 'wms_penerimaan_barang.id', '=', 'wms_retur_pembelian.lpb_id'))
            ->where('wms_retur_pembelian.status', ReturPembelian::POSTED)
            ->whereNull('wms_retur_pembelian.invoice_id')
            ->sum(DB::raw('COALESCE(wms_retur_pembelian_detail.total_pemasok, wms_retur_pembelian_detail.total_harga)'));
        $grniExpected = round($diterima - $diretur, 2);
        $grniAccounts = DB::table('kategori_bahans')->whereNotNull('coa_clearing_lpb_id')
            ->distinct()->pluck('coa_clearing_lpb_id');
        $grniLedger = (float) DB::table('wms_jurnal_detail')->join('wms_jurnal', 'wms_jurnal.id', '=', 'wms_jurnal_detail.jurnal_id')
            ->whereIn('wms_jurnal.status', ['POSTED', 'REVERSED'])->whereIn('wms_jurnal_detail.coa_id', $grniAccounts)
            ->selectRaw('COALESCE(SUM(kredit-debit),0) balance')->value('balance');

        $apLedger = null;
        try {
            $apId = AccountingSetting::accountId(AccountingSetting::HUTANG_USAHA);
            $apLedger = (float) DB::table('wms_jurnal_detail')->join('wms_jurnal', 'wms_jurnal.id', '=', 'wms_jurnal_detail.jurnal_id')
                ->whereIn('wms_jurnal.status', ['POSTED', 'REVERSED'])->where('wms_jurnal_detail.coa_id', $apId)
                ->selectRaw('COALESCE(SUM(kredit-debit),0) balance')->value('balance');
        } catch (AturanBisnis) {
            $apLedger = null;
        }

        $wipLedger = null;
        try {
            $wipId = AccountingSetting::accountId(AccountingSetting::BARANG_DALAM_PROSES);
            $wipLedger = (float) DB::table('wms_jurnal_detail')->join('wms_jurnal', 'wms_jurnal.id', '=', 'wms_jurnal_detail.jurnal_id')
                ->whereIn('wms_jurnal.status', ['POSTED', 'REVERSED'])->where('wms_jurnal_detail.coa_id', $wipId)
                ->selectRaw('COALESCE(SUM(debit-kredit),0) balance')->value('balance');
        } catch (AturanBisnis) {
            $wipLedger = null;
        }

        $akumulasiRevaluasi = round((float) DB::table('wms_revaluasi_kurs')->sum('selisih'), 2);

        $arLedger = null;
        try {
            $arId = AccountingSetting::accountId(AccountingSetting::PIUTANG_USAHA);
            $arLedger = (float) DB::table('wms_jurnal_detail')->join('wms_jurnal', 'wms_jurnal.id', '=', 'wms_jurnal_detail.jurnal_id')
                ->whereIn('wms_jurnal.status', ['POSTED', 'REVERSED'])->where('wms_jurnal_detail.coa_id', $arId)
                ->selectRaw('COALESCE(SUM(debit-kredit),0) balance')->value('balance');
        } catch (AturanBisnis) {
            $arLedger = null;
        }

        $arSubledger = round((float) DB::table('wms_faktur_penjualan')
            ->whereIn('status', [FakturPenjualan::POSTED, FakturPenjualan::PARTIALLY_PAID])
            ->sum('sisa_tagihan'), 2);

        $saldoPelangganLedger = null;
        try {
            $saldoPelangganId = AccountingSetting::accountId(AccountingSetting::UANG_MUKA_PELANGGAN);
            $saldoPelangganLedger = (float) DB::table('wms_jurnal_detail')->join('wms_jurnal', 'wms_jurnal.id', '=', 'wms_jurnal_detail.jurnal_id')
                ->whereIn('wms_jurnal.status', ['POSTED', 'REVERSED'])->where('wms_jurnal_detail.coa_id', $saldoPelangganId)
                ->selectRaw('COALESCE(SUM(kredit-debit),0) balance')->value('balance');
        } catch (AturanBisnis) {
            $saldoPelangganLedger = null;
        }
        $saldoPelangganSubledger = round((float) DB::table('wms_uang_muka_pelanggan')->sum('sisa'), 2);

        $transitLedger = null;
        try {
            $transitId = AccountingSetting::accountId(AccountingSetting::PERSEDIAAN_DALAM_PERJALANAN);
            $transitLedger = (float) DB::table('wms_jurnal_detail')->join('wms_jurnal', 'wms_jurnal.id', '=', 'wms_jurnal_detail.jurnal_id')
                ->whereIn('wms_jurnal.status', ['POSTED', 'REVERSED'])->where('wms_jurnal_detail.coa_id', $transitId)
                ->selectRaw('COALESCE(SUM(debit-kredit),0) balance')->value('balance');
        } catch (AturanBisnis) {
            $transitLedger = null;
        }

        $transitLayer = round((float) DB::table('wms_layer_persediaan')
            ->where('stock_status', 'IN_TRANSIT')
            ->selectRaw('COALESCE(SUM(remaining_quantity * unit_cost),0) nilai')
            ->value('nilai'), 2);

        $transitSelisih = round((float) DB::table('detail_transfer_gudangs as d')
            ->joinSub(
                DB::table('alokasi_transfer_gudangs')->select('detail_transfer_gudang_id')
                    ->selectRaw('SUM(total_nilai) nilai_kirim')
                    ->groupBy('detail_transfer_gudang_id'),
                'a',
                'a.detail_transfer_gudang_id',
                '=',
                'd.id'
            )
            ->where('d.jumlah_selisih', '>', 0)
            ->where('d.jumlah_dikirim', '>', 0)
            ->selectRaw('COALESCE(SUM(a.nilai_kirim / d.jumlah_dikirim * d.jumlah_selisih),0) nilai')
            ->value('nilai'), 2);

        $selisihDibebankan = (float) DB::table('wms_jurnal_detail')->join('wms_jurnal', 'wms_jurnal.id', '=', 'wms_jurnal_detail.jurnal_id')
            ->whereIn('wms_jurnal.status', ['POSTED', 'REVERSED'])->where('wms_jurnal.sumber_transaksi', 'TRANSFER_SELISIH')
            ->sum('wms_jurnal_detail.kredit');

        $transitDiharapkan = round($transitLayer + $transitSelisih - $selisihDibebankan, 2);

        $wipPerintah = DataPesanan::saldoWipBatch(DataPesanan::berjalan()->get());

        $kartu = collect([
            [
                'key' => 'stock',
                'label' => 'Stok on hand vs layer',
                'total' => (int) $stock->total_rows,
                'invalid' => (int) $stock->invalid_rows,
                'amount' => (float) $stock->inventory_value,
                'expected' => null,
            ],
            [
                'key' => 'stok_gudang',
                'label' => 'Stok tiap gudang vs lapisannya',
                'total' => (int) $stokGudang->total_rows,
                'invalid' => (int) $stokGudang->invalid_rows,
                'amount' => null,
                'expected' => null,
            ],
            [
                'key' => 'jurnal_dokumen',
                'label' => 'Jurnal tanpa dokumen sumber',
                'total' => (int) $journal->total_rows,
                'invalid' => $jurnalYatim,
                'amount' => null,
                'expected' => null,
            ],
            [
                'key' => 'journal',
                'label' => 'Keseimbangan jurnal',
                'total' => (int) $journal->total_rows,
                'invalid' => (int) $journal->invalid_rows,
                'amount' => null,
                'expected' => null,
            ],
            [
                'key' => 'invoice',
                'label' => 'Sisa tagihan invoice',
                'total' => (int) $invoice->total_rows,
                'invalid' => (int) $invoice->invalid_rows,
                'amount' => (float) $invoice->outstanding,
                'expected' => null,
            ],
            [
                'key' => 'grni',
                'label' => 'LPB Barang belum ditagih vs saldo GRNI',
                'total' => 1,
                'invalid' => abs($grniExpected - $grniLedger) <= .01 ? 0 : 1,
                'amount' => $grniLedger,
                'expected' => $grniExpected,
            ],
            [
                'key' => 'ap',
                'label' => 'Invoice belum lunas + revaluasi kurs vs hutang supplier',
                'total' => 1,
                'invalid' => $apLedger !== null && abs(((float) $invoice->outstanding + $akumulasiRevaluasi) - $apLedger) <= .01 ? 0 : 1,
                'amount' => $apLedger,
                'expected' => round((float) $invoice->outstanding + $akumulasiRevaluasi, 2),
            ],
            [
                'key' => 'ar',
                'label' => 'Faktur penjualan belum lunas vs piutang usaha',
                'total' => 1,
                'invalid' => $arLedger !== null && abs($arSubledger - $arLedger) <= .01 ? 0 : 1,
                'amount' => $arLedger,
                'expected' => $arSubledger,
            ],
            [
                'key' => 'saldo_pelanggan',
                'label' => 'Saldo pelanggan vs akun uang muka pelanggan',
                'total' => 1,
                'invalid' => $saldoPelangganLedger !== null && abs($saldoPelangganSubledger - $saldoPelangganLedger) <= .01 ? 0 : 1,
                'amount' => $saldoPelangganLedger,
                'expected' => $saldoPelangganSubledger,
            ],
            [
                'key' => 'transit',
                'label' => 'Persediaan dalam perjalanan vs layer in-transit',
                'total' => 1,
                'invalid' => $transitLedger !== null && abs($transitDiharapkan - $transitLedger) <= .01 ? 0 : 1,
                'amount' => $transitLedger,
                'expected' => $transitDiharapkan,
            ],
            [
                'key' => 'wip',
                'label' => 'Barang dalam proses vs perintah kerja berjalan',
                'total' => 1,
                'invalid' => $wipLedger !== null && abs($wipPerintah - $wipLedger) <= .01 ? 0 : 1,
                'amount' => $wipLedger,
                'expected' => $wipPerintah,
            ],
        ]);

        $baris = fn (Collection $nilai) => $nilai
            ->map(fn ($isi, $label) => ['label' => (string) $label, 'nilai' => round((float) $isi, 2)])
            ->filter(fn (array $isi) => abs($isi['nilai']) >= 0.005)
            ->values()
            ->all();

        $buku = function (iterable $akun, bool $kredit = false) use ($baris) {
            $selisih = $kredit ? 'd.kredit - d.debit' : 'd.debit - d.kredit';

            return $baris(DB::table('wms_jurnal_detail as d')->join('wms_jurnal as j', 'j.id', '=', 'd.jurnal_id')
                ->whereIn('j.status', ['POSTED', 'REVERSED'])->whereIn('d.coa_id', collect($akun)->filter()->values())
                ->groupBy('j.sumber_transaksi')
                ->orderBy('j.sumber_transaksi')
                ->selectRaw("j.sumber_transaksi label, SUM({$selisih}) nilai")
                ->pluck('nilai', 'label')
                ->mapWithKeys(fn ($nilai, $sumber) => [self::LABEL_SUMBER[$sumber] ?? Str::headline(Str::lower($sumber)) => $nilai]));
        };

        $akunDari = fn (string $kunci) => AccountingSetting::where('key', $kunci)->pluck('coa_id');

        $rincian = [
            'stock' => [fn () => $baris(DB::table('wms_layer_persediaan as l')
                ->join('bahans as b', 'b.id', '=', 'l.bahan_id')
                ->leftJoin('kategori_bahans as k', 'k.id', '=', 'b.tipe_barang')
                ->groupBy('k.katnama')
                ->orderBy('k.katnama')
                ->selectRaw("COALESCE(k.katnama, 'Tanpa kategori') label, SUM(l.remaining_quantity * l.unit_cost) nilai")
                ->pluck('nilai', 'label')), null],
            'invoice' => [fn () => $baris(DB::table('wms_faktur_pembelian')
                ->whereNotIn('status', [FakturPembelian::VOID, FakturPembelian::PENDING_APPROVAL])
                ->groupBy('status')
                ->selectRaw('status, SUM(sisa_tagihan) nilai')
                ->pluck('nilai', 'status')
                ->mapWithKeys(fn ($nilai, $status) => [(new FakturPembelian(['status' => $status]))->status_pembayaran => $nilai])), null],
            'grni' => [
                fn () => $buku($grniAccounts, true),
                fn () => $baris(collect(['Diterima, belum ditagih' => $diterima, 'Diretur sebelum ditagih' => -$diretur])),
            ],
            'ap' => [
                fn () => $buku($akunDari(AccountingSetting::HUTANG_USAHA), true),
                fn () => $baris(collect(['Sisa faktur belum lunas' => (float) $invoice->outstanding, 'Revaluasi kurs' => $akumulasiRevaluasi])),
            ],
            'ar' => [
                fn () => $buku($akunDari(AccountingSetting::PIUTANG_USAHA)),
                fn () => $baris(DB::table('wms_faktur_penjualan as f')
                    ->join('pelanggans as p', 'p.id', '=', 'f.pelanggan_id')
                    ->whereIn('f.status', [FakturPenjualan::POSTED, FakturPenjualan::PARTIALLY_PAID])
                    ->groupBy('p.id', 'p.nama')
                    ->orderBy('p.nama')
                    ->selectRaw('p.nama label, SUM(f.sisa_tagihan) nilai')
                    ->pluck('nilai', 'label')),
            ],
            'saldo_pelanggan' => [
                fn () => $buku($akunDari(AccountingSetting::UANG_MUKA_PELANGGAN), true),
                fn () => $baris(DB::table('wms_uang_muka_pelanggan as u')
                    ->join('pelanggans as p', 'p.id', '=', 'u.pelanggan_id')
                    ->groupBy('p.id', 'p.nama')
                    ->orderBy('p.nama')
                    ->selectRaw('p.nama label, SUM(u.sisa) nilai')
                    ->pluck('nilai', 'label')),
            ],
            'transit' => [
                fn () => $buku($akunDari(AccountingSetting::PERSEDIAAN_DALAM_PERJALANAN)),
                fn () => $baris(collect([
                    'Lapisan dalam perjalanan' => $transitLayer,
                    'Selisih kiriman yang belum diputus' => $transitSelisih,
                    'Selisih yang sudah dibebankan' => -$selisihDibebankan,
                ])),
            ],
            'wip' => [
                fn () => $buku($akunDari(AccountingSetting::BARANG_DALAM_PROSES)),
                function () use ($baris) {
                    $pesanan = DataPesanan::berjalan()->orderBy('nomor')->get();
                    $saldo = DataPesanan::saldoWipPerId($pesanan);

                    return $baris($pesanan->mapWithKeys(fn (DataPesanan $item) => [$item->nomor => $saldo[$item->id] ?? 0]));
                },
            ],
        ];

        if (!$rinci) {
            return $kartu;
        }

        return $kartu->map(function (array $isi) use ($rincian) {
            [$aktual, $diharapkan] = $rincian[$isi['key']] ?? [null, null];

            return $isi + [
                'rincian' => $isi['amount'] !== null && $aktual ? $aktual() : [],
                'rincian_diharapkan' => $isi['expected'] !== null && $diharapkan ? $diharapkan() : [],
            ];
        });
    }
}
