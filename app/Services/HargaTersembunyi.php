<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;

class HargaTersembunyi
{
    public const KOLOM = [
        'harga', 'harga_satuan', 'harga_referensi', 'total_harga', 'hpp', 'total_hpp',
        'total_dpp', 'total_ppn', 'grand_total', 'total_exclude', 'total_include', 'exclude', 'include',
        'dpp', 'ppn', 'diskon', 'ongkir', 'unit_price', 'unit_cost', 'subtotal', 'accepted_amount',
        'amount', 'nilai', 'nilai_awal', 'total_nilai', 'nilai_total', 'biaya_per_unit',
        'biaya_tenaga_kerja', 'biaya_overhead', 'tarif_tenaga_kerja_per_jam', 'tarif_overhead_per_jam',
        'total_pemasok', 'hutang_reduction', 'eksposur_saat_dibuat', 'plafon_kredit', 'alasan_plafon',
    ];

    public static function dariModel(iterable $daftarModel): void
    {
        foreach ($daftarModel as $model) {
            if (!$model instanceof Model) {
                continue;
            }

            foreach (array_intersect(array_keys($model->getAttributes()), self::KOLOM) as $kolom) {
                $model->setAttribute($kolom, null);
            }

            foreach ($model->getRelations() as $relasi) {
                self::dariModel($relasi instanceof Model ? [$relasi] : ($relasi ?? []));
            }
        }
    }

    public static function dariData(mixed $data): mixed
    {
        if (is_array($data)) {
            return array_map(self::dariData(...), $data);
        }

        if (!is_object($data)) {
            return $data;
        }

        foreach (get_object_vars($data) as $kunci => $nilai) {
            if (in_array((string) $kunci, self::KOLOM, true)) {
                unset($data->{$kunci});
                continue;
            }

            $data->{$kunci} = self::dariData($nilai);
        }

        return $data;
    }
}
