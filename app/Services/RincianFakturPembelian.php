<?php

namespace App\Services;

use App\Models\FakturPembelian;
use App\Models\NotaDiskonPembelian;
use App\Models\PembayaranFaktur;
use App\Models\ReturPembelian;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RincianFakturPembelian
{
    public function daftarRetur(FakturPembelian $faktur): array
    {
        $retur = ReturPembelian::where('invoice_id', $faktur->id)->where('status', ReturPembelian::POSTED)->orderBy('tanggal')->orderBy('id')->get();
        $uangMuka = PembayaranFaktur::whereIn('id', $retur->pluck('advance_payment_id')->merge($retur->pluck('ppn_advance_payment_id'))->filter())
            ->where('status', PembayaranFaktur::POSTED)
            ->pluck('kelebihan_pembayaran', 'id');

        return $retur->map(fn (ReturPembelian $item) => [
            'nomor' => $item->no_retur,
            'tanggal' => $item->tanggal?->toDateString(),
            'dpp' => round((float) $item->dpp, 2),
            'ppn' => round((float) $item->ppn, 2),
            'pengurang_hutang' => round((float) $item->hutang_reduction, 2),
            'jadi_uang_muka' => round((float) ($uangMuka[$item->advance_payment_id] ?? 0) + (float) ($uangMuka[$item->ppn_advance_payment_id] ?? 0), 2),
            'status_nota' => $item->status_nota,
        ])->all();
    }

    public function untuk(Collection $faktur): Collection
    {
        $ids = $faktur->pluck('id');
        $nota = NotaDiskonPembelian::whereIn('faktur_pembelian_id', $ids)
            ->where('status', NotaDiskonPembelian::DISETUJUI)
            ->groupBy('faktur_pembelian_id')
            ->selectRaw('faktur_pembelian_id id, SUM(porsi_hutang) hutang, SUM(porsi_uang_muka) uang_muka, SUM(nilai + ppn) penuh')
            ->toBase()->get()->keyBy('id');
        $retur = ReturPembelian::whereIn('invoice_id', $ids)
            ->where('status', ReturPembelian::POSTED)
            ->groupBy('invoice_id')
            ->selectRaw('invoice_id id, SUM(hutang_reduction) hutang')
            ->toBase()->get()->keyBy('id');
        $uangMukaRetur = DB::table('wms_retur_pembelian as r')
            ->join('wms_pembayaran_faktur as p', fn ($join) => $join->on('p.id', '=', 'r.advance_payment_id')->orOn('p.id', '=', 'r.ppn_advance_payment_id'))
            ->whereIn('r.invoice_id', $ids)
            ->where('r.status', ReturPembelian::POSTED)
            ->where('p.status', PembayaranFaktur::POSTED)
            ->groupBy('r.invoice_id')
            ->selectRaw('r.invoice_id id, SUM(p.kelebihan_pembayaran) nilai')
            ->get()->keyBy('id');

        return $faktur->mapWithKeys(function (FakturPembelian $item) use ($nota, $retur, $uangMukaRetur) {
            $angka = fn ($nilai) => round((float) $nilai, 2);
            $totalFaktur = $angka((float) $item->sub_total - (float) $item->diskon + (float) $item->ppn + (float) $item->ppn_impor + (float) $item->ongkir);
            $uangMuka = $angka($uangMukaRetur[$item->id]->nilai ?? 0);
            $returHutang = $angka($retur[$item->id]->hutang ?? 0);

            return [$item->id => [
                'sub_total' => $angka($item->sub_total),
                'diskon' => $angka($item->diskon),
                'ppn' => $angka($item->ppn),
                'ppn_impor' => $angka($item->ppn_impor),
                'ongkir' => $angka($item->ongkir),
                'total_faktur' => $totalFaktur,
                'diskon_susulan' => $angka($nota[$item->id]->hutang ?? 0),
                'retur' => $returHutang,
                'total_setelah_pengurang' => $angka($item->grand_total),
                'pembayaran' => $angka($item->total_pembayaran),
                'sisa' => $angka($item->sisa_tagihan),
                'uang_muka_dari_diskon' => $angka($nota[$item->id]->uang_muka ?? 0),
                'uang_muka_dari_retur' => $uangMuka,
                'diskon_susulan_penuh' => $angka($nota[$item->id]->penuh ?? 0),
                'retur_penuh' => $angka($returHutang + $uangMuka),
                'ppnbm_tercatat' => $angka($item->ppnbm),
            ]];
        });
    }
}
