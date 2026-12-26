@extends('layouts.app')

@section('content')
    <div class="content-page">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-2xl font-bold">Laporan Keuangan</h3>
                <p class="text-base-content/60">Neraca Saldo, Buku Besar, Laba Rugi, dan Neraca berdasarkan jurnal yang sudah diposting.</p>
            </div>
            <div class="flex gap-2">
                <div class="wms-ekspor">
                    <a aria-label="Unduh PDF" href="{{ route('financial-statements.neraca-saldo.pdf', ['as_of' => $asOf->format('Y-m-d')]) }}" target="_blank" rel="noopener" class="btn btn-error btn-sm">
                        <i class="fa-solid fa-file-pdf"></i> <span class="wms-teks">PDF</span></a>
                    <a aria-label="Unduh Excel" href="{{ route('financial-statements.neraca-saldo.excel', ['as_of' => $asOf->format('Y-m-d')]) }}" target="_blank" rel="noopener" class="btn btn-success btn-sm">
                        <i class="fa-solid fa-file-excel"></i> <span class="wms-teks">Excel</span></a>
                </div>
            </div>
        </div>

        @include('financial_statements._tabs')

        <div class="card border border-base-300 bg-base-100 shadow-sm">
            <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-base-300 p-4">
                <div class="form-control">
                    <label class="label"><span class="label-text font-semibold text-xs uppercase">Per Tanggal</span></label>
                    <input type="date" name="as_of" value="{{ $asOf->format('Y-m-d') }}" class="input input-bordered input-sm">
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Tampilkan</button>
            </form>

            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Kode Akun</th>
                            <th>Nama Akun</th>
                            <th class="text-end">Debit</th>
                            <th class="text-end">Kredit</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data['rows'] as $row)
                            <tr>
                                <td class="font-bold text-primary">{{ $row['account']->kode_akun }}</td>
                                <td>{{ $row['account']->nama_akun }}</td>
                                <td class="text-end">{{ $row['debit'] > 0 ? \App\Support\Rupiah::tampil($row['debit']) : '-' }}</td>
                                <td class="text-end">{{ $row['kredit'] > 0 ? \App\Support\Rupiah::tampil($row['kredit']) : '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="py-6 text-center text-base-content/50">Tidak ada data.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr class="font-bold">
                            <td colspan="2" class="text-end">Total</td>
                            <td class="text-end"><x-angka :n="$data['total_debit']" /></td>
                            <td class="text-end"><x-angka :n="$data['total_kredit']" /></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
@endsection
