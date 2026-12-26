<?php

namespace App\Console\Commands;

use App\Models\FakturPenjualan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PeriksaReturFakturLunas extends Command
{
    protected $signature = 'wms:periksa-retur-lunas';
    protected $description = 'Daftar retur penjualan atas faktur yang sudah lunas (hanya membaca)';

    public function handle(): int
    {
        $baris = DB::table('wms_retur_penjualan as r')
            ->join('wms_retur_penjualan_detail as rd', 'rd.retur_penjualan_id', '=', 'r.id')
            ->join('wms_faktur_penjualan_detail as fd', 'fd.surat_jalan_detail_id', '=', 'rd.surat_jalan_detail_id')
            ->join('wms_faktur_penjualan as f', 'f.id', '=', 'fd.faktur_penjualan_id')
            ->where('f.status', FakturPenjualan::PAID)
            ->whereNull('r.faktur_penjualan_id')
            ->whereRaw(
                '(SELECT COALESCE(SUM(d.jumlah), 0) FROM wms_faktur_penjualan_detail d JOIN wms_faktur_penjualan x ON x.id = d.faktur_penjualan_id'
                . ' WHERE d.surat_jalan_detail_id = rd.surat_jalan_detail_id AND x.status != ?)'
                . ' + (SELECT COALESCE(SUM(z.jumlah), 0) FROM wms_retur_penjualan_detail z JOIN wms_retur_penjualan y ON y.id = z.retur_penjualan_id'
                . ' WHERE z.surat_jalan_detail_id = rd.surat_jalan_detail_id AND y.faktur_penjualan_id IS NULL)'
                . ' > (SELECT s.jumlah FROM wms_surat_jalan_detail s WHERE s.id = rd.surat_jalan_detail_id) + 0.000001',
                [FakturPenjualan::VOID]
            )
            ->groupBy('r.id', 'r.nomor', 'r.tanggal', 'r.total_dpp', 'r.total_ppn', 'f.id', 'f.nomor')
            ->orderBy('r.id')
            ->get(['r.nomor as retur', 'r.tanggal', 'r.total_dpp', 'r.total_ppn', 'f.nomor as faktur']);

        if ($baris->isEmpty()) {
            $this->info('Tidak ada retur penjualan atas faktur lunas.');

            return self::SUCCESS;
        }

        $this->table(
            ['Retur', 'Tanggal', 'Faktur lunas', 'DPP retur', 'PPN retur'],
            $baris->map(fn ($item) => [$item->retur, $item->tanggal, $item->faktur, $item->total_dpp, $item->total_ppn])->all()
        );
        $this->warn("{$baris->count()} baris perlu diperiksa Accounting. Tidak ada data yang diubah.");

        return self::SUCCESS;
    }
}
