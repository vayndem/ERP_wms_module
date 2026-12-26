<?php

namespace App\Http\Controllers;

use App\Services\NotaDiskonPembelianService;
use App\Services\RincianFakturPembelian;
use App\Exceptions\AturanBisnis;
use App\Services\PenjagaDokumen;
use App\Services\NomorFakturPajakService;
use App\Http\Requests\IsiNomorPajakPembelianRequest;
use App\Models\FakturPembelian;
use App\Models\NotaDiskonPembelian;
use App\Models\KodeObjekPajak;
use App\Models\PenerimaanBarang;
use App\Models\ReturPembelian;
use App\Models\Jurnal;
use App\Http\Requests\StoreFakturPembelianRequest;
use App\Http\Requests\UpdateFakturPembelianRequest;
use App\Policies\FakturPembelianPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Services\WmsAccountingService;
use App\Models\TaxRate;
use App\Models\Supplier;
use App\Models\User;
use App\Services\DocumentNumberService;
use App\Services\KapitalisasiAsetService;
use App\Services\NotifikasiService;
use App\Services\ThreeWayMatchService;
use App\Exports\GenericTableExport;
use Maatwebsite\Excel\Facades\Excel;

class FakturPembelianController extends Controller
{
    public function __construct(private WmsAccountingService $accounting, private DocumentNumberService $numbers, private ThreeWayMatchService $matching, private NotifikasiService $notifikasi, private KapitalisasiAsetService $kapitalisasi) {}
    public function index(Request $request)
    {
        $this->authorize('viewAny', FakturPembelian::class);

        if ($request->ajax()) {
            $paymentStatus = $request->input('payment_status');
            $query = FakturPembelian::with(['supplier'])
                ->withExists(['payments as memiliki_pembayaran', 'jurnalFaktur as memiliki_jurnal_faktur'])
                ->when(
                    in_array((string) $paymentStatus, [FakturPembelian::PENDING_APPROVAL, FakturPembelian::UNPAID, FakturPembelian::PARTIALLY_PAID, FakturPembelian::PAID], true),
                    fn($query) => $query->where('status', $paymentStatus)
                )
                ->when($request->filled('focus'), fn($query) => $query->whereKey($request->integer('focus')));

            return datatables()->of($query)
                ->whitelist(['no_invoice', 'tanggal', 'tgl_deadline_pembayaran', 'grand_total', 'sisa_tagihan', 'supplier_nama', 'status_pembayaran'])
                ->filterColumn('status_pembayaran', fn ($builder, $keyword) => $builder->whereIn('status', FakturPembelian::statusDariLabel($keyword)))
                ->filterColumn('grand_total', fn ($builder, $keyword) => $this->cariNominal($builder, 'grand_total', $keyword))
                ->filterColumn('sisa_tagihan', fn ($builder, $keyword) => $this->cariNominal($builder, 'sisa_tagihan', $keyword))
                ->orderColumn('status_pembayaran', 'status $1')
                ->orderColumn('supplier_nama', fn ($builder, $arah) => $builder->orderBy(\App\Models\Supplier::select('nama')->whereColumn((new \App\Models\Supplier)->qualifyColumn('id'), $builder->qualifyColumn('kode_supplier')), $arah))
                ->filterColumn('supplier_nama', function ($query, $keyword) {
                    $query->whereHas('supplier', function ($supplier) use ($keyword) {
                        $supplier->where('nama', 'like', "%{$keyword}%");
                    });
                })
                ->addIndexColumn()
                ->addColumn('supplier_nama', function ($row) {
                    return $row->supplier->nama ?? '-';
                })
                ->addColumn('can_update', function ($row) use ($request) {
                    return $request->user()->can('update', $row) && $row->bisaDiubah();
                })
                ->addColumn('can_delete', function ($row) use ($request) {
                    return $request->user()->can('delete', $row) && $row->bisaDibatalkan();
                })
                ->addColumn('can_pay', function ($row) use ($request) {
                    return $request->user()->can('pay', $row) && $row->bisaDibayar();
                })
                ->addColumn('can_approve', function ($row) use ($request) {
                    return $request->user()->can('approve', $row) && $row->bisaDisetujui();
                })
                ->addColumn('can_isi_nomor_pajak', function ($row) use ($request) {
                    return $request->user()->can('isiNomorPajak', $row) && $row->bisaIsiNomorPajak();
                })
                ->addColumn('status_nomor_pajak', fn ($row) => $row->status_nomor_pajak)
                ->addColumn('peringatan_ppn', fn ($row) => $row->peringatan_ppn)
                ->make(true);
        }

        $paymentNumber = $request->user()->isFinance()
            ? $this->numbers->preview(DocumentNumberService::FINANCIAL, 'PY')
            : null;
        return view('faktur_pembelian.index', compact('paymentNumber'));
    }

    public function reportPdf(Request $request)
    {
        $this->authorize('viewAny', FakturPembelian::class);

        $filters = collect($request->input('filters', []))->filter(fn($value) => $value !== '');
        $search = trim((string) $request->input('search', ''));
        $query = FakturPembelian::with('supplier')->latest('tanggal');

        if ($search !== '') {
            $query->where(fn($q) => $q->where('no_invoice', 'like', "%{$search}%")
                ->orWhere('tanggal', 'like', "%{$search}%")
                ->orWhere('tgl_deadline_pembayaran', 'like', "%{$search}%")
                ->orWhere('status', 'like', "%{$search}%")
                ->orWhereHas('supplier', fn($supplier) => $supplier->where('nama', 'like', "%{$search}%")));
        }

        foreach (['no_invoice', 'tanggal', 'tgl_deadline_pembayaran', 'grand_total', 'sisa_tagihan'] as $field) {
            if ($filters->has($field)) {
                $query->where($field, 'like', "%{$filters[$field]}%");
            }
        }
        if ($filters->has('status_pembayaran')) {
            $query->where('status', 'like', "%{$filters['status_pembayaran']}%");
        }
        if ($filters->has('supplier_nama')) {
            $query->whereHas('supplier', fn($supplier) => $supplier->where('nama', 'like', "%{$filters['supplier_nama']}%"));
        }

        $faktur = $query->limit(5000)->get();
        $rincian = app(RincianFakturPembelian::class)->untuk($faktur);
        $angka = fn ($nilai) => 'Rp ' . \App\Support\Rupiah::angka((float) $nilai);
        $rows = $faktur->map(fn ($row) => $this->barisEkspor($row, $rincian[$row->id]));
        $columns = collect($this->kolomEkspor())
            ->reject(fn ($kolom) => ($kolom['hanya_bila_ada'] ?? false) && $rows->every(fn ($baris) => !$baris[$kolom['key']]));
        $rows = $rows->map(fn (array $baris) => collect($baris)
            ->map(fn ($nilai) => is_float($nilai) ? $angka($nilai) : $nilai)->all());

        return Pdf::loadView('reports.table-pdf', [
            'title' => 'Daftar Faktur Pembelian',
            'columns' => $columns->values()->all(),
            'rows' => $rows,
            'search' => $search,
            'filters' => $filters,
            'generatedAt' => now(),
        ])->setPaper('a4', 'landscape')->stream('daftar-invoice-lpb.pdf');
    }

    public function reportExcel(Request $request)
    {
        $this->authorize('viewAny', FakturPembelian::class);

        $filters = collect($request->input('filters', []))->filter(fn($value) => $value !== '');
        $search = trim((string) $request->input('search', ''));
        $query = FakturPembelian::with('supplier')->latest('tanggal');

        if ($search !== '') {
            $query->where(fn($q) => $q->where('no_invoice', 'like', "%{$search}%")
                ->orWhere('tanggal', 'like', "%{$search}%")
                ->orWhere('tgl_deadline_pembayaran', 'like', "%{$search}%")
                ->orWhere('status', 'like', "%{$search}%")
                ->orWhereHas('supplier', fn($supplier) => $supplier->where('nama', 'like', "%{$search}%")));
        }

        foreach (['no_invoice', 'tanggal', 'tgl_deadline_pembayaran', 'grand_total', 'sisa_tagihan'] as $field) {
            if ($filters->has($field)) {
                $query->where($field, 'like', "%{$filters[$field]}%");
            }
        }
        if ($filters->has('status_pembayaran')) {
            $query->where('status', 'like', "%{$filters['status_pembayaran']}%");
        }
        if ($filters->has('supplier_nama')) {
            $query->whereHas('supplier', fn($supplier) => $supplier->where('nama', 'like', "%{$filters['supplier_nama']}%"));
        }

        $faktur = $query->limit(5000)->get();
        $rincian = app(RincianFakturPembelian::class)->untuk($faktur);
        $rows = $faktur->map(fn ($row) => $this->barisEkspor($row, $rincian[$row->id]));

        return Excel::download(new GenericTableExport($this->kolomEkspor(), $rows), 'daftar-faktur-pembelian-' . now()->format('Ymd-His') . '.xlsx');
    }

    private function barisEkspor(FakturPembelian $faktur, array $rincian): array
    {
        $tanggal = fn ($nilai) => $nilai ? \Illuminate\Support\Carbon::parse($nilai)->format('d-m-Y') : '-';

        return [
            'no_invoice' => $faktur->no_invoice,
            'tanggal' => $tanggal($faktur->tanggal),
            'supplier_nama' => $faktur->supplier->nama ?? '-',
            'tgl_deadline_pembayaran' => $tanggal($faktur->tgl_deadline_pembayaran),
            'sub_total' => $rincian['sub_total'],
            'diskon' => $rincian['diskon'],
            'ppn' => $rincian['ppn'],
            'ppn_impor' => $rincian['ppn_impor'],
            'ongkir' => $rincian['ongkir'],
            'total_faktur' => $rincian['total_faktur'],
            'diskon_susulan' => $rincian['diskon_susulan'],
            'retur' => $rincian['retur'],
            'grand_total' => (float) $faktur->grand_total,
            'pembayaran' => $rincian['pembayaran'],
            'sisa_tagihan' => (float) $faktur->sisa_tagihan,
            'uang_muka_dari_diskon' => $rincian['uang_muka_dari_diskon'],
            'diskon_dipotong_pph' => round($rincian['diskon_susulan_penuh'] - $rincian['diskon_susulan'] - $rincian['uang_muka_dari_diskon'], 2),
            'uang_muka_dari_retur' => $rincian['uang_muka_dari_retur'],
            'status_pembayaran' => $faktur->status_pembayaran,
        ];
    }

    private function kolomEkspor(): array
    {
        $kiri = fn (string $key, string $label) => ['key' => $key, 'label' => $label, 'align' => 'left'];
        $kanan = fn (string $key, string $label, bool $bilaAda = false) => ['key' => $key, 'label' => $label, 'align' => 'right', 'hanya_bila_ada' => $bilaAda];

        return [
            $kiri('no_invoice', 'No Invoice'),
            $kiri('tanggal', 'Tanggal'),
            $kiri('supplier_nama', 'Supplier'),
            $kiri('tgl_deadline_pembayaran', 'Deadline'),
            $kanan('sub_total', 'Sub Total'),
            $kanan('diskon', 'Diskon Faktur'),
            $kanan('ppn', 'PPN'),
            $kanan('ppn_impor', 'PPN Impor', true),
            $kanan('ongkir', 'Ongkir'),
            $kanan('total_faktur', 'Total Faktur'),
            $kanan('diskon_susulan', 'Diskon Susulan'),
            $kanan('retur', 'Retur'),
            $kanan('grand_total', 'Setelah Pengurang'),
            $kanan('pembayaran', 'Pembayaran'),
            $kanan('sisa_tagihan', 'Sisa Tagihan'),
            $kanan('uang_muka_dari_diskon', 'Diskon Jadi Uang Muka', true),
            $kanan('diskon_dipotong_pph', 'Diskon Dipotong PPh', true),
            $kanan('uang_muka_dari_retur', 'Retur Jadi Uang Muka', true),
            $kiri('status_pembayaran', 'Status'),
        ];
    }

    public function create()
    {
        $this->authorize('create', FakturPembelian::class);
        $lpbs = PenerimaanBarang::whereNull('no_invoice')->where('status', PenerimaanBarang::POSTED)
            ->with(['pembelian.supplier', 'details', 'serviceDetails'])->orderBy('id_lpb', 'desc')->get();
        $supplierIds = $lpbs->pluck('pembelian.supplier_id')->filter()->unique()->values();
        $suppliers = Supplier::whereIn('id', $supplierIds)->orderBy('nama')->get();
        $kodeObjek = KodeObjekPajak::aktif()->orderBy('kode')->get(['kode', 'jenis_pph', 'deskripsi']);
        return view('faktur_pembelian.create', compact('lpbs', 'suppliers', 'kodeObjek'));
    }

    public function getLpbDetail($id_lpb)
    {
        $this->authorize('create', FakturPembelian::class);
        $lpb = PenerimaanBarang::where('id_lpb', $id_lpb)
            ->whereNull('no_invoice')
            ->where('status', PenerimaanBarang::POSTED)
            ->with(['details.bahan', 'serviceDetails.servicePoDetail.category', 'serviceDetails.allocations', 'pembelian.supplier'])
            ->firstOrFail();

        $subTotal = 0;
        $items = $lpb->details->map(function ($detail) use (&$subTotal) {
            $totalHarga = $detail->jumlahDitagih() * ($detail->harga ?? 0);
            $subTotal += $totalHarga;

            return [
                'id'                     => $detail->id,
                'id_bahan'               => $detail->id_bahan,
                'nama_bahan'             => $detail->bahan->nama ?? '-',
                'jumlah_barang_diterima' => $detail->jumlah_barang_diterima,
                'jumlah_retur'           => (float) $detail->jumlah_retur,
                'jumlah_ditagih'         => $detail->jumlahDitagih(),
                'harga'                  => $detail->harga ?? 0,
                'total_harga'            => $totalHarga,
            ];
        });
        foreach ($lpb->serviceDetails as $detail) {
            $subTotal += (float) $detail->amount;
            $items->push([
                'id' => $detail->id,
                'id_bahan' => null,
                'nama_bahan' => '[JASA] ' . $detail->servicePoDetail->description,
                'jumlah_barang_diterima' => '100% selesai',
                'harga' => $detail->amount,
                'total_harga' => $detail->amount,
            ]);
        }

        return response()->json([
            'success'   => true,
            'lpb'       => $lpb,
            'sub_total' => $subTotal,
            'items'     => $items
        ]);
    }

    private function pastikanBelumDitagih(array $lpbIds, ?int $kecualiFakturId = null): void
    {
        $lain = DB::table('wms_faktur_pembelian_penerimaan as p')
            ->join('wms_faktur_pembelian as f', 'f.id', '=', 'p.invoice_lpb_id')
            ->whereIn('p.lpb_id', $lpbIds)
            ->where('f.status', '!=', FakturPembelian::VOID)
            ->when($kecualiFakturId, fn($query) => $query->where('f.id', '!=', $kecualiFakturId))
            ->lockForUpdate()
            ->value('f.no_invoice');

        if ($lain !== null) {
            throw new AturanBisnis("Salah satu LPB sudah ditagih di faktur {$lain}.");
        }
    }

    private function hitungPajak(array $validated, Collection $lpbs, float $subTotal): array
    {
        $diskon = (float) $validated['diskon'];
        if ($diskon > round($subTotal, 2)) {
            throw new AturanBisnis('Diskon tidak boleh lebih besar dari nilai barang dan jasa.');
        }

        $nilaiJasa = (float) $lpbs->sum(fn($lpb) => (float) $lpb->serviceDetails->sum('amount'));
        $nilaiBarang = round($subTotal - $nilaiJasa, 2);
        $diskonJasa = $subTotal > 0 ? round($diskon * $nilaiJasa / $subTotal, 2) : 0.0;

        $jenisPph = $validated['jenis_pph'] ?? null;
        if (in_array($jenisPph, ['PPH23', 'PPH4A2'], true) && $nilaiJasa <= 0) {
            throw new AturanBisnis('PPh 23 dan PPh 4 ayat 2 hanya untuk tagihan jasa, sedangkan LPB yang dipilih tidak berisi jasa.');
        }
        if ($jenisPph === 'PPH22' && $nilaiBarang <= 0) {
            throw new AturanBisnis('PPh 22 hanya untuk pembelian barang, sedangkan LPB yang dipilih tidak berisi barang.');
        }

        $dasarPph = match ($jenisPph) {
            'PPH22' => round($nilaiBarang - ($diskon - $diskonJasa), 2),
            'PPH23' => round($nilaiJasa - $diskonJasa, 2),
            'PPH4A2' => round($nilaiJasa, 2),
            default => 0,
        };

        $tarifPpn = $validated['is_ppn'] ? TaxRate::rateFor('PPN', $validated['tanggal']) : 0;
        $dppPpn = !$validated['is_ppn'] ? 0
            : round($validated['diskon_di_faktur_pajak'] ? $subTotal - $diskon : $subTotal, 2);
        $ppn = TaxRate::ppnRupiah($dppPpn, $tarifPpn);

        return [
            'dpp_ppn' => $dppPpn,
            'tarif_ppn' => $tarifPpn,
            'ppn' => $ppn,
            'jenis_pph' => $jenisPph,
            'dasar_pph' => $dasarPph,
            'tarif_pph' => $jenisPph ? TaxRate::rateFor($jenisPph, $validated['tanggal']) : 0,
            'grand_total' => round($subTotal + $ppn + $validated['ongkir'] + $validated['ppn_impor'] - $diskon, 2),
        ];
    }

    public function store(StoreFakturPembelianRequest $request)
    {
        $validated = $request->validated();

        $invoice = DB::transaction(function () use ($validated) {
            $lpbs = PenerimaanBarang::whereIn('id', $validated['lpb_ids'])->whereNull('no_invoice')
                ->where('status', PenerimaanBarang::POSTED)
                ->with(['details', 'serviceDetails', 'pembelian'])->lockForUpdate()->get();
            if ($lpbs->count() !== count($validated['lpb_ids'])) {
                throw new AturanBisnis('Salah satu LPB sudah digunakan invoice lain.');
            }
            $this->pastikanBelumDitagih($validated['lpb_ids']);
            $supplierIds = $lpbs->pluck('pembelian.supplier_id')->unique();
            if ($supplierIds->count() !== 1 || (int) $supplierIds->first() !== (int) $validated['kode_supplier']) {
                throw new AturanBisnis('Semua LPB dalam satu invoice harus berasal dari supplier yang sama.');
            }
            $subTotal = $lpbs->sum(fn($lpb) => $this->receiptAmount($lpb));
            if ($subTotal <= 0) {
                throw new AturanBisnis('Semua barang pada LPB ini sudah diretur, jadi tidak ada yang bisa ditagih.');
            }

            $pajak = $this->hitungPajak($validated, $lpbs, $subTotal);

            $createdInvoice = FakturPembelian::create([
                'no_invoice'              => $validated['no_invoice'],
                'kode_supplier'           => $validated['kode_supplier'],
                'tanggal'                 => $validated['tanggal'],
                'tgl_deadline_pembayaran' => $validated['tgl_deadline_pembayaran'] ?? null,
                'sub_total'               => $subTotal,
                'jenis_pajak'             => $validated['is_ppn'] ? 'PPN' : 'NON_PPN',
                'dpp_ppn'                 => $pajak['dpp_ppn'],
                'tarif_ppn'               => $pajak['tarif_ppn'],
                'ppn'                     => $pajak['ppn'],
                'no_faktur_pajak'         => $validated['no_faktur_pajak'] ?? null,
                'tanggal_faktur_pajak'    => $validated['tanggal_faktur_pajak'] ?? null,
                'ppnbm'                   => $validated['ppnbm'] ?? 0,
                'kode_objek_pajak'        => $pajak['jenis_pph'] ? ($validated['kode_objek_pajak'] ?? null) : null,
                'jenis_pph'               => $pajak['jenis_pph'],
                'dasar_pph'               => $pajak['dasar_pph'],
                'tarif_pph'               => $pajak['tarif_pph'],
                'diskon'                  => $validated['diskon'],
                'diskon_di_faktur_pajak'  => $validated['diskon_di_faktur_pajak'],
                'ppn_faktur_pajak'        => $validated['ppn_faktur_pajak'] ?? null,
                'ongkir'                  => $validated['ongkir'],
                'ppn_impor'               => $validated['ppn_impor'],
                'pph'                     => 0,
                'grand_total'             => $pajak['grand_total'],
                'total_pembayaran'        => 0,
                'sisa_tagihan'            => $pajak['grand_total'],
                'note'                    => $validated['note'] ?? null,
                'mata_uang_asing'         => $validated['mata_uang_asing'] ?? null,
                'kurs'                    => $validated['kurs'] ?? null,
                'nilai_asing'             => $validated['nilai_asing'] ?? null,
                'status'                  => FakturPembelian::PENDING_APPROVAL,
            ]);

            foreach ($lpbs as $lpb) {
                $createdInvoice->receipts()->create([
                    'lpb_id' => $lpb->id,
                    'amount' => $this->receiptAmount($lpb),
                ]);
                $lpb->update(['no_invoice' => $validated['no_invoice']]);
            }

            $match = $this->matching->evaluate($createdInvoice);
            if ($match['status'] === 'BLOCKED') throw new AturanBisnis('Invoice gagal three-way matching dan diblokir.');

            return $createdInvoice;
        });

        $this->notifikasi->mintaPersetujuan(
            [User::ROLE_ACCOUNTING_MANAGER],
            'Faktur pembelian',
            'Faktur menunggu persetujuan Anda',
            $invoice->no_invoice . ' - Rp ' . number_format((float) $invoice->grand_total, 2, ',', '.'),
            route('faktur-pembelian.index'),
            $invoice->no_invoice,
        );

        return response()->json([
            'success' => true,
            'message' => 'Faktur pembelian berhasil dibuat, menunggu persetujuan Accounting Manager sebelum dicatat ke Jurnal COA.',
            'peringatan' => $invoice->kalimatPeringatanPpn(),
            'data'    => $invoice
        ], 201);
    }

    public function show($id)
    {
        $invoice = FakturPembelian::with(['supplier', 'payments.userFinance', 'payments.coaKasBank', 'payments.coaSelisih', 'lpbs.details.bahan'])->findOrFail($id);
        $this->authorize('view', $invoice);

        return response()->json([
            'success' => true,
            'data'    => array_merge($invoice->toArray(), [
                'can_update' => request()->user()->can('update', $invoice) && $invoice->bisaDiubah(),
                'can_delete' => request()->user()->can('delete', $invoice) && $invoice->bisaDibatalkan(),
                'can_pay' => request()->user()->can('pay', $invoice) && $invoice->bisaDibayar(),
                'can_approve' => request()->user()->can('approve', $invoice) && $invoice->bisaDisetujui(),
                'can_isi_nomor_pajak' => request()->user()->can('isiNomorPajak', $invoice) && $invoice->bisaIsiNomorPajak(),
                'status_nomor_pajak' => $invoice->status_nomor_pajak,
                'peringatan_ppn' => $invoice->peringatan_ppn,
                'nota_diskon' => app(NotaDiskonPembelianService::class)->daftar($invoice, request()->user()),
                'rincian' => app(RincianFakturPembelian::class)->untuk(collect([$invoice]))[$invoice->id],
                'daftar_retur' => app(RincianFakturPembelian::class)->daftarRetur($invoice),
                'ppn_impor_dibayar' => app(\App\Services\PpnImporService::class)->daftar($invoice),
                'bisa_catat_ppn_impor' => request()->user()->can('catatPpnImpor', FakturPembelian::class) && !in_array($invoice->status, [FakturPembelian::VOID, FakturPembelian::PENDING_APPROVAL], true),
                'can_buat_nota_diskon' => request()->user()->can('buatNotaDiskon', $invoice) && !in_array($invoice->status, [FakturPembelian::VOID, FakturPembelian::PENDING_APPROVAL], true),
                'can_setujui_nota_diskon' => request()->user()->can('setujuiNotaDiskon', $invoice),
            ])
        ]);
    }

    public function edit($id)
    {
        $invoice = FakturPembelian::with('lpbs')->findOrFail($id);
        $this->authorize('update', $invoice);

        $lpbs = PenerimaanBarang::where('status', PenerimaanBarang::POSTED)
            ->where(fn($query) => $query->whereNull('no_invoice')->orWhereIn('id', $invoice->lpbs->pluck('id')))
            ->whereHas('pembelian', fn($query) => $query->where('supplier_id', $invoice->kode_supplier))
            ->with(['pembelian.supplier', 'serviceDetails'])->get();
        $kodeObjek = KodeObjekPajak::aktif()->orderBy('kode')->get(['kode', 'jenis_pph', 'deskripsi']);
        return view('faktur_pembelian.edit', compact('invoice', 'lpbs', 'kodeObjek'));
    }

    public function update(UpdateFakturPembelianRequest $request, $id)
    {
        $invoice = FakturPembelian::findOrFail($id);
        $this->authorize('update', $invoice);

        $validated = $request->validated();

        DB::transaction(function () use ($validated, $invoice) {
            PenjagaDokumen::kunci($invoice, fn(FakturPembelian $d) => $d->bisaDiubah(), 'Faktur yang sudah disetujui, dijurnal, dibayar, atau dibatalkan tidak bisa diubah. Koreksi lewat pembatalan resmi.');
            PenerimaanBarang::whereIn('id', $invoice->lpbs()->lockForUpdate()->get()->pluck('id'))->update(['no_invoice' => null]);
            $lpbs = PenerimaanBarang::whereIn('id', $validated['lpb_ids'])->where('status', PenerimaanBarang::POSTED)
                ->with(['details', 'serviceDetails', 'pembelian'])->lockForUpdate()->get();
            $this->pastikanBelumDitagih($validated['lpb_ids'], $invoice->id);
            $supplierIds = $lpbs->pluck('pembelian.supplier_id')->unique();
            if (
                $lpbs->count() !== count($validated['lpb_ids'])
                || $supplierIds->count() !== 1
                || (int) $supplierIds->first() !== (int) $validated['kode_supplier']
            ) {
                throw new AturanBisnis('LPB tidak valid atau berasal dari supplier berbeda.');
            }
            $subTotal = $lpbs->sum(fn($lpb) => $this->receiptAmount($lpb));
            if ($subTotal <= 0) {
                throw new AturanBisnis('Semua barang pada LPB ini sudah diretur, jadi tidak ada yang bisa ditagih.');
            }
            $validated['ppn_impor'] = (float) $invoice->ppn_impor;
            $validated['ppnbm'] = (float) $invoice->ppnbm;
            $pajak = $this->hitungPajak($validated, $lpbs, $subTotal);
            $sisaTagihan = max(0, $pajak['grand_total'] - $invoice->total_pembayaran);

            $invoice->update([
                'no_invoice'              => $validated['no_invoice'],
                'kode_supplier'           => $validated['kode_supplier'],
                'tanggal'                 => $validated['tanggal'],
                'tgl_deadline_pembayaran' => $validated['tgl_deadline_pembayaran'] ?? null,
                'sub_total'               => $subTotal,
                'jenis_pajak'             => $validated['is_ppn'] ? 'PPN' : 'NON_PPN',
                'dpp_ppn'                 => $pajak['dpp_ppn'],
                'tarif_ppn'               => $pajak['tarif_ppn'],
                'ppn'                     => $pajak['ppn'],
                'no_faktur_pajak'         => $validated['no_faktur_pajak'] ?? null,
                'tanggal_faktur_pajak'    => $validated['tanggal_faktur_pajak'] ?? null,
                'ppnbm'                   => $validated['ppnbm'] ?? 0,
                'kode_objek_pajak'        => $pajak['jenis_pph'] ? ($validated['kode_objek_pajak'] ?? null) : null,
                'jenis_pph'               => $pajak['jenis_pph'],
                'dasar_pph'               => $pajak['dasar_pph'],
                'tarif_pph'               => $pajak['tarif_pph'],
                'diskon'                  => $validated['diskon'],
                'diskon_di_faktur_pajak'  => $validated['diskon_di_faktur_pajak'],
                'ppn_faktur_pajak'        => $validated['ppn_faktur_pajak'] ?? null,
                'ongkir'                  => $validated['ongkir'],
                'ppn_impor'               => $validated['ppn_impor'],
                'pph'                     => 0,
                'grand_total'             => $pajak['grand_total'],
                'sisa_tagihan'            => $sisaTagihan,
                'status'                  => FakturPembelian::PENDING_APPROVAL,
                'note'                    => $validated['note'] ?? null,
                'mata_uang_asing'         => $validated['mata_uang_asing'] ?? null,
                'kurs'                    => $validated['kurs'] ?? null,
                'nilai_asing'             => $validated['nilai_asing'] ?? null,
            ]);
            $invoice->receipts()->delete();
            foreach ($lpbs as $lpb) {
                $invoice->receipts()->create([
                    'lpb_id' => $lpb->id,
                    'amount' => $this->receiptAmount($lpb)
                ]);
                $lpb->update(['no_invoice' => $validated['no_invoice']]);
            }
            $match = $this->matching->evaluate($invoice);
            if ($match['status'] === 'BLOCKED') throw new AturanBisnis('Invoice gagal three-way matching dan diblokir.');
        });

        return response()->json([
            'success' => true,
            'message' => 'Faktur pembelian berhasil diperbarui, menunggu persetujuan Accounting Manager.',
            'peringatan' => $invoice->fresh()->kalimatPeringatanPpn(),
        ]);
    }

    public function approve($id)
    {
        $invoice = FakturPembelian::findOrFail($id);
        $this->authorize('approve', $invoice);

        DB::transaction(function () use ($invoice) {
            $invoice = FakturPembelian::lockForUpdate()->findOrFail($invoice->id);
            abort_if($invoice->status !== FakturPembelian::PENDING_APPROVAL, 422, 'Invoice ini tidak menunggu persetujuan.');

            $match = $this->matching->evaluate($invoice);
            if ($match['status'] === 'BLOCKED') throw new AturanBisnis('Invoice gagal three-way matching dan diblokir.');

            $invoice->update([
                'status' => FakturPembelian::UNPAID,
                'approved_by' => auth()->id(),
                'approved_at' => now(),
            ]);
            $this->accounting->postInvoice($invoice->fresh());
        });

        return response()->json([
            'success' => true,
            'message' => 'Faktur pembelian disetujui dan dicatat ke Jurnal COA (Hutang Usaha).',
        ]);
    }

    public function nomorPajak(IsiNomorPajakPembelianRequest $request, NomorFakturPajakService $nomorPajak)
    {
        $nomorPajak->isi($request->faktur(), $request->validated('no_faktur_pajak'), $request->validated('tanggal_faktur_pajak'));

        return response()->json(['success' => true, 'message' => 'Nomor faktur pajak tersimpan.']);
    }

    public function destroy($id)
    {
        $invoice = FakturPembelian::findOrFail($id);
        $this->authorize('delete', $invoice);

        DB::transaction(function () use ($invoice) {
            $invoice = PenjagaDokumen::kunci($invoice, fn(FakturPembelian $d) => $d->bisaDibatalkan(), 'Faktur yang sudah dibatalkan atau memiliki pembayaran tidak bisa dibatalkan.');
            if (ReturPembelian::where('invoice_id', $invoice->id)->where('status', ReturPembelian::POSTED)->lockForUpdate()->exists()) {
                throw new AturanBisnis('Faktur ini punya retur pembelian yang masih aktif. Balik retur tersebut dulu, baru batalkan faktur.');
            }
            if (\App\Models\PpnImpor::where('faktur_pembelian_id', $invoice->id)->where('status', \App\Models\PpnImpor::POSTED)->lockForUpdate()->exists()) {
                throw new AturanBisnis('Faktur ini punya PPN impor yang tercatat. Batalkan catatan PPN impornya dulu.');
            }
            if (NotaDiskonPembelian::where('faktur_pembelian_id', $invoice->id)->where('status', '!=', NotaDiskonPembelian::BATAL)->lockForUpdate()->exists()) {
                throw new AturanBisnis('Faktur ini punya nota diskon susulan. Faktur tidak bisa dibatalkan.');
            }
            $receipts = PenerimaanBarang::where('no_invoice', $invoice->no_invoice)->get();
            foreach ($receipts as $receipt) {
                $receipt->update(['no_invoice' => null]);
            }

            if ($invoice->status !== FakturPembelian::PENDING_APPROVAL) {
                $this->accounting->reverseAutomaticJournal(
                    'INVOICE_SUPPLIER',
                    $invoice->id,
                    'Pembatalan invoice supplier ' . $invoice->no_invoice
                );

                $this->batalkanKapitalisasi($invoice);
            }
            $invoice->receipts()->delete();
            $invoice->update([
                'voided_by' => auth()->id(),
                'voided_at' => now(),
                'void_reason' => 'Dibatalkan melalui sistem',
                'status' => FakturPembelian::VOID,
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Faktur pembelian berhasil dihapus.'
        ]);
    }

    private function syncJurnalInvoice(FakturPembelian $invoice): void
    {
        $this->accounting->postInvoice($invoice);
    }

    private function receiptAmount(PenerimaanBarang $lpb): float
    {
        return (float) $lpb->details->sum(fn($detail) => $detail->jumlahDitagih() * (float) $detail->harga)
            + (float) $lpb->serviceDetails->sum('amount');
    }
    private function batalkanKapitalisasi(FakturPembelian $invoice): void
    {
        $invoice->loadMissing('receipts.lpb.serviceDetails.servicePoDetail');

        foreach ($invoice->receipts->flatMap(fn ($receipt) => $receipt->lpb->serviceDetails) as $detail) {
            $this->kapitalisasi->batalkanDariJasa($detail);
        }
    }

    private function cariNominal($builder, string $kolom, string $cari): void
    {
        $angka = FakturPembelian::angkaDariCari($cari);

        $angka === null ? $builder->whereRaw('0 = 1') : $builder->where($kolom, 'like', "%{$angka}%");
    }
}
