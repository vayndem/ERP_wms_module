<?php

namespace App\Http\Controllers;

use App\Exports\GenericTableExport;
use App\Models\DataPesanan;
use App\Services\BomService;
use App\Support\Rupiah;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;

class VariansPemakaianController extends Controller
{
    private const KOLOM_NILAI = ['harga_acuan', 'nilai_standar', 'nilai_aktual', 'selisih_nilai'];

    public function __construct(private BomService $bom) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', DataPesanan::class);

        $pesanan = $this->pesanan($request);

        return view('varians_pemakaian.index', [
            'ringkasan' => $this->bom->ringkasan()->map(fn (array $baris) => $this->tanpaNilai($baris)),
            'pesanan' => $pesanan,
            'varians' => $pesanan ? $this->varians($pesanan) : null,
            'pilihan' => DataPesanan::with('bahanHasil')
                ->whereNotIn('status', [DataPesanan::DIBATALKAN])
                ->orderByDesc('id')
                ->limit(200)
                ->get(['id', 'nomor', 'status', 'bahan_hasil_id']),
        ]);
    }

    public function pdf(Request $request)
    {
        $this->authorize('viewAny', DataPesanan::class);

        $pesanan = $this->pesanan($request);
        abort_if(!$pesanan, 404);

        $varians = $this->varians($pesanan);

        return Pdf::loadView('reports.table-pdf', [
            'title' => 'Varians Pemakaian ' . $pesanan->nomor,
            'columns' => $this->kolom(),
            'rows' => $this->rows($varians, true),
            'search' => '',
            'filters' => collect([
                'Perintah Kerja' => $pesanan->nomor,
                'Basis' => $this->jumlah($varians['basis'], 4),
                'BOM' => $varians['bom']?->kode ?? 'Tidak ada BOM aktif',
            ]),
            'generatedAt' => now(),
        ])->setPaper('a4', 'landscape')->stream('varians-pemakaian-' . $pesanan->nomor . '.pdf');
    }

    public function excel(Request $request)
    {
        $this->authorize('viewAny', DataPesanan::class);

        $pesanan = $this->pesanan($request);
        abort_if(!$pesanan, 404);

        return Excel::download(
            new GenericTableExport($this->kolom(), $this->rows($this->varians($pesanan), false)),
            'varians-pemakaian-' . $pesanan->nomor . '-' . now()->format('Ymd-His') . '.xlsx'
        );
    }

    private function pesanan(Request $request): ?DataPesanan
    {
        $id = $request->integer('pesanan') ?: null;

        return $id ? DataPesanan::with('bahanHasil')->find($id) : null;
    }

    private function varians(DataPesanan $pesanan): array
    {
        $varians = $this->bom->varians($pesanan);
        $varians['baris'] = collect($varians['baris'])->map(fn (array $baris) => $this->tanpaNilai($baris));
        $varians['total'] = $this->tanpaNilai($varians['total']);

        return $varians;
    }

    private function tanpaNilai(array $data): array
    {
        if (Gate::allows('lihatHarga')) {
            return $data;
        }

        return array_replace($data, array_fill_keys(array_keys(array_intersect_key($data, array_flip(self::KOLOM_NILAI))), null));
    }

    private function kolom(): array
    {
        $kolom = [
            ['key' => 'bahan', 'label' => 'Bahan', 'align' => 'left'],
            ['key' => 'standar', 'label' => 'Standar', 'align' => 'right', 'desimal' => 6],
            ['key' => 'aktual', 'label' => 'Aktual', 'align' => 'right', 'desimal' => 6],
            ['key' => 'selisih', 'label' => 'Selisih', 'align' => 'right', 'desimal' => 6],
            ['key' => 'harga_acuan', 'label' => 'Harga Acuan', 'align' => 'right', 'desimal' => 2],
            ['key' => 'nilai_standar', 'label' => 'Nilai Standar', 'align' => 'right', 'desimal' => 2],
            ['key' => 'nilai_aktual', 'label' => 'Nilai Aktual', 'align' => 'right', 'desimal' => 2],
            ['key' => 'selisih_nilai', 'label' => 'Selisih Nilai', 'align' => 'right', 'desimal' => 2],
            ['key' => 'status', 'label' => 'Status', 'align' => 'left'],
        ];

        return Gate::allows('lihatHarga')
            ? $kolom
            : array_values(array_filter($kolom, fn (array $item) => !in_array($item['key'], self::KOLOM_NILAI, true)));
    }

    private function rows(array $varians, bool $teks): Collection
    {
        $kunci = array_flip(array_column($this->kolom(), 'key'));
        $uang = fn ($nilai) => $teks ? Rupiah::angka($nilai) : round((float) $nilai, 2);
        $kuantitas = fn ($nilai) => $teks ? $this->jumlah($nilai) : round((float) $nilai, 6);

        $rows = collect($varians['baris'])->map(fn ($baris) => array_intersect_key([
            'bahan' => $baris['bahan'],
            'standar' => $baris['standar'] === null ? '-' : $kuantitas($baris['standar']),
            'aktual' => $kuantitas($baris['aktual']),
            'selisih' => $baris['selisih'] === null ? '-' : $kuantitas($baris['selisih']),
            'harga_acuan' => $baris['harga_acuan'] === null ? '-' : $uang($baris['harga_acuan']),
            'nilai_standar' => $baris['nilai_standar'] === null ? '-' : $uang($baris['nilai_standar']),
            'nilai_aktual' => $baris['nilai_aktual'] === null ? '-' : $uang($baris['nilai_aktual']),
            'selisih_nilai' => $baris['selisih_nilai'] === null ? '-' : $uang($baris['selisih_nilai']),
            'status' => $baris['status'],
        ], $kunci));

        if (!Gate::allows('lihatHarga') || !$varians['bom'] || $rows->isEmpty()) {
            return $rows;
        }

        return $rows->push([
            'bahan' => 'Total',
            'standar' => '',
            'aktual' => '',
            'selisih' => '',
            'harga_acuan' => '',
            'nilai_standar' => $uang($varians['total']['nilai_standar']),
            'nilai_aktual' => $uang($varians['total']['nilai_aktual']),
            'selisih_nilai' => $uang($varians['total']['selisih_nilai']),
            'status' => '',
            'ringkasan' => true,
        ]);
    }

    private function jumlah(float $nilai, int $desimal = 6): string
    {
        return rtrim(rtrim(number_format($nilai, $desimal, ',', '.'), '0'), ',');
    }
}
