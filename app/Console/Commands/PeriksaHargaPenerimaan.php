<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PeriksaHargaPenerimaan extends Command
{
    protected $signature = 'wms:periksa-harga-penerimaan';

    protected $description = 'Daftar baris penerimaan yang harganya berbeda dari PO (hanya membaca)';

    public function handle(): int
    {
        $baris = DB::table('wms_penerimaan_barang_detail as d')
            ->join('wms_penerimaan_barang as l', 'l.id_lpb', '=', 'd.id_lpb')
            ->join('wms_pesanan_pembelian as p', 'p.no_po', '=', 'l.no_po')
            ->join('wms_pesanan_pembelian_detail as pd', fn ($join) => $join->on('pd.no_po', '=', 'p.no_po')->on('pd.bahan_id', '=', 'd.id_bahan'))
            ->whereRaw('d.harga <> pd.harga')
            ->whereNotExists(fn ($query) => $query->from('wms_pesanan_pembelian_detail as lain')
                ->whereColumn('lain.no_po', 'p.no_po')
                ->whereColumn('lain.bahan_id', 'd.id_bahan')
                ->whereColumn('lain.harga', 'd.harga'))
            ->orderBy('d.id')
            ->get(['l.id_lpb', 'l.no_po', 'd.id_bahan', 'd.jumlah_barang_diterima as jumlah', 'pd.harga as harga_po', 'd.harga as harga_penerimaan']);

        if ($baris->isEmpty()) {
            $this->info('Tidak ada baris penerimaan yang harganya berbeda dari PO.');

            return self::SUCCESS;
        }

        $this->table(
            ['Penerimaan', 'PO', 'Bahan', 'Jumlah', 'Harga PO', 'Harga penerimaan', 'Selisih nilai'],
            $baris->map(fn ($item) => [
                $item->id_lpb, $item->no_po, $item->id_bahan, (float) $item->jumlah, (float) $item->harga_po, (float) $item->harga_penerimaan,
                round((float) $item->jumlah * ((float) $item->harga_penerimaan - (float) $item->harga_po), 2),
            ])->all()
        );

        return self::SUCCESS;
    }
}
