<?php

namespace App\Support;

class Rupiah
{
    public static function angka(float|int|string|null $nilai): string
    {
        $nilai = round((float) $nilai, 2);

        return number_format($nilai, $nilai === round($nilai) ? 0 : 2, ',', '.');
    }

    public static function tampil(float|int|string|null $nilai): string
    {
        return "Rp\u{00A0}" . self::angka($nilai);
    }
}
