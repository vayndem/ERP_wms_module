<?php

namespace App\Http\Controllers;

use App\Exports\GenericTableExport;
use App\Services\KinerjaSalesService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;

class KinerjaSalesController extends Controller
{
    public function __construct(private KinerjaSalesService $kinerja) {}

    public function index(Request $request)
    {
        $this->authorize('viewKinerjaSales');

        return view('kinerja_sales.index', ['laporan' => $this->laporan($request)]);
    }

    public function pdf(Request $request)
    {
        $this->authorize('viewKinerjaSales');

        $laporan = $this->laporan($request);

        return Pdf::loadView('reports.table-pdf', [
            'title' => 'Kinerja Sales',
            'columns' => $this->kolom(),
            'rows' => $this->rows($laporan, true),
            'search' => '',
            'filters' => collect([
                'Dari' => $laporan['dari']->format('d-m-Y'),
                'Sampai' => $laporan['sampai']->format('d-m-Y'),
            ]),
            'generatedAt' => now(),
        ])->setPaper('a4', 'landscape')->stream('kinerja-sales-' . now()->format('Ymd') . '.pdf');
    }

    public function excel(Request $request)
    {
        $this->authorize('viewKinerjaSales');

        return Excel::download(
            new GenericTableExport($this->kolom(), $this->rows($this->laporan($request), false)),
            'kinerja-sales-' . now()->format('Ymd-His') . '.xlsx'
        );
    }

    private function laporan(Request $request): array
    {
        $dari = $request->filled('dari') ? Carbon::parse($request->input('dari')) : now()->startOfMonth();
        $sampai = $request->filled('sampai') ? Carbon::parse($request->input('sampai')) : now()->endOfMonth();

        return $this->kinerja->laporan($dari, $sampai);
    }

    private function kolom(): array
    {
        return [
            ['key' => 'sales', 'label' => 'Sales', 'align' => 'left'],
            ['key' => 'jumlah_pesanan', 'label' => 'Pesanan', 'align' => 'right'],
            ['key' => 'nilai_pesanan', 'label' => 'Nilai Pesanan', 'align' => 'right', 'desimal' => 2],
            ['key' => 'jumlah_faktur', 'label' => 'Faktur', 'align' => 'right'],
            ['key' => 'penjualan', 'label' => 'Penjualan (DPP)', 'align' => 'right', 'desimal' => 2],
            ['key' => 'retur', 'label' => 'Retur', 'align' => 'right', 'desimal' => 2],
            ['key' => 'penjualan_bersih', 'label' => 'Penjualan Bersih', 'align' => 'right', 'desimal' => 2],
            ['key' => 'piutang_beredar', 'label' => 'Piutang Beredar', 'align' => 'right', 'desimal' => 2],
        ];
    }

    private function rows(array $laporan, bool $teks): Collection
    {
        $uang = fn ($nilai) => $teks ? number_format($nilai, 2, ',', '.') : round((float) $nilai, 2);

        return collect($laporan['baris'])->map(fn ($baris) => [
            'sales' => $baris['sales'],
            'jumlah_pesanan' => $baris['jumlah_pesanan'],
            'nilai_pesanan' => $uang($baris['nilai_pesanan']),
            'jumlah_faktur' => $baris['jumlah_faktur'],
            'penjualan' => $uang($baris['penjualan']),
            'retur' => $uang($baris['retur']),
            'penjualan_bersih' => $uang($baris['penjualan_bersih']),
            'piutang_beredar' => $uang($baris['piutang_beredar']),
        ]);
    }
}
