@php
    $tandaNomor = [
        'MENUNGGU_NOMOR' => ['badge-warning', 'Menunggu nomor pajak'],
        'TERLAMBAT' => ['badge-error', 'Terlambat isi nomor pajak'],
        'LENGKAP' => ['badge-success', 'Nomor pajak lengkap'],
    ][$status ?? ''] ?? null;
@endphp
@if ($tandaNomor && (($semua ?? false) || $status !== 'LENGKAP'))
    <span class="badge badge-sm h-auto {{ $tandaNomor[0] }}">{{ $tandaNomor[1] }}</span>
@endif
