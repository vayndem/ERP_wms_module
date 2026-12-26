@extends('layouts.app')

@section('content')
    <div class="content-page">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-2xl font-bold">Pelanggan</h3>
                <p class="text-base-content/60">Master pelanggan untuk pesanan penjualan, surat jalan, dan piutang usaha.</p>
            </div>
            @can('create', App\Models\Pelanggan::class)
                <a href="{{ route('pelanggan.create') }}" class="btn btn-primary btn-sm"><i class="fa-solid fa-plus"></i> Pelanggan Baru</a>
            @endcan
        </div>
        @if (session('success'))
            <div class="alert alert-success mb-4"><i class="fa-solid fa-circle-check"></i><span>{{ session('success') }}</span></div>
        @endif
        @if ($errors->any())
            <div class="alert alert-error mb-4">
                <i class="fa-solid fa-circle-exclamation"></i>
                <ul class="list-inside list-disc">@foreach ($errors->all() as $pesan)<li>{{ $pesan }}</li>@endforeach</ul>
            </div>
        @endif

        <div class="card border border-base-300 bg-base-100 shadow-sm">
            <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-base-300 p-4">
                <div class="form-control">
                    <label class="label"><span class="label-text text-xs font-semibold uppercase">Cari</span></label>
                    <input type="text" name="cari" value="{{ $cari }}" placeholder="Nama atau kode" class="input input-bordered input-sm">
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Cari</button>
            </form>

            <div class="overflow-x-auto p-4">
                <table class="table table-sm tabel-tumpuk">
                    <thead>
                        <tr>
                            <th>Pelanggan</th><th class="text-end">Termin</th><th class="text-end">Plafon</th>
                            <th class="text-end">Eksposur (termasuk PPN)</th>
                            <th class="text-end">Sisa Plafon</th><th class="text-end">Saldo Pelanggan</th><th>Status</th><th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($pelanggan as $baris)
                            @php $hitung = $eksposur[$baris->id]; @endphp
                            <tr>
                                <td data-label="Pelanggan">
                                    <div class="min-w-0">
                                        <span class="font-medium">{{ $baris->nama }}</span>
                                        <span class="block font-mono text-xs">{{ $baris->kode }}</span>
                                        <span class="block text-xs text-base-content/70">NPWP {{ $baris->npwp ?: '-' }}</span>
                                        <span class="block break-words text-xs text-base-content/70">{{ $baris->telp ?: '-' }} {{ $baris->email }}</span>
                                    </div>
                                </td>
                                <td data-label="Termin" class="whitespace-nowrap text-end">{{ $baris->termin_hari }} hari</td>
                                <td data-label="Plafon" class="whitespace-nowrap text-end"><x-angka :n="$baris->plafon_kredit" /></td>
                                <td data-label="Eksposur" class="text-end">
                                    <div class="min-w-0">
                                        @foreach (['piutang' => 'Piutang', 'terkirim_belum_faktur' => 'Terkirim belum faktur', 'dipesan_belum_kirim' => 'Dipesan belum kirim'] as $kunci => $label)
                                            <span class="block text-xs text-base-content/70">{{ $label }} <span class="whitespace-nowrap"><x-angka :n="$hitung[$kunci]" /></span></span>
                                        @endforeach
                                        <span class="block whitespace-nowrap font-bold"><x-angka :n="$hitung['total']" /></span>
                                    </div>
                                </td>
                                <td data-label="Sisa Plafon" class="whitespace-nowrap text-end {{ $hitung['sisa_plafon'] !== null && $hitung['sisa_plafon'] < 0 ? 'text-error font-semibold' : '' }}">
                                    @if ($hitung['tanpa_batas'])
                                        <span class="text-base-content/70">tanpa batas</span>
                                    @else
                                        <x-angka :n="$hitung['sisa_plafon']" />
                                    @endif
                                </td>
                                <td data-label="Saldo Pelanggan" class="whitespace-nowrap text-end"><x-angka :n="(float) ($saldoPelanggan[$baris->id] ?? 0)" /></td>
                                <td data-label="Status">
                                    <span class="badge {{ $baris->is_active ? 'badge-success' : 'badge-ghost' }}">{{ $baris->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                                </td>
                                <td data-label="Aksi" class="text-end">
                                    @can('update', $baris)
                                        <a href="{{ route('pelanggan.edit', $baris) }}" class="btn btn-ghost btn-xs wms-ikon" data-tip="Ubah" aria-label="Ubah {{ $baris->nama }}"><i class="ri-pencil-line" aria-hidden="true"></i></a>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="py-6 text-center text-base-content/50">Belum ada pelanggan.</td></tr>
                        @endforelse
                    </tbody>
                    @isset($totalSaldoPelanggan)
                        <tfoot><tr><td colspan="5" class="text-end font-bold max-md:!hidden">Saldo semua pelanggan</td><td data-label="Saldo semua pelanggan" class="whitespace-nowrap text-end font-bold"><x-angka :n="$totalSaldoPelanggan" /></td><td colspan="2" class="max-md:!hidden"></td></tr></tfoot>
                    @endisset
                </table>
            </div>
            <div class="px-4 pb-4">{{ $pelanggan->links() }}</div>
        </div>
    </div>
@endsection
