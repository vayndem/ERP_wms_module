@extends('layouts.app')

@section('content')
    <div class="content-page">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-2xl font-bold">Faktur Penjualan {{ $faktur->nomor }}</h3>
                <p class="text-base-content/60">
                    {{ $faktur->pelanggan?->nama }} &middot; {{ $faktur->tanggal?->format('d-m-Y') }} &middot; jatuh tempo {{ $faktur->jatuh_tempo?->format('d-m-Y') }}
                    <span class="badge {{ $faktur->status === 'PAID' ? 'badge-success' : ($faktur->status === 'DRAFT' ? 'badge-ghost' : 'badge-warning') }}">{{ $faktur->status === 'POSTED' ? 'Belum dibayar' : (require resource_path('label-kode.php'))[$faktur->status] ?? $faktur->status }}</span>
                    @include('partials.status-nomor-pajak', ['status' => $faktur->status_nomor_pajak, 'semua' => true])
                </p>
            </div>
            <div class="flex gap-2">
                @can('post', $faktur)
                    @if ($faktur->isDraft())
                        <form method="POST" action="{{ route('faktur-penjualan.post', $faktur) }}" data-nomor="{{ $faktur->nomor }}"
                            x-data @submit.prevent="AppAlert.confirm('Posting faktur ' + $el.dataset.nomor + '? Faktur dicatat ke jurnal dan tidak dapat diubah lagi.').then(r => r.isConfirmed && $el.submit())">
                            @csrf
                            <button type="submit" class="btn btn-primary btn-sm">Posting Faktur</button>
                        </form>
                    @endif
                @endcan
                @can('delete', $faktur)
                    @if ($faktur->isDraft())
                        <form method="POST" action="{{ route('faktur-penjualan.destroy', $faktur) }}"
                            x-data @submit.prevent="AppAlert.confirm('Hapus faktur draft ini? Surat jalannya bisa difakturkan ulang setelah dihapus.').then(r => r.isConfirmed && $el.submit())">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-ghost btn-sm">Hapus Draft</button>
                        </form>
                    @endif
                @endcan
            </div>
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
                    <thead><tr><th>Bahan</th><th class="text-end">Jumlah</th><th class="text-end">Harga</th><th class="text-end">Total</th></tr></thead>
                    <tbody>
                        @foreach ($faktur->details as $detail)
                            <tr>
                                <td>{{ $detail->bahan?->nama }}</td>
                                <td class="text-end" data-label="Jumlah">{{ number_format($detail->jumlah, 2, ',', '.') }}</td>
                                <td class="text-end" data-label="Harga"><x-angka :n="$detail->harga_satuan" /></td>
                                <td class="text-end" data-label="Total"><x-angka :n="$detail->total_harga" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @isset($rincian)
            @php
                $adaPengurang = abs((float) $rincian['retur']) >= 0.005;
                $barisRincian = [
                    ['label' => 'DPP', 'nilai' => $rincian['dpp'], 'tetap' => true],
                    ['label' => 'PPN Keluaran (' . rtrim(rtrim(number_format($faktur->tarif_ppn, 2, ',', '.'), '0'), ',') . '%)', 'nilai' => $rincian['ppn']],
                    ['label' => $adaPengurang ? 'Total faktur' : 'Grand Total', 'nilai' => $rincian['total_faktur'], 'jumlah' => true, 'tetap' => true],
                ];
                if ($adaPengurang) {
                    $barisRincian[] = ['label' => 'Retur', 'nilai' => $rincian['retur'], 'kurang' => true];
                    $barisRincian[] = ['label' => 'Grand Total setelah retur', 'nilai' => $rincian['total_setelah_pengurang'], 'jumlah' => true, 'tetap' => true];
                }
                $barisRincian[] = ['label' => 'Pembayaran', 'nilai' => $rincian['pembayaran'], 'kurang' => true];
                $barisRincian[] = ['label' => 'Sisa Tagihan', 'nilai' => $rincian['sisa'], 'jumlah' => true, 'tetap' => true];
            @endphp
            @include('partials.rincian-total', ['baris' => $barisRincian])
            @if ((float) $rincian['saldo_dari_retur'] > 0)
                <p class="px-4 pb-3 text-right text-xs text-base-content/70">Dari retur, <x-angka :n="$rincian['saldo_dari_retur']" /> menjadi saldo pelanggan.</p>
            @endif
            @if (! empty($rincian['daftar_retur']))
                @php $daftarRetur = collect($rincian['daftar_retur']); @endphp
                <div class="border-t border-base-300 p-4">
                    <h4 class="mb-2 font-semibold">Retur di Faktur Ini</h4>
                    <table class="table table-sm tabel-tumpuk">
                        <thead><tr><th>Retur</th><th class="text-end">DPP</th><th class="text-end">PPN</th><th class="text-end">Total</th><th class="text-end">Mengurangi piutang</th><th class="text-end">Jadi saldo</th><th>Nota retur</th></tr></thead>
                        <tbody>
                            @foreach ($daftarRetur as $retur)
                                <tr>
                                    <td data-label="Retur"><div class="min-w-0"><span class="font-mono text-xs">{{ data_get($retur, 'nomor') }}</span><span class="block text-xs">{{ \Illuminate\Support\Carbon::parse(data_get($retur, 'tanggal'))->format('d/m/Y') }}</span></div></td>
                                    @foreach (['dpp' => 'DPP', 'ppn' => 'PPN', 'total' => 'Total', 'pengurang_piutang' => 'Mengurangi piutang', 'jadi_saldo' => 'Jadi saldo'] as $kunci => $label)
                                        <td data-label="{{ $label }}" class="whitespace-nowrap text-end"><x-angka :n="(float) data_get($retur, $kunci)" /></td>
                                    @endforeach
                                    <td data-label="Nota retur"><x-kode :nilai="data_get($retur, 'status_nota')" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="4" class="text-end font-bold max-md:!hidden">Jumlah</td>
                                <td data-label="Jumlah mengurangi piutang" class="whitespace-nowrap text-end font-bold"><x-angka :n="$daftarRetur->sum('pengurang_piutang')" /></td>
                                <td data-label="Jumlah jadi saldo" class="whitespace-nowrap text-end font-bold"><x-angka :n="$daftarRetur->sum('jadi_saldo')" /></td>
                                <td class="max-md:!hidden"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
            @endisset
            @if ($faktur->no_faktur_pajak)
                <div class="px-4 pb-4 text-xs text-base-content/60">Nomor seri faktur pajak: <span class="font-mono">{{ $faktur->no_faktur_pajak }}</span></div>
            @endif
            @if ($faktur->tanggal_faktur_pajak)
                <div class="px-4 pb-4 text-xs text-base-content/60">
                    Tanggal faktur pajak: {{ $faktur->tanggal_faktur_pajak?->format('d/m/Y') ?: '-' }}
                </div>
            @endif
            @if ((float) ($rincian['ppnbm_tercatat'] ?? 0) > 0)
                <div class="px-4 pb-4 text-xs text-base-content/70">PPnBM Rp&nbsp;{{ number_format($rincian['ppnbm_tercatat'], 2, ',', '.') }} tercatat, tidak termasuk total.</div>
            @endif
            @if ($faktur->pembeli_nama)
                <div class="px-4 pb-4 text-xs text-base-content/60">
                    Identitas pembeli saat diposting: {{ $faktur->pembeli_nama }}
                    &middot; NPWP {{ $faktur->pembeli_npwp ?: '-' }}
                    &middot; NIK {{ $faktur->pembeli_nik ?: '-' }}
                    &middot; NITKU {{ $faktur->pembeli_nitku ?: '-' }}
                </div>
            @endif
        </div>

        @if (\Illuminate\Support\Facades\Route::has('faktur-penjualan.nomor-pajak') && ! $faktur->isDraft() && in_array($faktur->status_nomor_pajak, ['MENUNGGU_NOMOR', 'TERLAMBAT', 'LENGKAP'], true))
            @can('isiNomorPajak', $faktur)
                <form method="POST" action="{{ route('faktur-penjualan.nomor-pajak', $faktur) }}" class="card mb-4 border border-base-300 bg-base-100 p-4 shadow-sm">
                    @csrf
                    <h4 class="mb-1 font-semibold">{{ $faktur->no_faktur_pajak ? 'Ganti Nomor Faktur Pajak' : 'Isi Nomor Faktur Pajak' }}</h4>
                    <p class="mb-3 text-sm text-base-content/60">Tidak membuat jurnal. Tetap bisa diisi walaupun periode sudah dikunci.</p>
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div class="form-control">
                            <label class="label"><span class="label-text">Nomor Seri Faktur Pajak</span></label>
                            <input type="text" name="no_faktur_pajak" value="{{ old('no_faktur_pajak', $faktur->no_faktur_pajak) }}" inputmode="numeric" maxlength="17" pattern="\d{17}" title="17 digit angka" placeholder="17 digit angka" required class="input input-bordered input-sm">
                        </div>
                        <div class="form-control">
                            <label class="label"><span class="label-text">Tanggal Faktur Pajak</span></label>
                            <input type="date" name="tanggal_faktur_pajak" value="{{ old('tanggal_faktur_pajak', $faktur->tanggal_faktur_pajak?->format('Y-m-d')) }}" required class="input input-bordered input-sm">
                        </div>
                    </div>
                    <div class="mt-3"><button type="submit" class="btn btn-primary btn-sm">Simpan Nomor</button></div>
                </form>
            @endcan
        @endif

        @can('terimaPembayaran', $faktur)
            @if ($faktur->isTertagih())
                @if ($uangMuka->isNotEmpty() && $faktur->sisa_tagihan > 0)
                    <form method="POST" action="{{ route('faktur-penjualan.uang-muka', $faktur) }}" class="card mb-4 border border-info/40 bg-info/5 p-4 shadow-sm">
                        @csrf
                        <h4 class="mb-1 font-semibold">Pakai Saldo Pelanggan</h4>
                        <p class="mb-3 text-sm text-base-content/60">
                            Saldo pelanggan {{ $faktur->pelanggan?->nama }}: Rp&nbsp;{{ number_format($uangMuka->sum('sisa'), 2, ',', '.') }}
                        </p>
                        <ul class="mb-3 divide-y divide-base-300 rounded-lg border border-base-300 bg-base-100 text-sm">
                            @foreach ($uangMuka as $um)
                                <li class="flex flex-wrap items-start justify-between gap-2 px-3 py-2">
                                    <span class="min-w-0">
                                        <span class="font-mono text-xs">{{ $um->nomor }}</span>
                                        <span class="badge badge-ghost badge-sm ml-1 h-auto">{{ $um->asal === 'RETUR' ? 'Dari retur' : 'Kelebihan bayar' }}</span>
                                        @if ($um->keterangan)
                                            <span class="block break-words text-xs text-base-content/60">{{ $um->keterangan }}</span>
                                        @endif
                                    </span>
                                    <span class="font-semibold">Rp&nbsp;{{ number_format($um->sisa, 2, ',', '.') }}</span>
                                </li>
                            @endforeach
                        </ul>
                        <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
                            <div class="form-control">
                                <label class="label"><span class="label-text">Tanggal</span></label>
                                <input type="date" name="tanggal" max="{{ now()->toDateString() }}" value="{{ today()->format('Y-m-d') }}" required class="input input-bordered input-sm">
                            </div>
                            <div class="form-control md:col-span-2">
                                <label class="label"><span class="label-text">Sumber saldo</span></label>
                                <select name="uang_muka_id" required class="select select-bordered select-sm">
                                    @foreach ($uangMuka as $um)
                                        <option value="{{ $um->id }}">{{ $um->nomor }} &middot; {{ $um->asal === 'RETUR' ? 'retur' : 'kelebihan bayar' }} &middot; sisa Rp&nbsp;{{ number_format($um->sisa, 2, ',', '.') }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-control">
                                <label class="label"><span class="label-text">Jumlah dipakai</span></label>
                                <input type="number" step="0.01" min="0.01" name="jumlah" data-money-input
                                    value="{{ min((float) $faktur->sisa_tagihan, (float) $uangMuka->sum('sisa')) }}" required class="input input-bordered input-sm">
                            </div>
                        </div>
                        <div class="mt-3">
                            <button type="submit" class="btn btn-info btn-sm">Pakai Saldo</button>
                        </div>
                    </form>
                @endif
                <form method="POST" action="{{ route('faktur-penjualan.bayar', $faktur) }}" class="card mb-4 border border-base-300 bg-base-100 p-4 shadow-sm">
                    @csrf
                    <h4 class="mb-3 font-semibold">Terima Pembayaran</h4>
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
                        <div class="form-control">
                            <label class="label"><span class="label-text">Tanggal</span></label>
                            <input type="date" name="tanggal" max="{{ now()->toDateString() }}" value="{{ today()->format('Y-m-d') }}" required class="input input-bordered input-sm">
                        </div>
                        <div class="form-control">
                            <label class="label"><span class="label-text">Akun Kas/Bank</span></label>
                            <select name="coa_kas_bank_id" required class="select select-bordered select-sm">
                                <option value="">Pilih akun</option>
                                @foreach ($kasBank as $akun)
                                    <option value="{{ $akun->id }}">{{ $akun->kode_akun }} &middot; {{ $akun->nama_akun }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-control">
                            <label class="label"><span class="label-text">Jumlah</span></label>
                            <input type="number" step="0.01" min="0.01" name="jumlah" data-money-input value="{{ $faktur->sisa_tagihan }}" required class="input input-bordered input-sm">
                            <span class="label-text-alt mt-1 text-base-content/60">Kelebihan bayar otomatis disimpan sebagai saldo pelanggan.</span>
                        </div>
                        <div class="form-control">
                            <label class="label"><span class="label-text">Referensi</span></label>
                            <input type="text" name="referensi" class="input input-bordered input-sm">
                        </div>
                    </div>
                    <div class="mt-3"><button type="submit" class="btn btn-primary btn-sm">Catat Penerimaan</button></div>
                </form>
            @endif
        @endcan

        <div class="card border border-base-300 bg-base-100 shadow-sm">
            <div class="border-b border-base-300 p-4"><h4 class="font-semibold">Riwayat Penerimaan</h4></div>
            <div class="overflow-x-auto p-4">
                <table class="table table-sm tabel-tumpuk">
                    <thead><tr><th>Nomor</th><th>Tanggal</th><th>Akun</th><th>Referensi</th><th class="text-end">Jumlah</th></tr></thead>
                    <tbody>
                        @forelse ($faktur->pembayaran as $bayar)
                            <tr>
                                <td class="font-mono text-xs" data-label="Nomor">{{ $bayar->nomor }}</td>
                                <td data-label="Tanggal">{{ $bayar->tanggal?->format('d-m-Y') }}</td>
                                <td data-label="Akun">{{ $bayar->kasBank?->nama_akun }}</td>
                                <td class="text-xs" data-label="Referensi">{{ $bayar->referensi ?: '-' }}</td>
                                <td class="text-end" data-label="Jumlah"><x-angka :n="$bayar->jumlah" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-4 text-center text-base-content/50">Belum ada penerimaan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
