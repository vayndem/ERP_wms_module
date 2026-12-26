@extends('layouts.app')

@section('content')
    <div class="content-page">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-2xl font-bold">Surat Jalan {{ $suratJalan->nomor }}</h3>
                <p class="text-base-content/60">
                    {{ $suratJalan->pelanggan?->nama }} &middot; {{ $suratJalan->tanggal?->format('d-m-Y') }} &middot; {{ \Illuminate\Support\Str::start((string) $suratJalan->gudang?->nama, 'Gudang ') }}
                    <span class="badge {{ $suratJalan->status === 'POSTED' ? 'badge-success' : 'badge-ghost' }}"><x-kode :nilai="$suratJalan->status" /></span>
                </p>
            </div>
            @can('post', $suratJalan)
                @if ($suratJalan->isDraft())
                    <form method="POST" action="{{ route('surat-jalan.post', $suratJalan) }}" data-nomor="{{ $suratJalan->nomor }}"
                        x-data @submit.prevent="AppAlert.confirm('Posting surat jalan ' + $el.dataset.nomor + '? Stok berkurang dan dokumen tidak dapat diubah lagi.').then(r => r.isConfirmed && $el.submit())">
                        @csrf
                        <button type="submit" class="btn btn-primary btn-sm">Posting Surat Jalan</button>
                    </form>
                @endif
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

        <div class="card mb-4 border border-base-300 bg-base-100 shadow-sm">
            <div class="overflow-x-auto p-4">
                <table class="table table-sm tabel-tumpuk">
                    <thead><tr><th>Bahan</th><th class="text-end">Jumlah</th><th class="text-end">Sudah Difaktur</th>@can('lihatHarga')<th class="text-end">Harga</th><th class="text-end">HPP</th>@endcan</tr></thead>
                    <tbody>
                        @foreach ($suratJalan->details as $detail)
                            <tr>
                                <td>
                                    {{ $detail->bahan?->nama }}
                                    @can('lihatHarga')
                                    @if ($detail->alokasi->isNotEmpty())
                                        <div class="text-xs text-base-content/50">
                                            @foreach ($detail->alokasi as $alokasi)
                                                <span class="badge badge-ghost badge-xs">{{ number_format($alokasi->jumlah, 2, ',', '.') }}  @ <x-angka :n="$alokasi->harga_satuan" /></span>
                                            @endforeach
                                        </div>
                                    @endif
                                    @endcan
                                </td>
                                <td class="text-end" data-label="Jumlah">{{ number_format($detail->jumlah, 2, ',', '.') }}</td>
                                <td class="text-end" data-label="Sudah Difaktur">{{ number_format($detail->jumlah_terfaktur, 2, ',', '.') }}</td>
                                @can('lihatHarga')
                                <td class="text-end" data-label="Harga"><x-angka :n="$detail->harga_satuan" /></td>
                                <td class="text-end" data-label="HPP"><x-angka :n="$detail->hpp" /></td>
                                @endcan
                            </tr>
                        @endforeach
                    </tbody>
                    @can('lihatHarga')
                    <tfoot>
                        <tr class="bg-base-200/40 font-bold">
                            <td colspan="4" class="text-end">Total Harga Pokok</td>
                            <td class="text-end"><x-angka :n="$suratJalan->total_hpp" /></td>
                        </tr>
                    </tfoot>
                    @endcan
                </table>
            </div>
        </div>

        @can('faktur', $suratJalan)
            @if ($suratJalan->isPosted())
                @if ($belumTerfaktur->isNotEmpty())
                    <form method="POST" action="{{ route('surat-jalan.faktur', $suratJalan) }}" class="card mb-4 border border-base-300 bg-base-100 p-4 shadow-sm">
                        @csrf
                        <h4 class="mb-3 font-semibold">Buat Faktur Penjualan</h4>
                        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                            <div class="form-control">
                                <label class="label"><span class="label-text">Tanggal Faktur</span></label>
                                <input type="date" name="tanggal" value="{{ today()->format('Y-m-d') }}" required class="input input-bordered input-sm">
                            </div>
                            <div class="form-control">
                                <label class="label"><span class="label-text">Jatuh Tempo</span></label>
                                <input type="date" name="jatuh_tempo" class="input input-bordered input-sm">
                            </div>
                            <div class="form-control">
                                <label class="label"><span class="label-text">Nomor Seri Faktur Pajak (boleh menyusul)</span></label>
                                <input type="text" name="no_faktur_pajak" value="{{ old('no_faktur_pajak') }}" placeholder="17 digit angka" maxlength="30" class="input input-bordered input-sm">
                            </div>
                            <div class="form-control">
                                <label class="label"><span class="label-text">Tanggal Faktur Pajak</span></label>
                                <input type="date" name="tanggal_faktur_pajak" value="{{ old('tanggal_faktur_pajak') }}" class="input input-bordered input-sm">
                            </div>
                        </div>
                        <div class="mt-3"><button type="submit" class="btn btn-primary btn-sm">Buat Faktur</button></div>
                    </form>
                @endif
            @endif
        @endcan

        @if (isset($daftarRetur) && $daftarRetur->isNotEmpty())
            <div class="card mb-4 border border-base-300 bg-base-100 shadow-sm">
                <div class="border-b border-base-300 p-4"><h4 class="font-semibold">{{ ($lihatNilaiRetur ?? false) ? 'Daftar Retur dan Nota Retur' : 'Daftar Retur' }}</h4></div>
                @if (! ($lihatNilaiRetur ?? false))
                    <div class="overflow-x-auto max-md:px-4">
                        <table class="table table-sm tabel-tumpuk">
                            <thead><tr><th>Retur</th><th>Barang</th><th>Status</th></tr></thead>
                            <tbody>
                                @foreach ($daftarRetur as $retur)
                                    <tr>
                                        <td data-label="Retur"><div class="min-w-0"><span class="font-mono text-xs">{{ $retur->nomor }}</span><span class="block whitespace-nowrap text-xs">{{ $retur->tanggal?->format('d/m/Y') }}</span></div></td>
                                        <td data-label="Barang">
                                            <ul class="min-w-0">
                                                @foreach ($retur->details as $baris)
                                                    <li>{{ $baris->bahan?->nama ?? '-' }} &times; {{ number_format((float) $baris->jumlah, 2, ',', '.') }}</li>
                                                @endforeach
                                            </ul>
                                        </td>
                                        <td data-label="Status">
                                            <div class="min-w-0">
                                                <span class="badge badge-sm h-auto {{ $retur->status === \App\Models\ReturPenjualan::REVERSED ? 'badge-ghost' : 'badge-success' }}">{{ $retur->status === \App\Models\ReturPenjualan::REVERSED ? 'Dibalik' : 'Aktif' }}</span>
                                                @if ($retur->status_nota)
                                                    @include('partials.status-nota-retur', ['status' => $retur->status_nota])
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                <div class="overflow-x-auto max-md:px-4">
                    <table class="table table-sm tabel-tumpuk">
                        <thead><tr><th>Retur</th><th class="text-end">Nilai</th><th class="text-end">Pembagian total</th><th>Nota retur</th><th class="text-end">Aksi</th></tr></thead>
                        <tbody>
                            @foreach ($daftarRetur as $retur)
                                <tr>
                                    <td data-label="Retur"><div class="min-w-0"><span class="font-mono text-xs">{{ $retur->nomor }}</span><span class="block whitespace-nowrap text-xs">{{ $retur->tanggal?->format('d/m/Y') }}</span></div></td>
                                    <td class="text-end" data-label="Nilai">
                                        <div class="min-w-0">
                                            <span class="block whitespace-nowrap">DPP <x-angka :n="$retur->total_dpp" /></span>
                                            <span class="block whitespace-nowrap">PPN <x-angka :n="$retur->total_ppn" /></span>
                                            <span class="block whitespace-nowrap font-bold">Total <x-angka :n="$retur->total_retur" /></span>
                                        </div>
                                    </td>
                                    <td class="text-end" data-label="Pembagian total">
                                        <div class="min-w-0">
                                            @foreach (['Potong piutang' => $retur->potong_piutang, 'Jadi saldo' => $retur->jadi_saldo, 'Belum dibukukan' => $retur->belum_dibukukan] as $label => $nilai)
                                                @if (abs((float) $nilai) >= 0.005)
                                                    <span class="block whitespace-nowrap max-md:text-xs">{{ $label }} <x-angka :n="$nilai" /></span>
                                                @endif
                                            @endforeach
                                        </div>
                                    </td>
                                    <td data-label="Nota retur">
                                        <div class="min-w-0">
                                        @include('partials.status-nota-retur', ['status' => $retur->status_nota])
                                        @if ($retur->nomor_nota_retur)
                                            <span class="mt-1 block text-xs">{{ $retur->nomor_nota_retur }} &middot; {{ $retur->tanggal_nota_retur?->format('d/m/Y') }}</span>
                                        @endif
                                        @if ($retur->status_nota === 'DITOLAK' && $retur->alasan_tolak_nota)
                                            <span class="mt-1 block text-xs text-error">{{ $retur->alasan_tolak_nota }}</span>
                                        @endif
                                        </div>
                                    </td>
                                    <td @class(['text-end', 'max-md:!hidden' => ! $retur->bisaIsiNotaRetur()]) data-label="Aksi">
                                        @if ($retur->bisaIsiNotaRetur())
                                            @can('isiNotaRetur', $retur)
                                                <button type="button" class="btn btn-primary wms-ikon" data-tip="Isi nota retur" aria-label="Isi nota retur {{ $retur->nomor }}" onclick="document.getElementById('nota-retur-{{ $retur->id }}').showModal()">
                                                    <i class="ri-file-edit-line" aria-hidden="true"></i>
                                                </button>
                                            @endcan
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @endif
            </div>

            @foreach (($lihatNilaiRetur ?? false) ? $daftarRetur : [] as $retur)
                @if ($retur->bisaIsiNotaRetur())
                    @can('isiNotaRetur', $retur)
                        <dialog id="nota-retur-{{ $retur->id }}" class="modal">
                            <div class="modal-box">
                                <h3 class="mb-3 text-lg font-bold">Nota Retur {{ $retur->nomor }}</h3>
                                <form method="POST" action="{{ route('retur-penjualan.nota-retur', $retur) }}" x-data="{ status: @js($retur->status_nota) }" class="flex flex-col gap-3">
                                    @csrf
                                    <div class="form-control">
                                        <label class="label"><span class="label-text">Nomor Nota Retur</span></label>
                                        <input type="text" name="nomor_nota_retur" value="{{ $retur->nomor_nota_retur }}" maxlength="50" required class="input input-bordered w-full">
                                    </div>
                                    <div class="form-control">
                                        <label class="label"><span class="label-text">Tanggal Nota Retur</span></label>
                                        <input type="date" name="tanggal_nota_retur" value="{{ $retur->tanggal_nota_retur?->format('Y-m-d') }}" required class="input input-bordered w-full">
                                    </div>
                                    <div class="form-control">
                                        <label class="label"><span class="label-text">Status Nota</span></label>
                                        <select name="status_nota" x-model="status" required class="select select-bordered w-full">
                                            <option value="MENUNGGU">Menunggu persetujuan</option>
                                            <option value="DISETUJUI">Disetujui</option>
                                            <option value="DITOLAK">Ditolak</option>
                                        </select>
                                    </div>
                                    <div class="form-control" x-show="status === 'DITOLAK'" x-cloak>
                                        <label class="label"><span class="label-text">Alasan Ditolak</span></label>
                                        <textarea name="alasan_tolak_nota" minlength="5" maxlength="255" rows="2" :required="status === 'DITOLAK'" :disabled="status !== 'DITOLAK'" class="textarea textarea-bordered w-full">{{ $retur->alasan_tolak_nota }}</textarea>
                                    </div>
                                    <div class="flex justify-end gap-2">
                                        <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">Batal</button>
                                        <button type="submit" class="btn btn-primary">Simpan Nota</button>
                                    </div>
                                </form>
                            </div>
                        </dialog>
                    @endcan
                @endif
            @endforeach
        @endif

        @can('retur', $suratJalan)
            @if ($suratJalan->isPosted())
                <form method="POST" action="{{ route('surat-jalan.retur', $suratJalan) }}" class="card border border-base-300 bg-base-100 p-4 shadow-sm">
                    @csrf
                    <h4 class="mb-3 font-semibold">Retur Penjualan</h4>
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div class="form-control">
                            <label class="label"><span class="label-text">Tanggal Retur</span></label>
                            <input type="date" name="tanggal" value="{{ today()->format('Y-m-d') }}" required class="input input-bordered input-sm">
                        </div>
                        <div class="form-control">
                            <label class="label"><span class="label-text">Alasan</span></label>
                            <input type="text" name="alasan" minlength="10" required placeholder="Minimal 10 karakter" class="input input-bordered input-sm">
                        </div>
                    </div>
                    <div class="mt-3 overflow-x-auto">
                        <table class="table table-sm tabel-tumpuk">
                            <thead><tr><th>Bahan</th><th class="text-end">Dikirim</th><th class="w-40">Jumlah Retur</th></tr></thead>
                            <tbody>
                                @foreach ($suratJalan->details as $i => $detail)
                                    <tr>
                                        <td>{{ $detail->bahan?->nama }}</td>
                                        <td class="text-end" data-label="Dikirim">{{ number_format($detail->jumlah, 2, ',', '.') }}</td>
                                        <td data-label="Jumlah Retur">
                                            <input type="hidden" name="details[{{ $i }}][surat_jalan_detail_id]" value="{{ $detail->id }}">
                                            <input type="number" data-money-input data-quantity data-decimals="6" step="0.000001" min="0" max="{{ $detail->jumlah }}" name="details[{{ $i }}][jumlah]" value="0" class="input input-bordered input-sm w-full">
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-3"><button type="submit" class="btn btn-error btn-sm">Catat Retur</button></div>
                </form>
            @endif
        @endcan
    </div>
@endsection
