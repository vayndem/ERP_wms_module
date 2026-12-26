@php
    $tandaNota = [
        'MENUNGGU' => ['badge-warning', 'Menunggu nota'],
        'DISETUJUI' => ['badge-success', 'Nota disetujui'],
        'DITOLAK' => ['badge-error', 'Nota ditolak'],
        'TIDAK_PERLU' => ['badge-ghost', 'Tidak perlu nota'],
    ][$status ?? ''] ?? null;
@endphp
@if ($tandaNota)
    <span class="badge badge-sm h-auto {{ $tandaNota[0] }}">{{ $tandaNota[1] }}</span>
@else
    -
@endif
