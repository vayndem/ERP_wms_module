@extends('layouts.app')

@section('content')
    <div class="content-page">
        <div class="mb-4">
            <h3 class="text-2xl font-bold">Data Pelaporan Pajak (Coretax DJP)</h3>
            <p class="text-base-content/60">
                Faktur pajak keluaran dan bukti potong unifikasi untuk satu masa pajak, siap dipetakan ke template impor Coretax.
            </p>
        </div>

        <div class="alert alert-warning mb-4">
            <i class="fa-solid fa-triangle-exclamation"></i>
            <div>
                <div class="font-semibold">Verifikasi layout sebelum dipakai melapor.</div>
                <div class="text-sm">
                    Sejak 1 Januari 2025 Coretax hanya menerima <strong>XML</strong>; CSV e-Faktur lama sudah tidak dipakai.
                    Nama elemen XML di halaman ini disusun dari data yang DJP butuhkan, bukan disalin dari berkas resmi.
                    Cocokkan dulu dengan <strong>{{ $templateAcuan }}</strong> dan <strong>{{ $converterAcuan }}</strong>
                    dari laman Template XML dan Converter DJP sebelum file ini diunggah.
                </div>
            </div>
        </div>

        <form method="GET" class="card mb-4 border border-base-300 bg-base-100 p-4 shadow-sm">
            <div class="flex flex-wrap items-end gap-3">
                <div class="form-control">
                    <label class="label"><span class="label-text">Masa pajak</span></label>
                    <input type="month" name="masa" value="{{ $masa }}" class="input input-bordered input-sm">
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Tampilkan</button>
                <a href="{{ route('laporan-pajak-djp.xml', ['masa' => $masa]) }}" class="btn btn-outline btn-sm">Unduh XML Faktur Keluaran</a>
            </div>
        </form>

        <div class="stats stats-vertical mb-4 w-full border border-base-300 bg-base-100 shadow-sm xl:stats-horizontal">
            <div class="stat">
                <div class="stat-title">Total DPP</div>
                <div class="stat-value text-xl">Rp&nbsp;{{ number_format($total_dpp_setelah_retur ?? $total_dpp, 2, ',', '.') }}</div>
                @if (abs((float) ($total_dpp_retur ?? 0)) >= 0.005)
                    <div class="stat-desc whitespace-normal">Faktur Rp&nbsp;{{ number_format($total_dpp, 2, ',', '.') }} &middot; retur Rp&nbsp;{{ number_format($total_dpp_retur, 2, ',', '.') }}</div>
                @endif
            </div>
            <div class="stat">
                <div class="stat-title">PPN Keluaran</div>
                <div class="stat-value text-xl">Rp&nbsp;{{ number_format($total_ppn_setelah_retur ?? $total_ppn, 2, ',', '.') }}</div>
                @if (abs((float) ($total_ppn_retur ?? 0)) >= 0.005)
                    <div class="stat-desc whitespace-normal">Faktur Rp&nbsp;{{ number_format($total_ppn, 2, ',', '.') }} &middot; retur Rp&nbsp;{{ number_format($total_ppn_retur, 2, ',', '.') }}</div>
                @endif
            </div>
            <div class="stat">
                <div class="stat-title">PPh Dipotong</div>
                <div class="stat-value text-xl">Rp&nbsp;{{ number_format($total_pph, 2, ',', '.') }}</div>
            </div>
            <div class="stat {{ $faktur_belum_siap + $bupot_belum_siap > 0 ? 'bg-error/5' : '' }}">
                <div class="stat-title">Belum Siap Lapor</div>
                <div class="stat-value text-xl {{ $faktur_belum_siap + $bupot_belum_siap > 0 ? 'text-error' : '' }}">{{ $faktur_belum_siap + $bupot_belum_siap }} dokumen</div>
            </div>
        </div>

        <div class="card mb-4 border border-base-300 bg-base-100 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-base-300 p-4">
                <h4 class="font-semibold">Pemeriksaan Kepatuhan Data Pajak</h4>
                @if ($kepatuhan['total'] === 0)
                    <span class="badge badge-success badge-sm">tidak ada temuan</span>
                @else
                    <span class="badge badge-warning badge-sm">{{ $kepatuhan['total'] }} temuan</span>
                @endif
            </div>
            <div class="grid grid-cols-1 gap-2 p-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($kepatuhan['ringkasan'] as $kategori => $jumlah)
                    <div class="flex items-center justify-between rounded-lg border {{ $jumlah > 0 ? 'border-warning/40 bg-warning/5' : 'border-base-300' }} px-3 py-2 text-sm">
                        <x-kode :nilai="$kategori" class="min-w-0 text-xs" />
                        <span class="shrink-0 pl-2 font-bold">{{ $jumlah }}</span>
                    </div>
                @endforeach
            </div>
            @if ($kepatuhan['total'] > 0)
                <div class="overflow-x-auto">
                    <table class="table table-sm tabel-tumpuk">
                        <thead><tr><th>Kategori</th><th>Dokumen</th><th>Nomor</th><th>Pihak</th><th>Keterangan</th></tr></thead>
                        <tbody>
                            @foreach ($kepatuhan['temuan'] as $temuan)
                                <tr>
                                    <td data-label="Kategori"><div class="min-w-0"><x-kode :nilai="$temuan['kategori']" /></div></td>
                                    <td data-label="Dokumen">{{ $temuan['dokumen'] }}</td>
                                    <td data-label="Nomor" class="font-mono text-xs">{{ (require resource_path('label-kode.php'))[$temuan['nomor']] ?? ($temuan['nomor'] ?: '-') }}</td>
                                    <td data-label="Pihak">{{ $temuan['pihak'] ?: '-' }}</td>
                                    <td data-label="Keterangan">{{ $temuan['keterangan'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @isset($ppnMasukan)
            <div class="stats stats-vertical mb-4 w-full border border-base-300 bg-base-100 shadow-sm md:stats-horizontal">
                <div class="stat">
                    <div class="stat-title whitespace-normal">PPN Masukan bisa dikreditkan</div>
                    <div class="stat-value text-xl">Rp&nbsp;{{ number_format(data_get($ppnMasukan, 'bisa_dikreditkan', 0), 2, ',', '.') }}</div>
                    @if ((float) data_get($ppnMasukan, 'faktur_pengganti', 0) != 0)
                        <div class="stat-desc whitespace-normal">Faktur Pajak pengganti Rp&nbsp;{{ number_format(data_get($ppnMasukan, 'faktur_pengganti'), 2, ',', '.') }}</div>
                    @endif
                    @if ((float) data_get($ppnMasukan, 'retur', 0) != 0)
                        <div class="stat-desc whitespace-normal">Retur Rp&nbsp;{{ number_format(data_get($ppnMasukan, 'retur'), 2, ',', '.') }} &middot; setelah retur Rp&nbsp;{{ number_format(data_get($ppnMasukan, 'bisa_dikreditkan_setelah_retur', 0), 2, ',', '.') }}</div>
                    @endif
                </div>
                <div class="stat">
                    <div class="stat-title whitespace-normal">PPN Masukan belum bisa dikreditkan</div>
                    <div class="stat-value text-xl">Rp&nbsp;{{ number_format(data_get($ppnMasukan, 'belum_bisa_dikreditkan_setelah_retur', 0), 2, ',', '.') }}</div>
                    <div class="stat-desc whitespace-normal">Nomor faktur pajaknya belum diisi.</div>
                    @if ((float) data_get($ppnMasukan, 'retur_belum_bernomor', 0) != 0)
                        <div class="stat-desc whitespace-normal">Sebelum retur Rp&nbsp;{{ number_format(data_get($ppnMasukan, 'belum_bisa_dikreditkan', 0), 2, ',', '.') }} &middot; retur Rp&nbsp;{{ number_format(data_get($ppnMasukan, 'retur_belum_bernomor'), 2, ',', '.') }}</div>
                    @endif
                </div>
            </div>
        @endisset

        @isset($fakturTanpaNomor)
            <div class="card mb-4 border border-base-300 bg-base-100 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-base-300 p-4">
                    <h4 class="font-semibold">Faktur Belum Bernomor Pajak</h4>
                    <span class="badge badge-sm {{ count($fakturTanpaNomor) ? 'badge-warning' : 'badge-success' }}">{{ count($fakturTanpaNomor) }} faktur</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="table table-sm tabel-tumpuk">
                        <thead><tr><th>Jenis</th><th>Nomor</th><th>Tanggal</th><th>Pihak</th><th class="text-end">PPN</th><th>Keterangan</th></tr></thead>
                        <tbody>
                            @forelse ($fakturTanpaNomor as $belum)
                                <tr>
                                    <td data-label="Jenis">{{ data_get($belum, 'jenis') === 'PEMBELIAN' ? 'Pembelian' : 'Penjualan' }}</td>
                                    <td data-label="Nomor" class="font-mono text-xs">{{ data_get($belum, 'nomor') }}</td>
                                    <td data-label="Tanggal">{{ \Illuminate\Support\Carbon::parse(data_get($belum, 'tanggal'))->format('d/m/Y') }}</td>
                                    <td data-label="Pihak">{{ data_get($belum, 'pihak') ?: '-' }}</td>
                                    <td data-label="PPN" class="text-end">Rp&nbsp;{{ number_format(data_get($belum, 'ppn', 0), 2, ',', '.') }}</td>
                                    <td data-label="Keterangan">@include('partials.status-nomor-pajak', ['status' => data_get($belum, 'terlambat') ? 'TERLAMBAT' : 'MENUNGGU_NOMOR'])</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="py-4 text-center text-base-content/60">Semua faktur ber-PPN masa ini sudah bernomor.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endisset

        @isset($rekonsiliasiPpnKeluaran)
            <div class="card mb-4 border border-base-300 bg-base-100 shadow-sm">
                <div class="border-b border-base-300 p-4"><h4 class="font-semibold">Rekonsiliasi PPN Keluaran</h4></div>
                <dl class="divide-y divide-base-300 px-4 text-sm">
                    @foreach ([
                        'PPN dari faktur' => $rekonsiliasiPpnKeluaran['ppn_faktur'],
                        'Retur yang dilaporkan' => $rekonsiliasiPpnKeluaran['ppn_retur_dilaporkan'],
                        'PPN untuk SPT' => $rekonsiliasiPpnKeluaran['ppn_spt'],
                        'PPN menurut buku besar' => $rekonsiliasiPpnKeluaran['ppn_buku_besar'],
                        'Selisih' => $rekonsiliasiPpnKeluaran['selisih'],
                    ] as $label => $nilai)
                        <div class="flex flex-wrap justify-between gap-2 py-2 {{ $label === 'Selisih' ? (abs((float) $nilai) > 0.005 ? 'font-bold text-error' : 'font-bold text-success') : '' }}">
                            <dt>{{ $label }}</dt>
                            <dd>Rp&nbsp;{{ number_format($nilai, 2, ',', '.') }}</dd>
                        </div>
                    @endforeach
                </dl>
                <p class="border-t border-base-300 p-4 text-sm text-base-content/60">
                    DPP setelah retur Rp&nbsp;{{ number_format($total_dpp_setelah_retur ?? 0, 2, ',', '.') }} &middot; PPN setelah retur Rp&nbsp;{{ number_format($total_ppn_setelah_retur ?? 0, 2, ',', '.') }}
                </p>
                @if (! empty($rekonsiliasiPpnKeluaran['penjelasan']))
                    <div class="border-t border-base-300 p-4">
                        <h5 class="mb-2 font-semibold">Asal selisih</h5>
                        <div class="overflow-x-auto">
                            <table class="table table-sm tabel-tumpuk">
                                <thead><tr><th>Dokumen</th><th>Tanggal jurnal</th><th>Alasan</th><th class="text-end">PPN SPT</th><th class="text-end">PPN buku besar</th><th class="text-end">Selisih</th></tr></thead>
                                <tbody>
                                    @foreach ($rekonsiliasiPpnKeluaran['penjelasan'] as $sebab)
                                        <tr>
                                            <td data-label="Dokumen"><div class="min-w-0"><x-kode :nilai="data_get($sebab, 'jenis')" /> <span class="block font-mono text-xs">{{ data_get($sebab, 'nomor') }}</span></div></td>
                                            <td data-label="Tanggal jurnal">{{ data_get($sebab, 'tanggal_jurnal') ? \Illuminate\Support\Carbon::parse(data_get($sebab, 'tanggal_jurnal'))->format('d/m/Y') : '-' }}</td>
                                            <td data-label="Alasan" class="md:min-w-48">{{ data_get($sebab, 'alasan') }}</td>
                                            <td data-label="PPN SPT" class="whitespace-nowrap text-end">Rp&nbsp;{{ number_format(data_get($sebab, 'ppn_spt', 0), 2, ',', '.') }}</td>
                                            <td data-label="PPN buku besar" class="whitespace-nowrap text-end">Rp&nbsp;{{ number_format(data_get($sebab, 'ppn_buku', 0), 2, ',', '.') }}</td>
                                            <td data-label="Selisih" class="whitespace-nowrap text-end">Rp&nbsp;{{ number_format(data_get($sebab, 'selisih', 0), 2, ',', '.') }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr><td colspan="5" class="text-end font-bold max-md:!hidden">Jumlah selisih</td><td data-label="Jumlah selisih" class="whitespace-nowrap text-end font-bold">Rp&nbsp;{{ number_format(collect($rekonsiliasiPpnKeluaran['penjelasan'])->sum('selisih'), 2, ',', '.') }}</td></tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                @endif
            </div>
        @endisset

        @if (! empty($ppnMasukan['rincian']))
            @php
                $masukan = $ppnMasukan['rincian'];
                $kelompokMasukan = [
                    'Faktur pembelian' => collect($masukan['faktur'] ?? []),
                    'Retur' => collect($masukan['retur'] ?? []),
                    'Faktur Pajak pengganti' => collect($masukan['faktur_pengganti'] ?? []),
                    'PPN impor' => collect($masukan['impor'] ?? []),
                ];
            @endphp
            <div class="card mb-4 border border-base-300 bg-base-100 shadow-sm">
                <div class="border-b border-base-300 p-4"><h4 class="font-semibold">Rincian PPN Masukan</h4></div>
                @if (! empty($ppnMasukan['peringatan']))
                    <div role="alert" class="alert alert-warning m-4 w-auto text-sm"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><span>{{ $ppnMasukan['peringatan'] }}</span></div>
                @endif
                @if (! empty($ppnMasukan['beda_waktu']))
                    <ul class="px-4 pt-4 text-sm">
                        @foreach ($ppnMasukan['beda_waktu'] as $beda)
                            <li class="flex flex-wrap justify-between gap-x-3"><span class="min-w-0 break-words">Beda waktu {{ data_get($beda, 'nomor') }}: {{ data_get($beda, 'keterangan') }}</span><span class="ml-auto whitespace-nowrap">Rp&nbsp;{{ number_format((float) data_get($beda, 'ppn'), 2, ',', '.') }}</span></li>
                        @endforeach
                    </ul>
                @endif
                <div class="overflow-x-auto p-4">
                    <table class="table table-sm tabel-tumpuk">
                        <thead><tr><th>Jenis</th><th>Nomor</th><th>Keterangan</th><th class="text-end">PPN</th></tr></thead>
                        <tbody>
                            @forelse ($kelompokMasukan as $jenis => $daftar)
                                @foreach ($daftar as $baris)
                                    <tr>
                                        <td data-label="Jenis">{{ $jenis }}</td>
                                        <td data-label="Nomor" class="font-mono text-xs">{{ data_get($baris, 'nomor') ?: (data_get($baris, 'nomor_pib') ?: ($jenis === 'PPN impor' ? 'PPN impor lama (tanpa PIB)' : '')) }}</td>
                                        <td data-label="Keterangan">
                                            <div class="min-w-0 break-words">
                                                {{ data_get($baris, 'pihak') }}
                                                @if (data_get($baris, 'keterangan')) <span class="block text-xs">{{ data_get($baris, 'keterangan') }}, {{ \Illuminate\Support\Carbon::parse(data_get($baris, 'tanggal'))->format('d/m/Y') }}</span> @endif
                                                @if (data_get($baris, 'nomor_pib')) <span class="block text-xs">PIB {{ data_get($baris, 'nomor_pib') }}</span> @endif
                                                @if (data_get($baris, 'nomor_faktur')) <span class="block text-xs">Faktur {{ data_get($baris, 'nomor_faktur') }}</span> @endif
                                                @if (data_get($baris, 'nomor_nota_retur')) <span class="block text-xs">Nota retur {{ data_get($baris, 'nomor_nota_retur') }}</span> @endif
                                                @if ($nsfp = data_get($baris, 'no_faktur_pajak') ?: data_get($baris, 'no_faktur_pajak_pengganti')) <span class="block text-xs">FP {{ $nsfp }}</span> @endif
                                                @if ($jenis === 'Faktur pembelian' && ! data_get($baris, 'bisa_dikreditkan')) <span class="badge badge-warning badge-sm h-auto">Belum bisa dikreditkan</span> @endif
                                            </div>
                                        </td>
                                        <td data-label="PPN" class="whitespace-nowrap text-end">Rp&nbsp;{{ number_format(data_get($baris, 'ppn', 0), 2, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            @empty
                            @endforelse
                            @if (collect($kelompokMasukan)->flatten(1)->isEmpty())
                                <tr><td colspan="4" class="py-4 text-center text-base-content/60">Tidak ada PPN Masukan pada masa ini.</td></tr>
                            @endif
                        </tbody>
                        <tfoot>
                            @foreach ([
                                'Faktur bisa dikreditkan' => $kelompokMasukan['Faktur pembelian']->where('bisa_dikreditkan', true)->sum('ppn'),
                                'Faktur Pajak pengganti' => $kelompokMasukan['Faktur Pajak pengganti']->sum('ppn'),
                                'Retur' => $kelompokMasukan['Retur']->where('bisa_dikreditkan', true)->sum('ppn'),
                                'Bisa dikreditkan setelah retur' => data_get($ppnMasukan, 'bisa_dikreditkan_setelah_retur', 0),
                                'Faktur belum bisa dikreditkan' => data_get($ppnMasukan, 'belum_bisa_dikreditkan', 0),
                                'Retur faktur belum bernomor' => data_get($ppnMasukan, 'retur_belum_bernomor', 0),
                                'Belum bisa dikreditkan setelah retur' => data_get($ppnMasukan, 'belum_bisa_dikreditkan_setelah_retur', 0),
                                'PPN impor' => data_get($ppnMasukan, 'impor', 0),
                                'Total PPN Masukan' => data_get($ppnMasukan, 'total_masukan', 0),
                            ] as $label => $nilai)
                                <tr><td colspan="3" class="text-end font-bold max-md:!hidden">{{ $label }}</td><td data-label="{{ $label }}" class="whitespace-nowrap text-end font-bold">Rp&nbsp;{{ number_format($nilai, 2, ',', '.') }}</td></tr>
                            @endforeach
                        </tfoot>
                    </table>
                </div>
            </div>
        @endif

        @foreach (array_filter(['Retur Dilaporkan di Masa Ini' => $returDilaporkan ?? null, 'Retur Belum Bisa Dilaporkan' => $returBelumBisaDilaporkan ?? null], fn ($daftar) => $daftar !== null) as $judul => $daftarRetur)
            <div class="card mb-4 border border-base-300 bg-base-100 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-base-300 p-4">
                    <h4 class="font-semibold">{{ $judul }}</h4>
                    <span class="badge badge-sm badge-ghost">{{ count($daftarRetur) }} retur</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="table table-sm tabel-tumpuk">
                        <thead><tr><th>Retur</th><th>Tanggal</th><th>Faktur</th><th>Pihak</th><th>Nota retur</th><th class="text-end">DPP</th><th class="text-end">PPN</th></tr></thead>
                        <tbody>
                            @forelse ($daftarRetur as $baris)
                                <tr>
                                    <td data-label="Retur" class="font-mono text-xs">{{ data_get($baris, 'nomor') }}</td>
                                    <td data-label="Tanggal">{{ \Illuminate\Support\Carbon::parse(data_get($baris, 'tanggal'))->format('d/m/Y') }}</td>
                                    <td data-label="Faktur" class="font-mono text-xs">{{ data_get($baris, 'nomor_faktur') ?: '-' }}</td>
                                    <td data-label="Pihak">{{ data_get($baris, 'pihak') ?: '-' }}</td>
                                    <td data-label="Nota retur"><div class="min-w-0">
                                        @include('partials.status-nota-retur', ['status' => data_get($baris, 'status_nota')])
                                        @if (data_get($baris, 'nomor_nota_retur'))
                                            <span class="mt-1 block whitespace-nowrap text-xs">{{ data_get($baris, 'nomor_nota_retur') }}</span>
                                        @endif
                                        @if (data_get($baris, 'alasan'))
                                            <span class="mt-1 block min-w-40 text-xs text-base-content/60">{{ data_get($baris, 'alasan') }}</span>
                                        @endif
                                    </div></td>
                                    <td data-label="DPP" class="text-end">Rp&nbsp;{{ number_format(data_get($baris, 'dpp', 0), 2, ',', '.') }}</td>
                                    <td data-label="PPN" class="text-end">Rp&nbsp;{{ number_format(data_get($baris, 'ppn', 0), 2, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="py-4 text-center text-base-content/60">Tidak ada retur.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach

        <div class="card mb-4 border border-base-300 bg-base-100 shadow-sm">
            <div class="border-b border-base-300 p-4"><h4 class="font-semibold">Faktur Pajak Keluaran</h4></div>
            <div class="overflow-x-auto">
                <table class="table table-sm tabel-tumpuk">
                    <thead>
                        <tr>
                            <th>NSFP</th><th>Tanggal</th><th>Pembeli</th><th>NPWP</th>
                            <th class="text-end">DPP</th><th class="text-end">PPN</th><th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($faktur as $baris)
                            <tr>
                                <td data-label="NSFP" class="font-mono text-xs">{{ $baris['nomor_faktur_pajak'] ?: '-' }}</td>
                                <td data-label="Tanggal" class="whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($baris['tanggal'])->format('d/m/Y') }}</td>
                                <td data-label="Pembeli">{{ $baris['nama_pembeli'] }}</td>
                                <td data-label="NPWP" class="font-mono text-xs">{{ $baris['npwp_pembeli'] ?: '-' }}</td>
                                <td data-label="DPP" class="text-end">Rp&nbsp;{{ number_format($baris['dpp'], 2, ',', '.') }}</td>
                                <td data-label="PPN" class="text-end">Rp&nbsp;{{ number_format($baris['ppn'], 2, ',', '.') }}</td>
                                <td data-label="Status"><div class="min-w-0">
                                    @if ($baris['siap_lapor'])
                                        <span class="badge badge-success badge-sm">siap</span>
                                    @else
                                        <span class="badge badge-warning badge-sm h-auto whitespace-normal text-left">{{ $baris['catatan'] }}</span>
                                    @endif
                                </div></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="py-6 text-center text-base-content/50">Tidak ada faktur penjualan terposting pada masa pajak ini.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr><td colspan="4" class="text-end font-bold max-md:!hidden">Total faktur</td><td data-label="Total DPP" class="whitespace-nowrap text-end font-bold">Rp&nbsp;{{ number_format(collect($faktur)->sum('dpp'), 2, ',', '.') }}</td><td data-label="Total PPN" class="whitespace-nowrap text-end font-bold">Rp&nbsp;{{ number_format(collect($faktur)->sum('ppn'), 2, ',', '.') }}</td><td class="max-md:!hidden"></td></tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div class="card border border-base-300 bg-base-100 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-base-300 p-4">
                <div>
                    <h4 class="font-semibold">Pemotongan PPh 23 dan PPh 4(2)</h4>
                    <p class="text-xs text-base-content/60">Dari pembayaran @include('bukti_potong._status-label', ['statusCode' => 'POSTED']) menurut tanggal pembayaran, bukan dari tanggal faktur.</p>
                </div>
                @can('viewAny', App\Models\BuktiPotong::class)
                    <a href="{{ route('bukti-potong.index', ['masa' => $masa]) }}" class="btn btn-outline btn-sm">Kelola Bukti Potong</a>
                @endcan
            </div>
            <div class="overflow-x-auto">
                <table class="table table-sm tabel-tumpuk">
                    <thead>
                        <tr>
                            <th>Pembayaran</th><th>Invoice</th><th>Tgl Bayar</th><th>Lawan Transaksi</th><th>NPWP</th>
                            <th>Jenis</th><th class="text-end">DPP</th><th class="text-end">PPh</th><th>Bukti Potong</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($bupot as $baris)
                            <tr>
                                <td data-label="Pembayaran" class="font-mono text-xs">{{ $baris['nomor_pembayaran'] }}</td>
                                <td data-label="Invoice" class="font-mono text-xs">{{ $baris['nomor_invoice'] }}</td>
                                <td data-label="Tgl Bayar" class="whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($baris['tanggal'])->format('d/m/Y') }}</td>
                                <td data-label="Lawan Transaksi">{{ $baris['nama_lawan_transaksi'] }}</td>
                                <td data-label="NPWP" class="font-mono text-xs">{{ $baris['npwp_lawan_transaksi'] ?: '-' }}</td>
                                <td data-label="Jenis" class="whitespace-nowrap"><div class="min-w-0"><x-kode :nilai="$baris['jenis_pph']" /></div></td>
                                <td data-label="DPP" class="text-end">Rp&nbsp;{{ number_format($baris['dasar_pengenaan'], 2, ',', '.') }}</td>
                                <td data-label="PPh" class="text-end">Rp&nbsp;{{ number_format($baris['pph_dipotong'], 2, ',', '.') }}</td>
                                <td data-label="Bukti Potong"><div class="min-w-0">
                                    @if ($baris['siap_lapor'])
                                        <span class="badge badge-success badge-sm">@include('bukti_potong._status-label', ['statusCode' => $baris['status_bukti']]){{ $baris['nomor_bukti_djp'] ? ' ' . $baris['nomor_bukti_djp'] : '' }}</span>
                                    @else
                                        <span class="badge badge-warning badge-sm h-auto whitespace-normal text-left">{{ $baris['catatan'] }}</span>
                                    @endif
                                </div></td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="py-6 text-center text-base-content/50">Tidak ada pembayaran yang memotong PPh pada masa pajak ini.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr><td colspan="6" class="text-end font-bold max-md:!hidden">Total</td><td data-label="Total DPP" class="whitespace-nowrap text-end font-bold">Rp&nbsp;{{ number_format(collect($bupot)->sum('dasar_pengenaan'), 2, ',', '.') }}</td><td data-label="Total PPh" class="whitespace-nowrap text-end font-bold">Rp&nbsp;{{ number_format(collect($bupot)->sum('pph_dipotong'), 2, ',', '.') }}</td><td class="max-md:!hidden"></td></tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
@endsection
