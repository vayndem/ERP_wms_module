@extends('layouts.app')

@section('content')
    <div class="content-page wms-masuk">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-2xl font-bold">Dashboard Eksekutif</h3>
                <p class="text-base-content/60">Ringkasan tren dan komposisi keuangan untuk pengambilan keputusan.</p>
            </div>
            <a href="{{ route('financial-statements.neraca-saldo') }}" class="btn btn-outline btn-primary">
                <i class="fa-solid fa-file-invoice"></i> Laporan Keuangan Detail
            </a>
        </div>

        <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
            @include('layouts.template.metric-chart', [
                'chartTitle' => 'Tren Nilai Persediaan (6 Bulan Terakhir)',
                'chartType' => 'line',
                'horizontal' => false,
                'beginAtZero' => true,
                'labels' => $inventoryTrend['labels'],
                'data' => $inventoryTrend['data'],
                'seriesLabel' => 'Nilai Persediaan (Rp)',
            ])

            @include('layouts.template.metric-chart', [
                'chartTitle' => 'Aging Hutang Supplier',
                'chartType' => 'bar',
                'horizontal' => false,
                'beginAtZero' => true,
                'labels' => $apAging['labels'],
                'data' => $apAging['data'],
                'seriesLabel' => 'Sisa Tagihan (Rp)',
            ])

            @include('layouts.template.metric-chart', [
                'chartTitle' => 'Top 5 Supplier (Pembelian Bersih, termasuk PPN)',
                'chartType' => 'bar',
                'horizontal' => true,
                'beginAtZero' => true,
                'labels' => $topSuppliers['labels'],
                'data' => $topSuppliers['data'],
                'seriesLabel' => 'Pembelian bersih (Rp)',
            ])

            @include('layouts.template.metric-chart', [
                'chartTitle' => 'Biaya per Kategori Bahan (Tahun Ini)',
                'chartType' => 'doughnut',
                'labels' => $costByCategory['labels'],
                'data' => $costByCategory['data'],
                'seriesLabel' => 'Beban (Rp)',
            ])
        </div>

        <div class="mt-4 grid grid-cols-1 items-start gap-4 xl:grid-cols-3 md:grid-cols-2">
            @foreach ([
                ['judul' => 'Angka Tren Nilai Persediaan', 'kolom' => 'Bulan', 'set' => $inventoryTrend, 'total' => false],
                ['judul' => 'Angka Aging Hutang Supplier', 'kolom' => 'Umur', 'set' => $apAging, 'total' => true],
                ['judul' => 'Angka Biaya per Kategori Bahan', 'kolom' => 'Kategori', 'set' => $costByCategory, 'total' => true],
            ] as $angka)
                @php $nilai = collect($angka['set']['data'])->values(); @endphp
                <div class="card min-w-0 border border-base-300 bg-base-100 p-4 shadow-sm">
                    <h6 class="mb-2 font-bold">{{ $angka['judul'] }}</h6>
                    <div class="overflow-x-auto">
                    <table class="table table-sm">
                        <thead><tr><th>{{ $angka['kolom'] }}</th><th class="text-end">Nilai</th></tr></thead>
                        <tbody>
                            @forelse (collect($angka['set']['labels'])->values() as $i => $label)
                                <tr><td class="break-words">{{ $label }}</td><td class="whitespace-nowrap text-end"><x-angka :n="(float) $nilai->get($i)" /></td></tr>
                            @empty
                                <tr><td colspan="2" class="text-center text-base-content/60">Belum ada data.</td></tr>
                            @endforelse
                        </tbody>
                        @if ($angka['total'])
                            <tfoot><tr><td class="font-bold">Total</td><td class="whitespace-nowrap text-end font-bold"><x-angka :n="(float) $nilai->sum()" /></td></tr></tfoot>
                        @endif
                    </table>
                    </div>
                    @php $selisih = collect($angka['set']['selisih_transfer'] ?? [])->values(); @endphp
                    @if (abs((float) $selisih->last()) >= 0.5)
                        <p class="mt-2 text-xs text-base-content/60">Belum termasuk selisih kirim-terima antargudang yang belum diselesaikan:
                            <x-angka :n="(float) $selisih->last()" /> pada {{ collect($angka['set']['labels'])->last() }}.</p>
                    @endif
                </div>
            @endforeach
        </div>

        @if (! empty($topSuppliers['rincian']))
            <div class="card mt-4 border border-base-300 bg-base-100 shadow-sm">
                <div class="border-b border-base-300 p-4"><h4 class="font-semibold">Rincian Top 5 Supplier (termasuk PPN)</h4></div>
                <div class="overflow-x-auto p-4">
                    <table class="table table-sm tabel-tumpuk">
                        <thead><tr><th>Supplier</th><th class="text-end">Faktur</th><th class="text-end">Total faktur</th><th class="text-end">Diskon susulan</th><th class="text-end">Retur</th><th class="text-end">Pembelian bersih</th></tr></thead>
                        <tbody>
                            @foreach ($topSuppliers['rincian'] as $baris)
                                <tr>
                                    <td data-label="Supplier">{{ data_get($baris, 'supplier') }}</td>
                                    <td data-label="Jumlah faktur" class="text-end">{{ data_get($baris, 'jumlah_faktur') }}</td>
                                    <td data-label="Total faktur" class="whitespace-nowrap text-end"><x-angka :n="data_get($baris, 'total_faktur', 0)" /></td>
                                    <td data-label="Diskon susulan" class="whitespace-nowrap text-end"><x-angka :n="data_get($baris, 'diskon_susulan', 0)" /></td>
                                    <td data-label="Retur" class="whitespace-nowrap text-end"><x-angka :n="data_get($baris, 'retur', 0)" /></td>
                                    <td data-label="Pembelian bersih" class="whitespace-nowrap text-end font-bold"><x-angka :n="data_get($baris, 'bersih', 0)" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
@endsection
