<?php

namespace App\Http\Controllers;

use App\Services\PenjagaDokumen;
use App\Exceptions\DokumenTerkunci;
use App\Models\Jurnal;
use App\Models\BaganAkun;
use App\Http\Requests\StoreJurnalRequest;
use App\Http\Requests\UpdateJurnalRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;
use App\Services\AccountingPeriodService;
use App\Services\DocumentNumberService;
use App\Exports\GenericTableExport;
use Maatwebsite\Excel\Facades\Excel;

class JurnalController extends Controller
{
    public function __construct(private AccountingPeriodService $periods, private DocumentNumberService $numbers) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', Jurnal::class);

        if ($request->ajax()) {
            $query = Jurnal::with(['details.coa'])
                ->orderByDesc('tanggal')
                ->orderByDesc('id');

            $query
                ->when($request->filled('sumber_transaksi'), fn($builder) => $builder->where('sumber_transaksi', $request->input('sumber_transaksi')))
                ->when($request->filled('status'), fn($builder) => $builder->where('status', $request->input('status')))
                ->when($request->filled('date_from'), fn($builder) => $builder->whereDate('tanggal', '>=', $request->input('date_from')))
                ->when($request->filled('date_to'), fn($builder) => $builder->whereDate('tanggal', '<=', $request->input('date_to')));

            return datatables()->of($query)
                ->whitelist(['no_jurnal', 'tanggal', 'sumber_transaksi', 'keterangan', 'total_debit', 'total_kredit', 'status'])
                ->addIndexColumn()
                ->addColumn('can_update', fn($row) => $request->user()->can('update', $row) && $row->bisaDiubah())
                ->addColumn('can_delete', fn($row) => $request->user()->can('delete', $row) && $row->bisaDiubah())
                ->addColumn('can_post', fn($row) => $request->user()->can('post', $row) && $row->bisaDiubah())
                ->addColumn('can_reverse', fn($row) => $request->user()->can('reverse', $row) && $row->bisaDibalik())
                ->addColumn('can_approve', fn($row) => $request->user()->can('approve', $row) && $row->bisaDiputuskan() && (int) $row->created_by !== (int) $request->user()->id)
                ->make(true);
        }

        return view('jurnal.index');
    }

    public function reportPdf(Request $request)
    {
        $this->authorize('viewAny', Jurnal::class);

        $filters = collect($request->input('filters', []))->filter(fn($value) => $value !== '');
        $search = trim((string) $request->input('search', ''));
        $fields = ['no_jurnal', 'tanggal', 'sumber_transaksi', 'keterangan', 'total_debit', 'total_kredit'];
        $query = Jurnal::query()
            ->orderByDesc('tanggal')
            ->orderByDesc('id');

        $query
            ->when($request->filled('sumber_transaksi'), fn($builder) => $builder->where('sumber_transaksi', $request->input('sumber_transaksi')))
            ->when($request->filled('status'), fn($builder) => $builder->where('status', $request->input('status')))
            ->when($request->filled('date_from'), fn($builder) => $builder->whereDate('tanggal', '>=', $request->input('date_from')))
            ->when($request->filled('date_to'), fn($builder) => $builder->whereDate('tanggal', '<=', $request->input('date_to')));

        if ($search !== '') {
            $query->where(function ($builder) use ($fields, $search) {
                foreach ($fields as $field) {
                    $builder->orWhere($field, 'like', "%{$search}%");
                }
            });
        }

        foreach ($filters as $field => $value) {
            if (in_array($field, $fields, true)) {
                $query->where($field, 'like', "%{$value}%");
            }
        }

        $rows = $query->limit(5000)->get()->map(fn($row) => [
            'no_jurnal' => $row->no_jurnal,
            'tanggal' => $row->tanggal ? \Carbon\Carbon::parse($row->tanggal)->format('d-m-Y') : '-',
            'sumber_transaksi' => $row->sumber_transaksi,
            'keterangan' => $row->keterangan ?: '-',
            'total_debit' => 'Rp ' . \App\Support\Rupiah::angka($row->total_debit),
            'total_kredit' => 'Rp ' . \App\Support\Rupiah::angka($row->total_kredit),
        ]);

        return Pdf::loadView('reports.table-pdf', [
            'title' => 'Daftar Jurnal',
            'columns' => [
                ['key' => 'no_jurnal', 'label' => 'No Jurnal', 'align' => 'left'],
                ['key' => 'tanggal', 'label' => 'Tanggal', 'align' => 'left'],
                ['key' => 'sumber_transaksi', 'label' => 'Sumber', 'align' => 'left'],
                ['key' => 'keterangan', 'label' => 'Keterangan', 'align' => 'left'],
                ['key' => 'total_debit', 'label' => 'Total Debit', 'align' => 'right'],
                ['key' => 'total_kredit', 'label' => 'Total Kredit', 'align' => 'right'],
            ],
            'rows' => $rows,
            'search' => $search,
            'filters' => $filters,
            'generatedAt' => now(),
        ])->setPaper('a4', 'landscape')->stream('daftar-jurnal.pdf');
    }

    public function reportExcel(Request $request)
    {
        $this->authorize('viewAny', Jurnal::class);

        $filters = collect($request->input('filters', []))->filter(fn($value) => $value !== '');
        $search = trim((string) $request->input('search', ''));
        $fields = ['no_jurnal', 'tanggal', 'sumber_transaksi', 'keterangan', 'total_debit', 'total_kredit'];
        $query = Jurnal::query()
            ->orderByDesc('tanggal')
            ->orderByDesc('id');

        $query
            ->when($request->filled('sumber_transaksi'), fn($builder) => $builder->where('sumber_transaksi', $request->input('sumber_transaksi')))
            ->when($request->filled('status'), fn($builder) => $builder->where('status', $request->input('status')))
            ->when($request->filled('date_from'), fn($builder) => $builder->whereDate('tanggal', '>=', $request->input('date_from')))
            ->when($request->filled('date_to'), fn($builder) => $builder->whereDate('tanggal', '<=', $request->input('date_to')));

        if ($search !== '') {
            $query->where(function ($builder) use ($fields, $search) {
                foreach ($fields as $field) {
                    $builder->orWhere($field, 'like', "%{$search}%");
                }
            });
        }

        foreach ($filters as $field => $value) {
            if (in_array($field, $fields, true)) {
                $query->where($field, 'like', "%{$value}%");
            }
        }

        $rows = $query->limit(5000)->get()->map(fn($row) => [
            'no_jurnal' => $row->no_jurnal,
            'tanggal' => $row->tanggal ? \Carbon\Carbon::parse($row->tanggal)->format('d-m-Y') : '-',
            'sumber_transaksi' => $row->sumber_transaksi,
            'keterangan' => $row->keterangan ?: '-',
            'total_debit' => (float) $row->total_debit,
            'total_kredit' => (float) $row->total_kredit,
        ]);

        $columns = [
            ['key' => 'no_jurnal', 'label' => 'No Jurnal'],
            ['key' => 'tanggal', 'label' => 'Tanggal'],
            ['key' => 'sumber_transaksi', 'label' => 'Sumber'],
            ['key' => 'keterangan', 'label' => 'Keterangan'],
            ['key' => 'total_debit', 'label' => 'Total Debit'],
            ['key' => 'total_kredit', 'label' => 'Total Kredit'],
        ];

        return Excel::download(new GenericTableExport($columns, $rows), 'daftar-jurnal-' . now()->format('Ymd-His') . '.xlsx');
    }

    public function create()
    {
        $this->authorize('create', Jurnal::class);

        $coas = BaganAkun::where('is_active', true)->where('is_postable', true)->orderBy('kode_akun')->get();
        $documentNumber = $this->numbers->preview(DocumentNumberService::FINANCIAL, 'JR');

        return view('jurnal.create', compact('coas', 'documentNumber'));
    }

    public function store(StoreJurnalRequest $request)
    {
        $validated = $request->validated();
        $this->periods->assertOpen($validated['tanggal'], 'Jurnal manual');

        $jurnal = DB::transaction(function () use ($validated) {
            $jurnal = Jurnal::create([
                'no_jurnal'        => $this->numbers->financial('JR'),
                'tanggal'          => $validated['tanggal'],
                'keterangan'       => $validated['keterangan'] ?? null,
                'sumber_transaksi' => 'MANUAL',
                'reff_id'          => null,
                'status'           => 'DRAFT',
                'created_by'       => Auth::id(),
                'total_debit'      => collect($validated['details'])->sum('debit'),
                'total_kredit'     => collect($validated['details'])->sum('kredit'),
            ]);
            $jurnal->details()->createMany($validated['details']);
            return $jurnal;
        });

        return response()->json([
            'success' => true,
            'message' => 'Header Jurnal berhasil dibuat.',
            'data'    => $jurnal
        ], 201);
    }

    public function show($id)
    {
        $jurnal = Jurnal::with(['details.coa'])->findOrFail($id);
        $this->authorize('view', $jurnal);

        return response()->json([
            'success' => true,
            'data'    => $jurnal
        ]);
    }

    public function edit($id)
    {
        $jurnal = Jurnal::with(['details.coa'])->findOrFail($id);
        $this->authorize('update', $jurnal);

        $coas = BaganAkun::where('is_active', true)->where('is_postable', true)->orderBy('kode_akun')->get();

        return view('jurnal.edit', compact('jurnal', 'coas'));
    }

    public function update(UpdateJurnalRequest $request, $id)
    {
        $jurnal = Jurnal::findOrFail($id);
        $this->authorize('update', $jurnal);

        $validated = $request->validated();
        $this->periods->assertOpen($validated['tanggal'], 'Jurnal manual');

        DB::transaction(function () use ($validated, $jurnal) {
            $this->kunciDraf($jurnal);
            $jurnal->update([
                'no_jurnal'        => $jurnal->no_jurnal,
                'tanggal'          => $validated['tanggal'],
                'keterangan'       => $validated['keterangan'] ?? null,
                'sumber_transaksi' => 'MANUAL',
                'reff_id'          => null,
                'total_debit'      => collect($validated['details'])->sum('debit'),
                'total_kredit'     => collect($validated['details'])->sum('kredit'),
            ]);
            $jurnal->details()->delete();
            $jurnal->details()->createMany($validated['details']);
        });

        return response()->json([
            'success' => true,
            'message' => 'Header Jurnal berhasil diperbarui.',
            'data'    => $jurnal
        ]);
    }

    public function destroy($id)
    {
        $jurnal = Jurnal::findOrFail($id);
        $this->authorize('delete', $jurnal);

        DB::transaction(function () use ($jurnal) {
            $this->kunciDraf($jurnal);
            $jurnal->details()->delete();
            $jurnal->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Jurnal beserta detailnya berhasil dihapus.'
        ]);
    }

    public function post($id)
    {
        $jurnal = Jurnal::findOrFail($id);
        $this->authorize('post', $jurnal);

        DB::transaction(function () use ($jurnal) {
            $jurnal = $this->kunciDraf($jurnal);
            [$debit, $credit] = $this->totalSeimbang($jurnal);
            $jurnal->update(['status' => 'PENDING_APPROVAL', 'total_debit' => $debit, 'total_kredit' => $credit]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Jurnal diajukan dan menunggu persetujuan Accounting Manager sebelum masuk buku besar.',
        ]);
    }

    public function approve($id)
    {
        $jurnal = Jurnal::findOrFail($id);
        $this->authorize('approve', $jurnal);

        DB::transaction(function () use ($jurnal) {
            $jurnal = $this->kunciMenunggu($jurnal);
            DokumenTerkunci::jika((int) $jurnal->created_by === (int) Auth::id(), 'Jurnal tidak bisa disetujui oleh pembuatnya sendiri.');
            [$debit, $credit] = $this->totalSeimbang($jurnal);
            $jurnal->update([
                'status' => 'POSTED',
                'posted_by' => Auth::id(),
                'posted_at' => now(),
                'total_debit' => $debit,
                'total_kredit' => $credit,
            ]);
        });

        return response()->json(['success' => true, 'message' => 'Jurnal disetujui, diposting, dan sekarang terkunci.']);
    }

    public function reject($id)
    {
        $jurnal = Jurnal::findOrFail($id);
        $this->authorize('approve', $jurnal);

        DB::transaction(function () use ($jurnal) {
            $this->kunciMenunggu($jurnal)->update(['status' => 'DRAFT']);
        });

        return response()->json(['success' => true, 'message' => 'Jurnal dikembalikan ke draft untuk diperbaiki.']);
    }

    private function kunciDraf(Jurnal $jurnal): Jurnal
    {
        return PenjagaDokumen::kunci($jurnal, fn(Jurnal $j) => $j->bisaDiubah(), 'Hanya jurnal manual berstatus draft yang bisa diubah, dihapus, atau diajukan.');
    }

    private function kunciMenunggu(Jurnal $jurnal): Jurnal
    {
        return PenjagaDokumen::kunci($jurnal, fn(Jurnal $j) => $j->bisaDiputuskan(), 'Jurnal ini tidak sedang menunggu persetujuan.');
    }

    private function totalSeimbang(Jurnal $jurnal): array
    {
        $this->periods->assertOpen($jurnal->tanggal, 'Jurnal manual');
        $debit = round((float) $jurnal->details()->sum('debit'), 2);
        $credit = round((float) $jurnal->details()->sum('kredit'), 2);
        abort_if($debit <= 0 || abs($debit - $credit) > 0.01, 422, 'Jurnal belum seimbang.');

        return [$debit, $credit];
    }

    public function reverse($id)
    {
        $source = Jurnal::with('details')->findOrFail($id);
        $this->authorize('reverse', $source);
        $this->periods->assertOpen(now(), 'Reversal jurnal manual');

        $reversal = DB::transaction(function () use ($source) {
            PenjagaDokumen::kunci($source, fn(Jurnal $j) => $j->bisaDibalik(), 'Hanya jurnal manual yang sudah diposting dan belum dibalik yang bisa dibalik.');
            $reversal = Jurnal::create([
                'no_jurnal' => $this->numbers->financial('JR', now()),
                'tanggal' => now()->toDateString(),
                'keterangan' => 'Pembalik jurnal ' . $source->no_jurnal,
                'sumber_transaksi' => 'REVERSAL',
                'reff_id' => $source->id,
                'status' => 'POSTED',
                'created_by' => Auth::id(),
                'posted_by' => Auth::id(),
                'posted_at' => now(),
                'reversal_of_id' => $source->id,
                'total_debit' => $source->total_kredit,
                'total_kredit' => $source->total_debit,
            ]);
            $reversal->details()->createMany($source->details->map(fn($line) => [
                'coa_id' => $line->coa_id,
                'debit' => $line->kredit,
                'kredit' => $line->debit,
                'keterangan' => 'Pembalik: ' . $line->keterangan,
            ])->all());
            $source->update(['status' => 'REVERSED']);
            return $reversal;
        });

        return response()->json(['success' => true, 'message' => "Jurnal dibalik oleh {$reversal->no_jurnal}."]);
    }
}
