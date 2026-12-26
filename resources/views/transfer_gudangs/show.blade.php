@extends('layouts.app')
@section('content')
    <div class="content-page" x-data="{
        submitOrConfirm(event, message) {
            AppAlert.confirm(message).then(r => { if (r.isConfirmed) event.target.submit(); });
        },
    }">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h3 class="text-2xl font-bold">{{ $transfer->nomor_transfer }}</h3>
            <div class="flex flex-wrap items-center gap-2">
                @can('update', $transfer)
                    @if ($transfer->status === \App\Models\TransferGudang::DRAFT)
                        <a href="{{ route('transfer-gudangs.edit', $transfer) }}" class="btn btn-warning">Edit</a>
                    @endif
                @endcan
                @can('submit', $transfer)
                    @if ($transfer->status === \App\Models\TransferGudang::DRAFT)
                        <form method="POST" action="{{ route('transfer-gudangs.submit', $transfer) }}">
                            @csrf
                            <button class="btn btn-info">Ajukan</button>
                        </form>
                    @endif
                @endcan
                @can('confirm', $transfer)
                    @if ($transfer->status === \App\Models\TransferGudang::DIAJUKAN)
                        <form method="POST" action="{{ route('transfer-gudangs.confirm', $transfer) }}"
                            @submit.prevent="submitOrConfirm($event, 'Kirim barang dan pindahkan ke stok in-transit?')">
                            @csrf
                            <button class="btn btn-success">Kirim</button>
                        </form>
                    @endif
                @endcan
                @can('receive', $transfer)
                    @if ($transfer->status === \App\Models\TransferGudang::DIKIRIM)
                        <form method="POST" action="{{ route('transfer-gudangs.receive', $transfer) }}"
                            id="terima-transfer"
                            @submit.prevent="submitOrConfirm($event, 'Terima barang sesuai jumlah yang diisi?')">
                            @csrf
                            <button class="btn btn-success">Terima</button>
                        </form>
                    @endif
                @endcan
                @can('delete', $transfer)
                    @if ($transfer->status === \App\Models\TransferGudang::DRAFT)
                        <form method="POST" action="{{ route('transfer-gudangs.destroy', $transfer) }}"
                            @submit.prevent="submitOrConfirm($event, 'Hapus draft transfer ini?')">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-outline btn-error">Hapus</button>
                        </form>
                    @endif
                @endcan
            </div>
        </div>
        @include('warehouse_partials.alerts')
        @php
            $bisaTerima = $transfer->status === \App\Models\TransferGudang::DIKIRIM && auth()->user()->can('receive', $transfer);
            $angka = fn ($nilai) => rtrim(rtrim(number_format((float) $nilai, 6, ',', '.'), '0'), ',');
        @endphp
        <div class="card my-4 border border-base-300 bg-base-100 p-4 shadow-sm">
            <p><strong>{{ $transfer->gudangAsal->nama }}</strong> &rarr; <strong>{{ $transfer->gudangTujuan->nama }}</strong></p>
            <p class="text-base-content/60">Status: <x-kode :nilai="$transfer->status" /> · Tanggal: {{ $transfer->tanggal->format('d-m-Y') }}</p>
        </div>
        <div class="card border border-base-300 bg-base-100 shadow-sm">
            <div class="overflow-x-auto">
                <table class="table tabel-tumpuk">
                    <thead>
                        <tr>
                            <th>Bahan</th>
                            <th class="text-end {{ $bisaTerima ? 'hidden md:table-cell' : '' }}">Jumlah</th>
                            <th class="text-end">Dikirim</th>
                            <th class="text-end">Diterima</th>
                            <th class="text-end {{ $bisaTerima ? 'hidden md:table-cell' : '' }}">Selisih</th>
                            <th class="{{ $bisaTerima ? 'hidden md:table-cell' : '' }}">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($transfer->details as $d)
                            <tr>
                                <td class="font-semibold" data-label="Bahan">{{ $d->bahan->nama }}</td>
                                <td class="text-end {{ $bisaTerima ? 'hidden md:table-cell' : '' }}" data-label="Jumlah">{{ $angka($d->jumlah) }}</td>
                                <td class="text-end" data-label="Dikirim">{{ $angka($d->jumlah_dikirim) }}</td>
                                <td class="text-end" data-label="Diterima">
                                    @if ($bisaTerima)
                                        <input type="number" data-money-input data-quantity data-decimals="6" form="terima-transfer" name="received[{{ $d->id }}]" step="any" min="0" max="{{ (float) $d->jumlah_dikirim }}"
                                            value="{{ old('received.' . $d->id, (float) $d->jumlah_dikirim) }}" class="input input-bordered input-sm w-20 text-end sm:w-28"
                                            aria-label="Jumlah diterima {{ $d->bahan->nama }}">
                                    @else
                                        {{ $d->jumlah_diterima === null ? '-' : $angka($d->jumlah_diterima) }}
                                    @endif
                                </td>
                                <td class="text-end {{ $bisaTerima ? 'hidden md:table-cell' : '' }}" data-label="Selisih">{{ $d->jumlah_selisih === null ? '-' : $angka($d->jumlah_selisih) }}</td>
                                <td class="{{ $bisaTerima ? 'hidden md:table-cell' : '' }}" data-label="Keterangan">{{ $d->keterangan ?: '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($bisaTerima)
                <div class="border-t border-base-300 p-4">
                    <label class="label" for="catatan-terima"><span class="label-text font-semibold">Catatan penerimaan (opsional)</span></label>
                    <textarea id="catatan-terima" form="terima-transfer" name="notes" rows="2" class="textarea textarea-bordered w-full">{{ old('notes') }}</textarea>
                </div>
            @endif
        </div>
    </div>
@endsection
