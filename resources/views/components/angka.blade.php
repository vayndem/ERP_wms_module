@props(['n', 'rp' => true, 'desimal' => null])
@php
    $angka = round((float) $n, $desimal ?? 2);
    $teks = number_format($angka, $desimal ?? (fmod($angka, 1.0) != 0.0 ? 2 : 0), ',', '.');
    if ($desimal) {
        $teks = rtrim(rtrim($teks, '0'), ',');
    }
@endphp
@if ($rp && $desimal === null)Rp&nbsp;@endif{{ $teks }}