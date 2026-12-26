@extends('layouts.app')

@section('content')
    <div class="content-page">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-2xl font-bold">Varians Pemakaian Material</h3>
                <p class="text-base-content/60">
                    Pemakaian aktual perintah kerja dibandingkan dengan BOM aktif bahan hasilnya.
                </p>
            </div>
            @if ($pesanan)
                <div class="flex flex-wrap gap-2">
                    <div class="wms-ekspor">
                        <a aria-label="Unduh PDF" href="{{ route('varians-pemakaian.pdf', request()->query()) }}" class="btn btn-outline btn-sm">
                            <i class="fa-solid fa-file-pdf"></i> <span class="wms-teks">PDF</span></a>
                        <a aria-label="Unduh Excel" href="{{ route('varians-pemakaian.excel', request()->query()) }}" class="btn btn-outline btn-sm">
                            <i class="fa-solid fa-file-excel"></i> <span class="wms-teks">Excel</span></a>
                    </div>
                </div>
            @endif
        </div>

        <div class="card mb-4 border border-base-300 bg-base-100 shadow-sm">
            <form method="GET" class="flex flex-wrap items-end gap-3 p-4">
                <div class="form-control w-full min-w-0 sm:w-80">
                    <label class="label"><span class="label-text text-xs font-semibold uppercase">Perintah Kerja</span></label>
                    <select name="pesanan" class="select select-bordered select-sm" data-app-picker>
                        <option value="">Pilih perintah kerja</option>
                        @foreach ($pilihan as $item)
                            <option value="{{ $item->id }}" @selected($pesanan && $pesanan->id === $item->id)>
                                {{ $item->nomor }} &middot; {{ $item->bahanHasil?->nama }} &middot; <x-kode :nilai="$item->status" />
                            </option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Tampilkan</button>
            </form>
        </div>

        @if ($pesanan && $varians)
            @if (!$varians['bom'])
                <div class="alert alert-warning mb-4">
                    <i class="fa-solid fa-circle-info"></i>
                    <span>
                        Bahan hasil perintah kerja ini belum punya BOM aktif, jadi hanya pemakaian aktual yang bisa ditampilkan.
                        Tidak ada standar untuk dibandingkan.
                    </span>
                </div>
            @else
                <div @class(['mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2', 'lg:grid-cols-4' => auth()->user()->can('lihatHarga')])>
                    <div class="card border border-base-300 bg-base-100 p-4 shadow-sm">
                        <div class="text-xs uppercase text-base-content/60">BOM</div>
                        <div class="mt-1 font-bold">{{ $varians['bom']->kode }}</div>
                    </div>
                    <div class="card border border-base-300 bg-base-100 p-4 shadow-sm">
                        <div class="text-xs uppercase text-base-content/60">Basis Perhitungan</div>
                        <div class="mt-1 font-bold">{{ rtrim(rtrim(number_format($varians['basis'], 4, ',', '.'), '0'), ',') }}</div>
                    </div>
                    @can('lihatHarga')
                    <div class="card border border-base-300 bg-base-100 p-4 shadow-sm">
                        <div class="text-xs uppercase text-base-content/60">Nilai Standar</div>
                        <div class="mt-1 font-bold"><x-angka :n="$varians['total']['nilai_standar']" /></div>
                    </div>
                    <div class="card border border-base-300 bg-base-100 p-4 shadow-sm">
                        <div class="text-xs uppercase text-base-content/60">Selisih Nilai</div>
                        <div class="mt-1 font-bold {{ $varians['total']['selisih_nilai'] > 0 ? 'text-error' : 'text-success' }}">
                            <x-angka :n="$varians['total']['selisih_nilai']" />
                        </div>
                    </div>
                    @endcan
                </div>
            @endif

            <div class="card mb-4 border border-base-300 bg-base-100 shadow-sm">
                <div class="border-b border-base-300 p-4">
                    <h4 class="font-semibold">{{ $pesanan->nomor }} &middot; {{ $pesanan->bahanHasil?->nama }}</h4>
                </div>
                <div class="overflow-x-auto p-4">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Bahan</th>
                                <th class="text-end">Standar</th>
                                <th class="text-end">Aktual</th>
                                <th class="text-end">Selisih</th>
                                @can('lihatHarga')
                                <th class="text-end">Harga Acuan</th>
                                <th class="text-end">Nilai Standar</th>
                                <th class="text-end">Nilai Aktual</th>
                                <th class="text-end">Selisih Nilai</th>
                                @endcan
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($varians['baris'] as $baris)
                                <tr>
                                    <td>{{ $baris['bahan'] }}</td>
                                    <td class="text-end">{{ $baris['standar'] === null ? '-' : rtrim(rtrim(number_format($baris['standar'], 6, ',', '.'), '0'), ',') }}</td>
                                    <td class="text-end">{{ rtrim(rtrim(number_format($baris['aktual'], 6, ',', '.'), '0'), ',') }}</td>
                                    <td class="text-end">{{ $baris['selisih'] === null ? '-' : rtrim(rtrim(number_format($baris['selisih'], 6, ',', '.'), '0'), ',') }}</td>
                                    @can('lihatHarga')
                                <td class="text-end">{{ $baris['harga_acuan'] === null ? '-' : \App\Support\Rupiah::angka($baris['harga_acuan']) }}</td>
                                    <td class="text-end">{{ $baris['nilai_standar'] === null ? '-' : \App\Support\Rupiah::angka($baris['nilai_standar']) }}</td>
                                    <td class="text-end">{{ \App\Support\Rupiah::angka($baris['nilai_aktual']) }}</td>
                                    <td class="text-end {{ ($baris['selisih_nilai'] ?? 0) > 0 ? 'text-error' : '' }}">
                                        {{ $baris['selisih_nilai'] === null ? '-' : \App\Support\Rupiah::angka($baris['selisih_nilai']) }}
                                    </td>
                                @endcan
                                    <td>
                                        <span class="badge badge-sm {{ $baris['status'] === 'BOROS' ? 'badge-error' : ($baris['status'] === 'SESUAI' ? 'badge-success' : 'badge-ghost') }}">
                                            <x-kode :nilai="$baris['status']" />
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="{{ auth()->user()->can('lihatHarga') ? 9 : 5 }}" class="py-6 text-center text-base-content/50">Perintah kerja ini belum menyerap pemakaian material.</td></tr>
                            @endforelse
                        </tbody>
                        @can('lihatHarga')
                        @if (count($varians['baris']) && $varians['bom'])
                        <tfoot>
                            <tr class="font-bold">
                                <td colspan="5" class="text-end max-md:!hidden">Total</td>
                                <td class="text-end" data-label="Total Nilai Standar">{{ \App\Support\Rupiah::angka($varians['total']['nilai_standar']) }}</td>
                                <td class="text-end" data-label="Total Nilai Aktual">{{ \App\Support\Rupiah::angka($varians['total']['nilai_aktual']) }}</td>
                                <td class="text-end" data-label="Total Selisih Nilai">{{ \App\Support\Rupiah::angka($varians['total']['selisih_nilai']) }}</td>
                                <td class="max-md:!hidden"></td>
                            </tr>
                        </tfoot>
                        @if (collect($varians['baris'])->contains(fn ($b) => $b['selisih_nilai'] === null))
                        <caption class="caption-bottom pt-2 text-left text-xs text-base-content/70">Total Selisih Nilai ikut menghitung nilai pemakaian bahan di luar BOM.</caption>
                        @endif
                        @endif
                        @endcan
                    </table>
                </div>
            </div>
        @endif

        <div class="card border border-base-300 bg-base-100 shadow-sm">
            <div class="border-b border-base-300 p-4">
                <h4 class="font-semibold">Ringkasan Perintah Kerja Terakhir</h4>
            </div>
            <div class="overflow-x-auto p-4">
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th>Perintah Kerja</th>
                            <th>Bahan Hasil</th>
                            <th>Status</th>
                            <th>BOM</th>
                            @can('lihatHarga')
                                <th class="text-end">Nilai Standar</th>
                            <th class="text-end">Nilai Aktual</th>
                            <th class="text-end">Selisih</th>
                                @endcan
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($ringkasan as $baris)
                            <tr>
                                <td class="font-mono text-xs">{{ $baris['nomor'] }}</td>
                                <td>{{ $baris['bahan_hasil'] }}</td>
                                <td><span class="badge badge-ghost badge-sm"><x-kode :nilai="$baris['status']" /></span></td>
                                <td>
                                    @if ($baris['punya_bom'])
                                        <span class="badge badge-success badge-sm">Ada</span>
                                    @else
                                        <span class="badge badge-warning badge-sm">Belum ada</span>
                                    @endif
                                </td>
                                @can('lihatHarga')
                                <td class="text-end">{{ \App\Support\Rupiah::angka($baris['nilai_standar']) }}</td>
                                <td class="text-end">{{ \App\Support\Rupiah::angka($baris['nilai_aktual']) }}</td>
                                <td class="text-end {{ $baris['punya_bom'] && $baris['selisih_nilai'] > 0 ? 'text-error' : '' }}">
                                    {{ $baris['punya_bom'] ? \App\Support\Rupiah::angka($baris['selisih_nilai']) : '-' }}
                                </td>
                                @endcan
                                <td class="text-end">
                                    <a href="{{ route('varians-pemakaian.index', ['pesanan' => $baris['pesanan_id']]) }}"
                                        class="btn btn-ghost btn-xs wms-ikon" data-tip="Rincian" aria-label="Rincian"><i class="ri-eye-line" aria-hidden="true"></i></a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ auth()->user()->can('lihatHarga') ? 8 : 5 }}" class="py-6 text-center text-base-content/50">Belum ada perintah kerja.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
