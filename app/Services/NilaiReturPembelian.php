<?php

namespace App\Services;

use App\Models\FakturPembelian;
use App\Models\NotaDiskonPembelian;
use App\Models\ReturPembelian;
use Illuminate\Support\Facades\DB;

class NilaiReturPembelian
{
    public function hitung(FakturPembelian $faktur, float $pemasok, ?int $kecualiReturId = null): array
    {
        $lain = ReturPembelian::where('invoice_id', $faktur->id)
            ->where('status', ReturPembelian::POSTED)
            ->when($kecualiReturId, fn ($query) => $query->whereKeyNot($kecualiReturId))
            ->lockForUpdate()
            ->get(['id', 'nilai_bersih', 'dpp', 'ppn']);
        $pemasokLain = (float) DB::table('wms_retur_pembelian_detail')
            ->whereIn('retur_pembelian_id', $lain->pluck('id'))
            ->lockForUpdate()
            ->sum(DB::raw('COALESCE(total_pemasok, total_harga)'));
        $diskon = NotaDiskonPembelian::where('faktur_pembelian_id', $faktur->id)
            ->where('status', NotaDiskonPembelian::DISETUJUI)
            ->lockForUpdate()
            ->get(['jenis', 'nilai', 'ppn']);
        $pengganti = $diskon->where('jenis', NotaDiskonPembelian::FP_PENGGANTI);

        $sisaKotor = round((float) $faktur->sub_total - $pemasokLain, 2);
        $rasio = $sisaKotor <= 0 ? 1.0 : min(1.0, $pemasok / $sisaKotor);
        $porsi = fn (float $sisa, int $desimal) => round(max(0, round($sisa, 2)) * $rasio, $desimal);

        $adaPpn = $faktur->jenis_pajak === 'PPN' && (float) $faktur->ppn > 0;
        $bersih = $porsi((float) $faktur->sub_total - (float) $faktur->diskon - (float) $diskon->sum('nilai') - (float) $lain->sum('nilai_bersih'), 2);

        return [
            'total_pemasok' => round($pemasok, 2),
            'porsi_diskon' => round($pemasok - $bersih, 2),
            'nilai_bersih' => $bersih,
            'dpp' => $adaPpn ? $porsi((float) $faktur->dpp_ppn - (float) $pengganti->sum('nilai') - (float) $lain->sum('dpp'), 2) : 0.0,
            'ppn' => $adaPpn ? $porsi((float) $faktur->ppn - (float) $pengganti->sum('ppn') - (float) $lain->sum('ppn'), 0) : 0.0,
        ];
    }
}
