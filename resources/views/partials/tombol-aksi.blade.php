@php
    $penanda = $kunci . " + ':" . \Illuminate\Support\Str::slug($aksi['label']) . "'";
@endphp
<button type="button" class="btn whitespace-nowrap {{ $kelas }} {{ ($ikon ?? false) ? 'wms-ikon' : '' }}" x-show="{{ $aksi['tampil'] ?? 'true' }}"
    @if ($ikon ?? false) data-tip="{{ $aksi['label'] }}" @endif
    :disabled="sibuk !== null" :aria-busy="(sibuk === {{ $penanda }}).toString()"
    :aria-label="{{ "'" . $aksi['label'] . " ' + (" . ($aksi['nomor'] ?? $kunci) . ')' }}"
    @click="jalankan({{ $penanda }}, () => {{ $aksi['klik'] }}{{ isset($aksi['tanya']) ? ', ' . $aksi['tanya'] : '' }})">
    <span class="loading loading-spinner loading-xs" aria-hidden="true" x-show="sibuk === {{ $penanda }}"></span>
    @php
        $gambar = [
            'Posting' => 'send-plane', 'Submit' => 'upload-2', 'Setujui' => 'check', 'Setujui & posting' => 'check-double',
            'Kembalikan ke draft' => 'arrow-go-back', 'Lihat' => 'eye', 'Ubah' => 'pencil', 'Hapus' => 'delete-bin', 'Hapus draft' => 'delete-bin',
            'Balik jurnal' => 'exchange', 'Isi harga & konfirmasi' => 'price-tag-3', 'Halaman lengkap' => 'external-link',
            'Cetak PDF' => 'file-pdf', 'Tolak' => 'close-circle', 'Hitung ulang' => 'refresh', 'Batalkan' => 'forbid', 'Batalkan persetujuan' => 'exchange',
        ][$aksi['label']];
    @endphp
    <i class="ri-{{ $gambar }}-line" aria-hidden="true" x-show="sibuk !== {{ $penanda }}"></i>
    @unless ($ikon ?? false)
        {{ $aksi['label'] }}
    @endunless
</button>
