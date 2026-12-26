@props(['kunci' => 'row.id', 'utama' => [], 'lainnya' => []])

@php
    $nada = [
        'utama' => 'btn-primary',
        'netral' => 'btn-outline',
        'bahaya' => 'btn-outline btn-error',
    ];
    $adaLainnya = collect($lainnya)->map(fn($aksi) => '(' . ($aksi['tampil'] ?? 'true') . ')')->implode(' || ');
@endphp

<div x-data="{ lainnya: false }" {{ $attributes->class('flex flex-col items-end gap-2') }}>
    <div class="flex flex-nowrap items-center justify-end gap-2">
    @foreach ($utama as $aksi)
        @include('partials.tombol-aksi', ['aksi' => $aksi, 'kunci' => $kunci, 'kelas' => $nada[$aksi['nada'] ?? 'netral'], 'ikon' => true])
    @endforeach

    @if ($lainnya)
        <button type="button" class="btn btn-ghost border border-base-300 wms-ikon" data-tip="Lainnya" aria-label="Lainnya" x-show="{{ $adaLainnya }}"
            :aria-expanded="lainnya.toString()" @click="lainnya = !lainnya">
            <i class="ri-more-2-fill" aria-hidden="true"></i>
        </button>
    @endif
    </div>

    @if ($lainnya)

        <div class="flex flex-col items-stretch gap-2 whitespace-nowrap [&>*]:flex-nowrap" x-show="lainnya" x-cloak @keydown.escape="lainnya = false">
            @foreach ($lainnya as $aksi)
                @include('partials.tombol-aksi', ['aksi' => $aksi, 'kunci' => $kunci, 'kelas' => $nada[$aksi['nada'] ?? 'bahaya']])
            @endforeach
        </div>
    @endif
</div>
