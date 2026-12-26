<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class PemeriksaanDataService
{
    private const DOKUMEN_JURNAL = [
        'ASSET_ACQUISITION' => ['wms_asets', 'id'],
        'ASSET_DEPRECIATION' => ['wms_penyusutan_asets', 'id'],
        'ASSET_DISPOSAL' => ['wms_pelepasan_asets', 'id'],
        'FAKTUR_PENJUALAN' => ['wms_faktur_penjualan', 'id'],
        'INVOICE_SUPPLIER' => ['wms_faktur_pembelian', 'id'],
        'LANDED_COST' => ['wms_biaya_tambahan', 'id'],
        'LPB' => ['wms_penerimaan_barang', 'id'],
        'NOTA_RETUR_PEMBELIAN' => ['wms_retur_pembelian', 'id'],
        'NOTA_RETUR_PENJUALAN' => ['wms_retur_penjualan', 'id'],
        'NOTA_DISKON_PEMBELIAN' => ['wms_nota_diskon_pembelian', 'id'],
        'NPK' => ['wms_pemakaian_barang', 'id'],
        'PAJAK_PENGHASILAN' => ['wms_perhitungan_pajak_penghasilan', 'id'],
        'PELUNASAN_HUTANG' => ['wms_pembayaran_faktur', 'id'],
        'PPN_IMPOR' => ['wms_ppn_impor', 'id'],
        'PEMBATALAN_PERINTAH_KERJA' => ['wms_data_pesanan', 'id'],
        'PENERIMAAN_PEMBAYARAN' => ['wms_penerimaan_pembayaran', 'id'],
        'PERAKITAN_KIT' => ['wms_perakitan_kit', 'id'],
        'RETUR_PEMBELIAN' => ['wms_retur_pembelian', 'id'],
        'RETUR_PENJUALAN' => ['wms_retur_penjualan', 'id'],
        'REVALUASI_KURS' => ['wms_revaluasi_kurs', 'journal_id', 'id'],
        'REVERSAL' => ['wms_jurnal', 'id'],
        'SERAPAN_PRODUKSI' => ['wms_jam_kerja_produksi', 'id'],
        'STOCK_OPNAME' => ['wms_stock_opname', 'id'],
        'SURAT_JALAN' => ['wms_surat_jalan', 'id'],
        'TRANSFER_GUDANG' => ['transfer_gudangs', 'id'],
        'TRANSFER_GUDANG_KIRIM' => ['transfer_gudangs', 'id'],
        'TRANSFER_SELISIH' => ['transfer_gudangs', 'id'],
    ];

    public function stokPerGudang(): Builder
    {
        $lapisan = DB::table('wms_layer_persediaan')
            ->where('stock_status', '!=', 'IN_TRANSIT')
            ->select('gudang_id', 'bahan_id')
            ->selectRaw('SUM(remaining_quantity) jumlah, SUM(remaining_quantity * unit_cost) nilai')
            ->groupBy('gudang_id', 'bahan_id');

        $saldo = DB::table('stok_gudangs')->select('gudang_id', 'bahan_id')->selectRaw('stok_tersedia saldo, 0 jumlah, 0 nilai');
        $gabungan = DB::query()->fromSub($lapisan, 'l')->select('gudang_id', 'bahan_id')->selectRaw('0 saldo, jumlah, nilai')->unionAll($saldo);

        return DB::query()->fromSub($gabungan, 'g')
            ->select('gudang_id', 'bahan_id')
            ->selectRaw('SUM(saldo) saldo, SUM(jumlah) lapisan, SUM(nilai) nilai')
            ->groupBy('gudang_id', 'bahan_id');
    }

    public function jurnalTanpaDokumen(): Builder
    {
        return DB::table('wms_jurnal')
            ->whereIn('wms_jurnal.status', ['POSTED', 'REVERSED'])
            ->where(function (Builder $semua) {
                foreach (self::DOKUMEN_JURNAL as $sumber => $dokumen) {
                    [$tabel, $kolom] = $dokumen;
                    $kolomJurnal = $dokumen[2] ?? 'reff_id';
                    $semua->orWhere(fn (Builder $satu) => $satu
                        ->where('wms_jurnal.sumber_transaksi', $sumber)
                        ->whereNotExists(fn (Builder $ada) => $ada->select(DB::raw(1))
                            ->from("{$tabel} as dokumen")
                            ->whereColumn("dokumen.{$kolom}", "wms_jurnal.{$kolomJurnal}")));
                }
            });
    }
}
