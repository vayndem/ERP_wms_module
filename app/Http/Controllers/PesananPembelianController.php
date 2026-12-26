<?php

namespace App\Http\Controllers;

use App\Exceptions\DokumenTerkunci;
use App\Services\PenjagaDokumen;
use App\Models\PesananPembelian;
use App\Models\Bahan;
use App\Models\Gudang;
use App\Models\RequestDetail;
use App\Http\Requests\StorePesananPembelianRequest;
use App\Http\Requests\UpdatePesananPembelianRequest;
use App\Policies\PesananPembelianPolicy;
use App\Services\DocumentNumberService;
use App\Services\MaterialRequestFulfillmentService;
use App\Services\StokGudangService;
use App\Traits\CalculatesPesananPembelianTotals;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use TCPDF;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Exports\GenericTableExport;
use Maatwebsite\Excel\Facades\Excel;

class PesananPembelianController extends Controller
{
    public function __construct(
        private DocumentNumberService $numbers,
        private StokGudangService $stokGudang,
        private MaterialRequestFulfillmentService $fulfillment
    ) {}
    use CalculatesPesananPembelianTotals;

    public function index(Request $request)
    {
        $this->authorize('viewAny', PesananPembelian::class);
        $this->tolakSaringanBerupaDaftar($request);

        if ($request->ajax()) {
            $bulan = $request->input('bulan');
            $tahun = $request->input('tahun');

            $query = PesananPembelian::with(['supplier', 'details.bahan'])
                ->withExists(['penerimaanBarangs as memiliki_lpb'])
                ->denganStatusPo()
                ->berstatusPo($request->input('status_po'))
                ->when($request->boolean('menunggu_tagihan'), fn ($q) => $q->menungguTagihan())
                ->when($bulan != '0' && !empty($bulan), function ($q) use ($bulan) {
                    return $q->whereMonth('tanggal', $bulan);
                })
                ->when(!empty($tahun), function ($q) use ($tahun) {
                    return $q->whereYear('tanggal', $tahun);
                });

            return datatables()->of($query)
                ->whitelist(['no_po', 'tanggal', 'grand_total', 'status', 'nama', 'supplier.nama'])
                ->orderColumn('nama', fn ($builder, $arah) => $builder->orderBy(\App\Models\Supplier::select('nama')->whereColumn((new \App\Models\Supplier)->qualifyColumn('id'), $builder->qualifyColumn('supplier_id')), $arah))
                ->filterColumn('supplier.nama', function ($query, $keyword) {
                    $query->whereHas('supplier', function ($supplier) use ($keyword) {
                        $supplier->where('nama', 'like', "%{$keyword}%");
                    });
                })
                ->filterColumn('nama', function ($query, $keyword) {
                    $query->whereHas('supplier', fn ($supplier) => $supplier->where('nama', 'like', "%{$keyword}%"));
                })
                ->addColumn('nama', function ($row) {
                    return $row->supplier->nama ?? '-';
                })
                ->filterColumn('grand_total', function ($query, $keyword) {
                    $angka = \App\Models\FakturPembelian::angkaDariCari($keyword);
                    $angka === null ? $query->whereRaw('0 = 1') : $query->where('grand_total', 'like', "%{$angka}%");
                })
                ->filterColumn('status', function ($query, $keyword) {
                    $cocok = collect(PesananPembelian::STATUS_PO)->filter(fn (string $label) => str_contains(mb_strtolower($label), mb_strtolower($keyword)))->keys();
                    $cocok->isEmpty()
                        ? $query->whereRaw('0 = 1')
                        : $query->where(fn ($pilihan) => $cocok->each(fn (string $kode) => $pilihan->orWhere(fn ($satu) => $satu->berstatusPo($kode))));
                })
                ->addColumn('status_po_label', fn ($row) => $row->status_po_label)
                ->editColumn('menunggu_tagihan', fn ($row) => (bool) $row->menunggu_tagihan)
                ->addColumn('kunci', function ($row) {
                    return $row->kunci;
                })
                ->addColumn('can_update', fn($row) => $request->user()->can('update', $row) && $row->bisaDiubah())
                ->addColumn('can_delete', fn($row) => $request->user()->can('delete', $row) && $row->bisaDihapus())
                ->make(true);
        }

        $documentNumber = $this->numbers->preview(DocumentNumberService::FINANCIAL, 'PO');
        $gudangs = Gudang::where('aktif', true)->where('jenis', Gudang::NORMAL)->orderBy('nama')->get();
        return view('pembelian.index', compact('documentNumber', 'gudangs'));
    }

    public function reportPdf(Request $request)
    {
        $this->authorize('viewAny', PesananPembelian::class);
        $this->tolakSaringanBerupaDaftar($request, ['search']);

        $filters = collect($request->input('filters', []))->filter(fn($value) => $value !== '');
        $search = trim((string) $request->input('search', ''));
        $query = PesananPembelian::with('supplier')
            ->denganStatusPo()
            ->berstatusPo($request->input('status_po'))
            ->when($request->boolean('menunggu_tagihan'), fn($q) => $q->menungguTagihan())
            ->when($request->filled('bulan') && $request->bulan !== '0', fn($q) => $q->whereMonth('tanggal', $request->bulan))
            ->when($request->filled('tahun'), fn($q) => $q->whereYear('tanggal', $request->tahun))
            ->latest('tanggal');

        if ($search !== '') {
            $query->where(fn($q) => $q->where('no_po', 'like', "%{$search}%")
                ->orWhere('tanggal', 'like', "%{$search}%")
                ->orWhere('grand_total', 'like', "%{$search}%")
                ->orWhereHas('supplier', fn($supplier) => $supplier->where('nama', 'like', "%{$search}%")));
        }

        foreach (['no_po', 'tanggal', 'grand_total', 'status'] as $field) {
            if ($filters->has($field)) {
                $query->where($field, 'like', "%{$filters[$field]}%");
            }
        }
        if ($filters->has('nama')) {
            $query->whereHas('supplier', fn($supplier) => $supplier->where('nama', 'like', "%{$filters['nama']}%"));
        }

        $rows = $query->limit(5000)->get()->map(fn($row) => [
            'no_po' => $row->no_po,
            'tanggal' => $row->tanggal ? \Carbon\Carbon::parse($row->tanggal)->format('d-m-Y') : '-',
            'nama' => $row->supplier->nama ?? '-',
            'total_exclude' => 'Rp ' . \App\Support\Rupiah::angka((float) $row->total_exclude),
            'total_ppn' => 'Rp ' . \App\Support\Rupiah::angka((float) $row->total_ppn),
            'diskon' => 'Rp ' . \App\Support\Rupiah::angka((float) $row->diskon),
            'ongkir' => 'Rp ' . \App\Support\Rupiah::angka((float) $row->ongkir),
            'grand_total' => 'Rp ' . \App\Support\Rupiah::angka($row->grand_total),
            'status' => $row->status_po_label,
        ]);

        return Pdf::loadView('reports.table-pdf', [
            'title' => 'Daftar Pembelian',
            'columns' => [
                ['key' => 'no_po', 'label' => 'No PO', 'align' => 'left'],
                ['key' => 'tanggal', 'label' => 'Tanggal', 'align' => 'left'],
                ['key' => 'nama', 'label' => 'Supplier', 'align' => 'left'],
                ['key' => 'total_exclude', 'label' => 'Subtotal', 'align' => 'right'],
                ['key' => 'total_ppn', 'label' => 'PPN', 'align' => 'right'],
                ['key' => 'diskon', 'label' => 'Diskon', 'align' => 'right'],
                ['key' => 'ongkir', 'label' => 'Ongkir', 'align' => 'right'],
                ['key' => 'grand_total', 'label' => 'Grand Total', 'align' => 'right'],
                ['key' => 'status', 'label' => 'Status', 'align' => 'left'],
            ],
            'rows' => $rows,
            'search' => $search,
            'filters' => $filters,
            'generatedAt' => now(),
        ])->setPaper('a4', 'landscape')->stream('daftar-pembelian.pdf');
    }

    public function reportExcel(Request $request)
    {
        $this->authorize('viewAny', PesananPembelian::class);
        $this->tolakSaringanBerupaDaftar($request, ['search']);

        $filters = collect($request->input('filters', []))->filter(fn($value) => $value !== '');
        $search = trim((string) $request->input('search', ''));
        $query = PesananPembelian::with('supplier')
            ->denganStatusPo()
            ->berstatusPo($request->input('status_po'))
            ->when($request->boolean('menunggu_tagihan'), fn($q) => $q->menungguTagihan())
            ->when($request->filled('bulan') && $request->bulan !== '0', fn($q) => $q->whereMonth('tanggal', $request->bulan))
            ->when($request->filled('tahun'), fn($q) => $q->whereYear('tanggal', $request->tahun))
            ->latest('tanggal');

        if ($search !== '') {
            $query->where(fn($q) => $q->where('no_po', 'like', "%{$search}%")
                ->orWhere('tanggal', 'like', "%{$search}%")
                ->orWhere('grand_total', 'like', "%{$search}%")
                ->orWhereHas('supplier', fn($supplier) => $supplier->where('nama', 'like', "%{$search}%")));
        }

        foreach (['no_po', 'tanggal', 'grand_total', 'status'] as $field) {
            if ($filters->has($field)) {
                $query->where($field, 'like', "%{$filters[$field]}%");
            }
        }
        if ($filters->has('nama')) {
            $query->whereHas('supplier', fn($supplier) => $supplier->where('nama', 'like', "%{$filters['nama']}%"));
        }

        $rows = $query->limit(5000)->get()->map(fn($row) => [
            'no_po' => $row->no_po,
            'tanggal' => $row->tanggal ? \Carbon\Carbon::parse($row->tanggal)->format('d-m-Y') : '-',
            'nama' => $row->supplier->nama ?? '-',
            'total_exclude' => (float) $row->total_exclude,
            'total_ppn' => (float) $row->total_ppn,
            'diskon' => (float) $row->diskon,
            'ongkir' => (float) $row->ongkir,
            'grand_total' => (float) $row->grand_total,
            'status' => $row->status_po_label,
        ]);

        $columns = [
            ['key' => 'no_po', 'label' => 'No PO'],
            ['key' => 'tanggal', 'label' => 'Tanggal'],
            ['key' => 'nama', 'label' => 'Supplier'],
            ['key' => 'total_exclude', 'label' => 'Subtotal'],
                ['key' => 'total_ppn', 'label' => 'PPN'],
                ['key' => 'diskon', 'label' => 'Diskon'],
                ['key' => 'ongkir', 'label' => 'Ongkir'],
                ['key' => 'grand_total', 'label' => 'Grand Total'],
            ['key' => 'status', 'label' => 'Status'],
        ];

        return Excel::download(new GenericTableExport($columns, $rows), 'daftar-pembelian-' . now()->format('Ymd-His') . '.xlsx');
    }

    public function store(StorePesananPembelianRequest $request)
    {
        $validated = $request->validated();

        $pembelian = DB::transaction(function () use ($validated) {
            $noPo = $this->numbers->financial('PO');
            $ppnPercent = $validated['is_ppn'] ? PesananPembelianPolicy::PPN_RATE : 0;

            $pembelian = PesananPembelian::create([
                'no_po'           => $noPo,
                'tanggal'         => $validated['tanggal'],
                'supplier_id'     => $validated['supplier_id'],
                'gudang_id'       => $validated['gudang_id'],
                'no_order'        => $validated['no_order'] ?? '-',
                'untuk_perhatian' => $validated['untuk_perhatian'] ?? '-',
                'term'            => $validated['term'] ?? '-',
                'notes'           => $validated['notes'] ?? '-',
                'ppn'             => $ppnPercent,
                'diskon'          => $validated['diskon'] ?? 0,
                'ongkir'          => $validated['ongkir'] ?? 0,
                'input_label'     => $validated['input_label'] ?? 'Freight Handling',
                'jenis'           => 0,
            ]);

            foreach ($validated['details'] as $item) {
                $subExclude = $item['jumlah'] * $item['harga'];
                $subPpn = round(($subExclude * $ppnPercent) / 100, 2);

                $pembelian->details()->create([
                    'bahan_id'          => $item['bahan_id'],
                    'jumlah'            => $item['jumlah'],
                    'harga'             => $item['harga'],
                    'exclude'           => $subExclude,
                    'ppn'               => $subPpn,
                    'include'           => $subExclude + $subPpn,
                    'request_detail_id' => $item['request_detail_id'] ?? null,
                    'jenis'             => 0,
                ]);

                if (!empty($item['bahan_id'])) {
                    Bahan::where('id', $item['bahan_id'])->increment('planning', $item['jumlah']);
                    $this->stokGudang->tambahPesanan((int) $validated['gudang_id'], (int) $item['bahan_id'], (float) $item['jumlah']);
                }

                if (!empty($item['request_detail_id'])) {
                    $reqDetail = RequestDetail::find($item['request_detail_id']);
                    if ($reqDetail) {
                        $this->fulfillment->syncRealisasi($reqDetail);
                    }
                }
            }

            return $this->recalculatePembelianTotals($pembelian);
        });

        return response()->json([
            'success' => true,
            'message' => 'Pesanan Pembelian (PO) berhasil dibuat.',
            'data'    => $pembelian,
            'next_document_number' => $this->numbers->preview(DocumentNumberService::FINANCIAL, 'PO'),
        ], 201);
    }

    public function show(Request $request, $no_po)
    {
        $pembelian = PesananPembelian::where('no_po', $no_po)->with(['supplier', 'gudang', 'details.bahan', 'details.requestDetail'])->firstOrFail();
        $this->authorize('view', $pembelian);

        if (!$request->expectsJson() && !$request->ajax()) {
            return view('pembelian.show-page', ['pembelian' => $pembelian]);
        }

        return response()->json([
            'success' => true,
            'data'    => $pembelian
        ]);
    }

    public function update(UpdatePesananPembelianRequest $request, $no_po)
    {
        $pembelian = PesananPembelian::where('no_po', $no_po)->with('details')->firstOrFail();
        $this->authorize('update', $pembelian);

        $validated = $request->validated();

        DB::transaction(function () use ($pembelian, $validated) {
            $terkunci = PenjagaDokumen::kunci($pembelian, fn(PesananPembelian $d) => $d->bisaDiubah(), 'PO yang sudah ditutup tidak bisa diubah.');
            $lama = $terkunci->details()->lockForUpdate()->orderBy('id')->get();

            if ($terkunci->setRelation('details', $lama)->sudahAdaBarangDatang()) {
                DokumenTerkunci::jika((int) $terkunci->gudang_id !== (int) $validated['gudang_id'], 'Gudang tujuan tidak dapat diubah setelah PO memiliki penerimaan.');
                DokumenTerkunci::jika((int) $terkunci->supplier_id !== (int) $validated['supplier_id'], 'Supplier tidak dapat diubah setelah PO memiliki penerimaan.');
            }

            $pasangan = $this->pasangkanBaris($lama, $validated['details']);
            $this->archiveHistoryIfNeeded($pembelian);

            $reqIds = $lama->pluck('request_detail_id')->filter()->unique();

            foreach ($lama as $baris) {
                if ($baris->bahan_id) {
                    Bahan::where('id', $baris->bahan_id)->decrement('planning', $baris->jumlah);
                    $this->stokGudang->kurangiPesanan((int) $terkunci->gudang_id, (int) $baris->bahan_id, max(0, (float) $baris->jumlah - (float) $baris->diterima));
                }
            }

            $ppnPercent = $validated['is_ppn'] ? PesananPembelianPolicy::PPN_RATE : 0;

            $pembelian->update([
                'tanggal'         => $validated['tanggal'],
                'supplier_id'     => $validated['supplier_id'],
                'gudang_id'       => $validated['gudang_id'],
                'no_order'        => $validated['no_order'] ?? '-',
                'untuk_perhatian' => $validated['untuk_perhatian'] ?? '-',
                'term'            => $validated['term'] ?? '-',
                'notes'           => $validated['notes'] ?? '-',
                'ppn'             => $ppnPercent,
                'diskon'          => $validated['diskon'] ?? 0,
                'ongkir'          => $validated['ongkir'] ?? 0,
                'input_label'     => $validated['input_label'] ?? 'Freight Handling',
            ]);

            foreach ($lama->whereNotIn('id', collect($pasangan)->filter()->pluck('id')) as $baris) {
                $baris->delete();
            }

            foreach ($validated['details'] as $urutan => $item) {
                $subExclude = $item['jumlah'] * $item['harga'];
                $subPpn = round(($subExclude * $ppnPercent) / 100, 2);
                $atribut = [
                    'bahan_id'          => $item['bahan_id'],
                    'jumlah'            => $item['jumlah'],
                    'harga'             => $item['harga'],
                    'exclude'           => $subExclude,
                    'ppn'               => $subPpn,
                    'include'           => $subExclude + $subPpn,
                    'request_detail_id' => $item['request_detail_id'] ?? null,
                ];

                $baris = $pasangan[$urutan];
                $baris ? $baris->update($atribut) : $pembelian->details()->create($atribut + ['jenis' => 0]);

                if (!empty($item['bahan_id'])) {
                    Bahan::where('id', $item['bahan_id'])->increment('planning', $item['jumlah']);
                    $this->stokGudang->tambahPesanan((int) $validated['gudang_id'], (int) $item['bahan_id'], max(0, (float) $item['jumlah'] - (float) ($baris->diterima ?? 0)));
                }

                if (!empty($item['request_detail_id'])) {
                    $reqIds->push($item['request_detail_id']);
                }
            }

            foreach ($reqIds->unique() as $reqId) {
                $reqDetail = RequestDetail::find($reqId);
                if ($reqDetail) {
                    $this->fulfillment->syncRealisasi($reqDetail);
                }
            }

            $this->recalculatePembelianTotals($pembelian->unsetRelation('details'));
        });

        return response()->json([
            'success' => true,
            'message' => 'Pesanan Pembelian (PO) berhasil diperbarui.',
            'data'    => $pembelian
        ]);
    }

    private function pasangkanBaris($lama, array $baru): array
    {
        $sisa = $lama->keyBy('id');
        $pasangan = [];

        foreach ($baru as $urutan => $item) {
            $kandidat = $sisa->filter(fn($baris) => (int) $baris->bahan_id === (int) ($item['bahan_id'] ?? 0));
            $cocok = $kandidat->first(fn($baris) => (int) $baris->request_detail_id === (int) ($item['request_detail_id'] ?? 0))
                ?? $kandidat->first();
            $pasangan[$urutan] = $cocok;

            if (!$cocok) {
                continue;
            }

            $sisa->forget($cocok->id);
            $diterima = (float) $cocok->diterima;

            if ($diterima <= 0) {
                continue;
            }

            DokumenTerkunci::jika((float) $item['jumlah'] + 0.000001 < min($diterima, (float) $cocok->jumlah), 'Jumlah tidak boleh di bawah barang yang sudah diterima.');
            DokumenTerkunci::jika(abs((float) $item['harga'] - (float) $cocok->harga) > 0.005, 'Harga barang yang sudah diterima tidak bisa diubah.');
        }

        DokumenTerkunci::jika($sisa->contains(fn($baris) => (float) $baris->diterima > 0), 'Baris yang barangnya sudah diterima tidak bisa dihapus atau diganti.');

        return $pasangan;
    }

    public function destroy($no_po)
    {
        $pembelian = PesananPembelian::where('no_po', $no_po)->with('details')->firstOrFail();
        $this->authorize('delete', $pembelian);

        DB::transaction(function () use ($pembelian) {
            PenjagaDokumen::kunci($pembelian, fn(PesananPembelian $d) => $d->bisaDihapus(), 'PO yang barangnya sudah datang atau sudah ditutup tidak bisa dihapus.');
            $reqDetails = $pembelian->details->pluck('request_detail_id')->filter()->unique();

            foreach ($pembelian->details as $detail) {
                if ($detail->bahan_id) {
                    Bahan::where('id', $detail->bahan_id)->decrement('planning', $detail->jumlah);
                    $this->stokGudang->kurangiPesanan((int) $pembelian->gudang_id, (int) $detail->bahan_id, max(0, (float) $detail->jumlah - (float) $detail->diterima));
                }
            }

            $pembelian->details()->delete();
            $pembelian->delete();

            foreach ($reqDetails as $reqId) {
                $reqDetail = RequestDetail::find($reqId);
                if ($reqDetail) {
                    $this->fulfillment->syncRealisasi($reqDetail);
                }
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Pesanan Pembelian (PO) berhasil dihapus.'
        ]);
    }

    public function close(Request $request, $no_po)
    {
        $pembelian = PesananPembelian::where('no_po', $no_po)->with('details')->firstOrFail();
        $this->authorize('update', $pembelian);

        if ($pembelian->status === PesananPembelian::CLOSED) {
            return response()->json([
                'success' => false,
                'message' => 'PO sudah dalam status tertutup (Closed).'
            ], 422);
        }

        DB::transaction(function () use ($pembelian) {
            PenjagaDokumen::kunci($pembelian, fn(PesananPembelian $d) => $d->status !== PesananPembelian::CLOSED, 'PO sudah dalam status tertutup (Closed).');
            $pembelian->load('details');
            $pembelian->update(['status' => PesananPembelian::CLOSED]);

            foreach ($pembelian->details as $detail) {
                $selisih = $detail->jumlah - $detail->diterima;
                if ($selisih > 0 && $detail->bahan_id) {
                    Bahan::where('id', $detail->bahan_id)->decrement('stok_onpurchase', $selisih);
                    $this->stokGudang->kurangiPesanan((int) $pembelian->gudang_id, (int) $detail->bahan_id, (float) $selisih);
                }
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'PO Berhasil ditutup (Closed).'
        ]);
    }

    public function cetak($no_po)
    {
        $pembelian = PesananPembelian::where('no_po', $no_po)->with(['supplier', 'gudang', 'details.bahan'])->firstOrFail();
        $this->authorize('view', $pembelian);

        $pembelian->increment('cetak');

        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->SetMargins(10, 10, 10);
        $pdf->AddPage();
        $pdf->writeHTML($this->htmlCetak($pembelian), true, false, true, false, '');

        return response($pdf->Output('PO-' . $pembelian->no_po . '.pdf', 'I'))
            ->header('Content-Type', 'application/pdf');
    }

    private function htmlCetak(PesananPembelian $pembelian): string
    {
        $angka = fn ($nilai, int $desimal = 2) => number_format((float) $nilai, $desimal, ',', '.');
        $jumlah = fn ($nilai) => rtrim(rtrim($angka($nilai, 6), '0'), ',');

        $baris = $pembelian->details->values()->map(fn ($detail, $urutan) => '<tr>'
            . '<td width="6%">' . ($urutan + 1) . '</td>'
            . '<td width="40%">' . e($detail->bahan?->nama ?? '-') . '</td>'
            . '<td width="14%" align="right">' . $jumlah($detail->jumlah) . '</td>'
            . '<td width="18%" align="right">' . $angka($detail->harga) . '</td>'
            . '<td width="22%" align="right">' . $angka($detail->exclude ?? $detail->jumlah * $detail->harga) . '</td>'
            . '</tr>')->implode('');

        return '<h2 align="center">PURCHASE ORDER (PO)</h2>'
            . '<p><b>No PO:</b> ' . e($pembelian->no_po)
            . '<br><b>Tanggal:</b> ' . \Carbon\Carbon::parse($pembelian->tanggal)->format('d-m-Y')
            . '<br><b>Supplier:</b> ' . e($pembelian->supplier?->nama ?? '-')
            . '<br><b>Gudang tujuan:</b> ' . e($pembelian->gudang?->nama ?? '-') . '</p>'
            . '<table border="1" cellpadding="4">'
            . '<tr style="font-weight:bold"><td width="6%">No</td><td width="40%">Barang</td><td width="14%" align="right">Jumlah</td><td width="18%" align="right">Harga</td><td width="22%" align="right">Subtotal (Rp)</td></tr>'
            . $baris
            . '<tr><td width="78%" colspan="4" align="right">DPP</td><td width="22%" align="right">' . $angka($pembelian->details->sum('exclude')) . '</td></tr>'
            . '<tr><td width="78%" colspan="4" align="right">PPN</td><td width="22%" align="right">' . $angka($pembelian->details->sum('ppn')) . '</td></tr>'
            . ((float) $pembelian->diskon > 0 ? '<tr><td width="78%" colspan="4" align="right">Diskon</td><td width="22%" align="right">-' . $angka($pembelian->diskon) . '</td></tr>' : '')
            . ((float) $pembelian->ongkir > 0 ? '<tr><td width="78%" colspan="4" align="right">' . e($pembelian->inputlabel) . '</td><td width="22%" align="right">' . $angka($pembelian->ongkir) . '</td></tr>' : '')
            . '<tr style="font-weight:bold"><td width="78%" colspan="4" align="right">Grand Total</td><td width="22%" align="right">' . $angka($pembelian->grand_total) . '</td></tr>'
            . '</table>';
    }

    private function archiveHistoryIfNeeded(PesananPembelian $pembelian): void
    {
        if ($pembelian->cetak < 1) {
            return;
        }

        $noRevisi = $pembelian->no_po . '-' . $pembelian->counter_asli;

        DB::table('wms_riwayat_pesanan_pembelian')->updateOrInsert(
            ['no_revisi' => $noRevisi],
            [
                'action'          => 'REVISION',
                'archived_at'     => now(),
                'no_po'           => $pembelian->no_po,
                'pembelian_id'    => $pembelian->id,
                'tanggal'         => $pembelian->tanggal,
                'supplier_id'     => $pembelian->supplier_id,
                'no_order'        => $pembelian->no_order,
                'untuk_perhatian' => $pembelian->untuk_perhatian,
                'term'            => $pembelian->term,
                'notes'           => $pembelian->notes,
                'ppn'             => $pembelian->ppn,
                'total_exclude'   => $pembelian->total_exclude,
                'total_ppn'       => $pembelian->total_ppn,
                'total_include'   => $pembelian->total_include,
                'diskon'          => $pembelian->diskon,
                'ongkir'          => $pembelian->ongkir,
                'grand_total'     => $pembelian->grand_total,
                'status'          => $pembelian->status,
                'term_pengiriman' => $pembelian->term_pengiriman,
                'jenis'           => 0,
                'input_label'     => $pembelian->input_label,
                'cetak'           => $pembelian->cetak,
                'kunci'           => $pembelian->kunci,
                'counter_asli'    => $pembelian->counter_asli,
                'cetak_ulang'     => 1,
                'created_at'      => $pembelian->created_at,
                'updated_at'      => now(),
            ]
        );

        DB::table('wms_riwayat_pesanan_pembelian_detail')->where('no_revisi', $noRevisi)->delete();

        foreach ($pembelian->details as $detail) {
            DB::table('wms_riwayat_pesanan_pembelian_detail')->insert([
                'no_revisi'           => $noRevisi,
                'pembelian_detail_id' => $detail->id,
                'no_po'               => $detail->no_po,
                'bahan_id'            => $detail->bahan_id,
                'jumlah'              => $detail->jumlah,
                'harga'               => $detail->harga,
                'exclude'             => $detail->exclude,
                'ppn'                 => $detail->ppn,
                'include'             => $detail->include,
                'diterima'            => $detail->diterima,
                'request_detail_id'   => $detail->request_detail_id,
                'jenis'               => 0,
                'created_at'          => $detail->created_at,
                'updated_at'          => now(),
            ]);
        }

        $pembelian->update(['cetak_ulang' => 1]);
    }

    private function tolakSaringanBerupaDaftar(Request $request, array $tambahan = []): void
    {
        foreach (['status_po', 'bulan', 'tahun', ...$tambahan] as $saringan) {
            abort_if(is_array($request->input($saringan)), 422, "Saringan {$saringan} tidak dikenal.");
        }
    }
}
