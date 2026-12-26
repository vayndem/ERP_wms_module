@extends('layouts.app')

@section('content')
    <div class="content-page">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-2xl font-bold">Perintah Kerja {{ $pesanan->nomor }}</h3>
                <p class="text-base-content/60">
                    {{ $pesanan->pesananPenjualan?->pelanggan?->nama }} &middot;
                    {{ $pesanan->bahanHasil?->nama }} &middot;
                    pesanan <span class="font-mono">{{ $pesanan->pesananPenjualan?->nomor }}</span>
                    <span class="badge {{ $pesanan->status === 'DITUTUP' ? 'badge-success' : ($pesanan->status === 'SELESAI' ? 'badge-info' : 'badge-warning') }}"><x-kode :nilai="$pesanan->status" /></span>
                </p>
            </div>
            <div class="flex gap-2">
                @can('rilis', $pesanan)
                    @if ($pesanan->status === \App\Models\DataPesanan::DRAFT)
                        <form method="POST" action="{{ route('data-pesanan.rilis', $pesanan) }}">
                            @csrf
                            <button type="submit" class="btn btn-primary btn-sm">Rilis</button>
                        </form>
                    @endif
                @endcan
                @can('batalkan', $pesanan)
                    @if (! $pesanan->sudahSelesai() && $pesanan->status !== \App\Models\DataPesanan::DIBATALKAN)
                        <form method="POST" action="{{ route('data-pesanan.batalkan', $pesanan) }}">
                            @csrf
                            <button type="submit" class="btn btn-ghost btn-sm">Batalkan</button>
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

        <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-lg border border-base-300 p-4">
                <div class="text-xs uppercase text-base-content/60">Rencana / Selesai / Terkirim</div>
                <div class="text-xl font-bold">
                    {{ number_format($pesanan->jumlah_rencana, 0, ',', '.') }} /
                    {{ number_format($pesanan->jumlah_selesai, 0, ',', '.') }} /
                    {{ number_format($pesanan->jumlah_terkirim, 0, ',', '.') }}
                </div>
            </div>
            @can('lihatHarga')
            <div class="rounded-lg border border-base-300 p-4">
                <div class="text-xs uppercase text-base-content/60">Biaya Terserap</div>
                <div class="text-xl font-bold"><x-angka :n="$totalBiaya" /></div>
            </div>
            <div class="rounded-lg border border-base-300 p-4">
                <div class="text-xs uppercase text-base-content/60">Harga Pokok per Unit</div>
                <div class="text-xl font-bold">
                    {{ $pesanan->sudahSelesai() ? "Rp\u{00A0}" . number_format($pesanan->biaya_per_unit, 2, ',', '.') : 'belum dikunci' }}
                </div>
            </div>
            <div class="rounded-lg border border-info/40 bg-info/5 p-4">
                <div class="text-xs uppercase text-base-content/60">Saldo Barang Dalam Proses</div>
                <div class="text-xl font-bold text-info"><x-angka :n="$saldoWip" /></div>
            </div>
            @endcan
        </div>

        @can('selesaikan', $pesanan)
            @if ($pesanan->status === \App\Models\DataPesanan::DIRILIS)
                <form method="POST" action="{{ route('data-pesanan.selesaikan', $pesanan) }}" class="card mb-4 border border-base-300 bg-base-100 p-4 shadow-sm">
                    @csrf
                    <h4 class="mb-3 font-semibold">Laporkan Selesai</h4>
                    <div class="alert alert-warning mb-3">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                        <span>Setelah dilaporkan selesai, harga pokok per unit dikunci dan <strong>perintah kerja ini tidak dapat lagi menerima biaya</strong>. Pastikan seluruh pemakaian barang dan biaya jasa sudah tercatat.</span>
                    </div>
                    <div class="flex flex-wrap items-end gap-3">
                        <div class="form-control">
                            <label class="label"><span class="label-text">Jumlah Hasil Produksi</span></label>
                            <input type="number" data-money-input data-quantity data-decimals="6" step="0.000001" min="0.000001" name="jumlah_selesai" value="{{ $pesanan->jumlah_rencana }}" required class="input input-bordered input-sm">
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm">Laporkan Selesai</button>
                    </div>
                </form>
            @endif
        @endcan

        @can('catatJamKerja', $pesanan)
            @if ($pesanan->menerimaBiaya())
                <form method="POST" action="{{ route('data-pesanan.jam-kerja', $pesanan) }}"
                    class="card mb-4 border border-base-300 bg-base-100 p-4 shadow-sm">
                    @csrf
                    <h4 class="mb-1 font-semibold">Catat Jam Kerja</h4>
                    <p class="mb-3 text-sm text-base-content/60">
                        Jam dikalikan tarif pusat kerjanya, lalu langsung diserap ke barang dalam proses perintah kerja ini.
                    </p>
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
                        <div class="form-control">
                            <label class="label"><span class="label-text">Tanggal</span></label>
                            <input type="date" name="tanggal" value="{{ today()->format('Y-m-d') }}" required class="input input-bordered input-sm">
                        </div>
                        <div class="form-control">
                            <label class="label"><span class="label-text">Pusat kerja</span></label>
                            <select name="pusat_kerja_id" required class="select select-bordered select-sm">
                                <option value="">Pilih pusat kerja</option>
                                @foreach ($pusatKerja as $pk)
                                    <option value="{{ $pk->id }}">
                                        {{ $pk->kode }} &middot; {{ $pk->nama }}
                                        @if ($pk->tarifBelumDiisi())
                                            (tarif belum diisi)
                                        @elsecan('lihatHarga')
                                            (TK {{ \App\Support\Rupiah::angka($pk->tarif_tenaga_kerja_per_jam) }} + OH {{ \App\Support\Rupiah::angka($pk->tarif_overhead_per_jam) }})
                                        @endif
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-control">
                            <label class="label"><span class="label-text">Jam</span></label>
                            <input type="number" data-money-input data-quantity step="0.01" min="0.01" name="jam" required class="input input-bordered input-sm">
                        </div>
                        <div class="form-control">
                            <label class="label"><span class="label-text">Keterangan</span></label>
                            <input type="text" name="keterangan" maxlength="255" class="input input-bordered input-sm">
                        </div>
                    </div>
                    <div class="mt-3"><button type="submit" class="btn btn-primary btn-sm">Serap ke WIP</button></div>
                </form>
            @endif
        @endcan

        <div class="card mb-4 border border-base-300 bg-base-100 shadow-sm">
            <div class="border-b border-base-300 p-4">
                <h4 class="font-semibold">Jam Kerja Terserap</h4>
                <p class="text-sm text-base-content/60">
                    {{ number_format($serapan['total_jam'], 2, ',', '.') }} jam
                    @can('lihatHarga')
                    &middot; tenaga kerja Rp&nbsp;{{ number_format($serapan['total_tenaga_kerja'], 2, ',', '.') }} &middot;
                    overhead Rp&nbsp;{{ number_format($serapan['total_overhead'], 2, ',', '.') }}
                    @endcan
                </p>
            </div>
            <div class="overflow-x-auto">
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th>Nomor</th><th>Tanggal</th><th>Pusat Kerja</th>
                            <th class="text-end">Jam</th>
                            @can('lihatHarga')<th class="text-end">Tenaga Kerja</th><th class="text-end">Overhead</th>@endcan<th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($serapan['baris'] as $jk)
                            <tr>
                                <td class="font-mono text-xs">{{ $jk->nomor }}</td>
                                <td>{{ $jk->tanggal?->format('d-m-Y') }}</td>
                                <td>{{ $jk->pusatKerja?->nama }}</td>
                                <td class="text-end">{{ number_format($jk->jam, 2, ',', '.') }}</td>
                                @can('lihatHarga')
                                <td class="text-end">Rp&nbsp;{{ number_format($jk->biaya_tenaga_kerja, 2, ',', '.') }}</td>
                                <td class="text-end">Rp&nbsp;{{ number_format($jk->biaya_overhead, 2, ',', '.') }}</td>
                                @endcan
                                <td class="text-end">
                                    @can('catatJamKerja', $pesanan)
                                        @if ($pesanan->menerimaBiaya())
                                            <form method="POST" action="{{ route('data-pesanan.jam-kerja.hapus', [$pesanan, $jk]) }}"
                                                x-data @submit.prevent="AppAlert.confirm('Tarik kembali serapan {{ $jk->nomor }}?').then(r => r.isConfirmed && $el.submit())">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-ghost btn-xs text-error wms-ikon" data-tip="Tarik" aria-label="Tarik"><i class="ri-download-2-line" aria-hidden="true"></i></button>
                                            </form>
                                        @endif
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ auth()->user()->can('lihatHarga') ? 7 : 5 }}" class="py-4 text-center text-base-content/50">Belum ada jam kerja yang diserap ke perintah kerja ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mb-4 border border-base-300 bg-base-100 shadow-sm">
            <div class="border-b border-base-300 p-4"><h4 class="font-semibold">Biaya yang Terserap</h4></div>
            <div class="overflow-x-auto p-4">
                <table class="table table-sm">
                    <thead><tr><th>Sumber</th><th>Tanggal</th><th>Keterangan</th>@can('lihatHarga')<th class="text-end">Nilai</th>@endcan</tr></thead>
                    <tbody>
                        @forelse ($pesanan->biaya as $biaya)
                            <tr>
                                <td><span class="badge badge-ghost badge-sm">{{ $biaya->sumber }}</span></td>
                                <td>{{ $biaya->tanggal?->format('d-m-Y') }}</td>
                                <td>{{ $biaya->keterangan ?: '-' }}</td>
                                @can('lihatHarga')<td class="text-end"><x-angka :n="$biaya->nilai" /></td>@endcan
                            </tr>
                        @empty
                            <tr><td colspan="{{ auth()->user()->can('lihatHarga') ? 4 : 3 }}" class="py-4 text-center text-base-content/50">Belum ada biaya yang terserap.</td></tr>
                        @endforelse
                    </tbody>
                    @can('lihatHarga')
                    <tfoot>
                        <tr class="bg-base-200/40 font-bold">
                            <td colspan="3" class="text-end">Total</td>
                            <td class="text-end"><x-angka :n="$totalBiaya" /></td>
                        </tr>
                    </tfoot>
                    @endcan
                </table>
            </div>
            <div class="px-4 pb-4 text-xs text-base-content/50">
                Saldo barang dalam proses dihitung dari baris-baris di atas, bukan dari angka yang disimpan terpisah &mdash; sehingga tidak bisa melenceng diam-diam dari buku besar.
            </div>
        </div>

        @if ($pesanan->sudahSelesai())
            <div class="alert alert-info">
                <i class="fa-solid fa-circle-info"></i>
                <span>
                    Hasil produksi tidak dibukukan sebagai stok barang jadi. Nilainya tetap duduk di Barang Dalam Proses sampai dikirim,
                    dan setiap pengiriman melepasnya @can('lihatHarga') sebesar {{ number_format($pesanan->biaya_per_unit, 2, ',', '.') }} per unit @else per unit @endcan ke Beban Pokok Penjualan.
                </span>
            </div>
        @endif
    </div>
@endsection
