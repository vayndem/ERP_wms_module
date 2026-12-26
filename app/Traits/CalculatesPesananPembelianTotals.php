<?php

namespace App\Traits;

use App\Models\PesananPembelian;
use App\Models\TaxRate;

trait CalculatesPesananPembelianTotals
{
    public function recalculatePembelianTotals(PesananPembelian $pembelian): PesananPembelian
    {
        $this->bulatkanPpn($pembelian);

        $sumExclude = $pembelian->details()->sum('exclude');
        $sumPpn = $pembelian->details()->sum('ppn');
        $sumInclude = $pembelian->details()->sum('include');
        $grandTotal = ($sumInclude - $pembelian->diskon) + $pembelian->ongkir;

        $pembelian->update([
            'total_exclude' => $sumExclude,
            'total_ppn' => $sumPpn,
            'total_include' => $sumInclude,
            'grand_total' => max(0, $grandTotal),
        ]);

        return $pembelian->fresh();
    }

    private function bulatkanPpn(PesananPembelian $pembelian): void
    {
        $tarif = (float) $pembelian->ppn;
        $dpp = 0.0;
        $terpakai = 0.0;

        foreach ($pembelian->details()->orderBy('id')->get() as $baris) {
            $dpp = round($dpp + (float) $baris->exclude, 2);
            $kumulatif = $tarif > 0 ? TaxRate::ppnRupiah($dpp, $tarif) : 0.0;
            $ppn = round($kumulatif - $terpakai, 2);
            $terpakai = $kumulatif;
            $baris->update(['ppn' => $ppn, 'include' => round((float) $baris->exclude + $ppn, 2)]);
        }
    }
}
