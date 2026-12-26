<?php

namespace App\Http\Controllers;

use App\Http\Requests\PratinjauReturPembelianRequest;
use App\Http\Requests\StoreReturPembelianRequest;
use App\Services\NilaiReturPembelian;
use App\Models\FakturPembelian;
use App\Models\LayerPersediaan;
use App\Models\PenerimaanBarang;
use App\Models\PermintaanPersetujuan;
use App\Services\PersetujuanOperasiService;
use App\Models\PenerimaanBarangDetail;
use App\Models\ReturPembelian;
use App\Services\AccountingPeriodService;
use App\Services\DocumentNumberService;
use App\Services\StokGudangService;
use App\Services\WmsAccountingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReturPembelianController extends Controller
{
    private const KOLOM_TANPA_NILAI = ['id', 'no_retur', 'lpb_id', 'tanggal', 'alasan', 'status'];

    public function __construct(
        private WmsAccountingService $accounting,
        private StokGudangService $stokGudang,
        private AccountingPeriodService $periods,
        private DocumentNumberService $numbers
    ) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', ReturPembelian::class);

        if ($request->ajax()) {
            $lihatNilai = $request->user()->can('lihatNilai', ReturPembelian::class);
            $query = ReturPembelian::with('lpb')->select('wms_retur_pembelian.*');
            if ($lihatNilai) {
                $query->withSum('details as jumlah_pemasok', DB::raw('COALESCE(total_pemasok, total_harga)'));
            }

            $menunggu = array_flip(PermintaanPersetujuan::referensiMenunggu(PersetujuanOperasiService::REVERSE_RETUR, ReturPembelian::class));

            $tabel = datatables()->of($query)
                ->whitelist(array_merge(['no_retur', 'tanggal', 'alasan', 'status', 'id_lpb'], $lihatNilai ? ['total_nilai', 'status_nota', 'nomor_nota_retur', 'dpp', 'ppn', 'hutang_reduction'] : []))
                ->filterColumn('id_lpb', fn ($builder, $keyword) => $builder->whereHas('lpb', fn ($lpb) => $lpb->where('id_lpb', 'like', "%{$keyword}%")))
                ->orderColumn('id_lpb', fn ($builder, $arah) => $builder->orderBy(PenerimaanBarang::select('id_lpb')->whereColumn('wms_penerimaan_barang.id', 'wms_retur_pembelian.lpb_id'), $arah))
                ->addColumn('id_lpb', fn($row) => $row->lpb->id_lpb ?? '-')
                ->addColumn('status_label', fn($row) => $row->status === ReturPembelian::POSTED ? 'Aktif' : 'Dibalik')
                ->addColumn('bisa_lihat_nilai', fn() => $lihatNilai)
                ->addColumn('can_isi_nota_retur', fn($row) => $request->user()->can('isiNotaRetur', $row) && $row->bisaIsiNotaRetur())
                ->addColumn('can_balik', fn($row) => $request->user()->can('controlInventoryFinance') && $row->status === ReturPembelian::POSTED && !isset($menunggu[$row->id]))
                ->addColumn('menunggu_pembalikan', fn($row) => isset($menunggu[$row->id]))
                ->addColumn('perlu_konfirmasi_nota', fn($row) => $row->status_nota === ReturPembelian::NOTA_DISETUJUI);

            if (!$lihatNilai) {
                return $tabel->only([...self::KOLOM_TANPA_NILAI, 'id_lpb', 'status_label', 'bisa_lihat_nilai', 'can_isi_nota_retur', 'menunggu_pembalikan'])
                    ->make(true);
            }

            foreach (['total_pemasok', 'selisih_persediaan', 'porsi_diskon', 'nilai_bersih', 'ppn_dibukukan', 'total_pengurang'] as $kunci) {
                $tabel->editColumn($kunci, fn($row) => $row->rincianNilai((float) $row->jumlah_pemasok)[$kunci]);
            }

            return $tabel->make(true);
        }

        return view('retur_pembelian.index');
    }

    public function create()
    {
        $this->authorize('create', ReturPembelian::class);

        $lpbs = PenerimaanBarang::where('status', PenerimaanBarang::POSTED)
            ->where('document_type', '!=', 'SERVICE_BAP')
            ->with(['pembelian.supplier'])
            ->orderBy('id_lpb', 'desc')
            ->get();
        $statusFaktur = FakturPembelian::whereIn('no_invoice', $lpbs->pluck('no_invoice')->filter()->unique())
            ->orderBy('id')
            ->get(['no_invoice', 'status'])
            ->groupBy(fn (FakturPembelian $faktur) => mb_strtolower($faktur->no_invoice))
            ->map(fn ($kelompok) => $kelompok->first()->status);
        $lpbs = $lpbs
            ->reject(function (PenerimaanBarang $lpb) use ($statusFaktur) {
                $status = $lpb->no_invoice ? $statusFaktur->get(mb_strtolower($lpb->no_invoice)) : null;
                return $status !== null && in_array($status, [FakturPembelian::VOID, FakturPembelian::PENDING_APPROVAL], true);
            })
            ->values();
        $documentNumber = $this->numbers->preview(DocumentNumberService::EXTERNAL, 'RTV');

        return view('retur_pembelian.create', compact('lpbs', 'documentNumber'));
    }

    public function getLpbDetail(string $id_lpb)
    {
        $this->authorize('create', ReturPembelian::class);

        $lpb = PenerimaanBarang::where('id_lpb', $id_lpb)
            ->where('status', PenerimaanBarang::POSTED)
            ->with(['details.bahan', 'pembelian.supplier'])
            ->firstOrFail();

        $invoice = $lpb->no_invoice ? FakturPembelian::where('no_invoice', $lpb->no_invoice)->first() : null;
        abort_if($invoice && $invoice->status === FakturPembelian::VOID, 422, 'Invoice terkait LPB ini sudah dibatalkan.');
        abort_if($invoice && $invoice->status === FakturPembelian::PENDING_APPROVAL, 422, 'Invoice terkait LPB ini masih menunggu persetujuan Accounting Manager.');

        $lapisan = $this->lapisanPenerimaan($lpb->details->pluck('id'))
            ->where('remaining_quantity', '>', 0)
            ->orderBy('id')
            ->get()
            ->groupBy('source_id');

        $lihatNilai = request()->user()->can('lihatNilai', ReturPembelian::class);

        $items = $lpb->details->flatMap(fn (PenerimaanBarangDetail $detail) => ($lapisan[$detail->id] ?? collect())->map(fn (LayerPersediaan $layer) => [
            'id' => $detail->id,
            'layer_id' => $layer->id,
            'kondisi' => $layer->stock_status === 'QC_HOLD' ? 'DITOLAK_QC' : 'BAIK',
            'nama_bahan' => $detail->bahan->nama ?? '-',
            'jumlah_barang_diterima' => (float) $detail->jumlah_barang_diterima,
            'jumlah_tersedia_retur' => (float) $layer->remaining_quantity,
        ] + ($lihatNilai ? ['harga' => (float) $detail->harga] : [])))->values();

        return response()->json([
            'success' => true,
            'bisa_lihat_nilai' => $lihatNilai,
            'lpb' => [
                'id' => $lpb->id,
                'id_lpb' => $lpb->id_lpb,
                'supplier' => $lpb->pembelian->supplier->nama ?? '-',
                'no_invoice' => $lpb->no_invoice,
                'invoice_status' => $invoice?->status,
                'invoice_lunas' => $invoice !== null && (float) $invoice->sisa_tagihan <= 0,
            ] + ($lihatNilai ? ['invoice_sisa_tagihan' => $invoice ? (float) $invoice->sisa_tagihan : null] : []),
            'items' => $items,
        ]);
    }

    public function store(StoreReturPembelianRequest $request)
    {
        $validated = $request->validated();
        $user = $request->user();

        $retur = DB::transaction(function () use ($validated, $user) {
            $lpb = PenerimaanBarang::lockForUpdate()->findOrFail($validated['lpb_id']);
            abort_unless($user->bolehBertindakDiGudang((int) $lpb->gudang_id), 403, 'Anda tidak punya akses ke gudang LPB ini.');
            abort_if($lpb->status !== PenerimaanBarang::POSTED, 422, 'LPB harus berstatus posted.');
            abort_if($lpb->document_type === 'SERVICE_BAP', 422, 'Retur pembelian hanya berlaku untuk penerimaan barang, bukan jasa.');
            $invoice = $lpb->no_invoice ? FakturPembelian::where('no_invoice', $lpb->no_invoice)->first() : null;
            abort_if($invoice && $invoice->status === FakturPembelian::VOID, 422, 'Invoice terkait LPB ini sudah dibatalkan.');
            abort_if($invoice && $invoice->status === FakturPembelian::PENDING_APPROVAL, 422, 'Invoice terkait LPB ini masih menunggu persetujuan Accounting Manager.');
            $this->periods->assertOpen($validated['tanggal'], 'Retur pembelian');

            $retur = ReturPembelian::create([
                'no_retur' => $this->numbers->external('RTV'),
                'lpb_id' => $lpb->id,
                'tanggal' => $validated['tanggal'],
                'alasan' => $validated['alasan'],
                'status' => ReturPembelian::POSTED,
                'total_nilai' => 0,
                'created_by' => $user->id,
                'posted_at' => now(),
            ]);

            $this->stokGudang->kunci((int) $lpb->gudang_id, PenerimaanBarangDetail::whereIn('id', array_column($validated['details'], 'lpb_detail_id'))->pluck('id_bahan')->all(),
                LayerPersediaan::whereIn('id', array_filter(array_column($validated['details'], 'layer_id')))->pluck('gudang_id')->all());

            $totalNilai = 0;
            $detailRows = [];
            foreach ($validated['details'] as $line) {
                $lpbDetail = PenerimaanBarangDetail::lockForUpdate()->findOrFail($line['lpb_detail_id']);
                abort_if($lpbDetail->id_lpb !== $lpb->id_lpb, 422, 'Baris LPB yang dipilih tidak sesuai dengan LPB ini.');

                $layer = $this->lapisanPenerimaan([$lpbDetail->id])
                    ->when(
                        $line['layer_id'] ?? null,
                        fn ($query, $layerId) => $query->whereKey($layerId),
                        fn ($query) => $query->where('source_type', 'LPB_DETAIL')
                    )
                    ->lockForUpdate()
                    ->firstOrFail();
                $jumlahRetur = (float) $line['jumlah_retur'];
                abort_if(
                    $jumlahRetur > (float) $layer->remaining_quantity + 0.000001,
                    422,
                    "Jumlah retur untuk salah satu barang melebihi stok yang masih tersedia dari LPB ini."
                );

                $layer->update(['remaining_quantity' => (float) $layer->remaining_quantity - $jumlahRetur]);
                $sisaBaru = max(0, (float) $lpbDetail->jumlah_tersisa - $jumlahRetur);
                $lpbDetail->update([
                    'jumlah_retur' => (float) $lpbDetail->jumlah_retur + $jumlahRetur,
                    'jumlah_tersisa' => $sisaBaru,
                    'flag_dipakai' => $sisaBaru > 0 ? 1 : 0,
                ]);

                $harga = (float) $layer->unit_cost;
                $totalHarga = round($jumlahRetur * $harga, 2);
                $totalNilai += $totalHarga;

                $this->stokGudang->keluar(
                    (int) $layer->gudang_id,
                    (int) $lpbDetail->id_bahan,
                    $jumlahRetur,
                    $harga,
                    'RETUR_PEMBELIAN',
                    'RETUR_PEMBELIAN',
                    $retur->id,
                    "Retur pembelian {$retur->no_retur}"
                );

                $detailRows[] = [
                    'lpb_detail_id' => $lpbDetail->id,
                    'inventory_layer_id' => $layer->id,
                    'jumlah_retur' => $jumlahRetur,
                    'harga' => $harga,
                    'total_harga' => $totalHarga,
                    'total_pemasok' => round($jumlahRetur * (float) $lpbDetail->harga, 2),
                ];
            }

            $retur->details()->createMany($detailRows);
            $retur->update(['total_nilai' => $totalNilai]);

            $this->accounting->postReturPembelian($retur->fresh('details'));

            return $retur;
        });

        return response()->json([
            'success' => true,
            'message' => 'Retur pembelian berhasil dicatat, mengurangi stok dan GRNI.',
            'data' => $user->can('lihatNilai', ReturPembelian::class) ? $retur : $retur->only(self::KOLOM_TANPA_NILAI),
            'next_document_number' => $this->numbers->preview(DocumentNumberService::EXTERNAL, 'RTV'),
        ], 201);
    }

    public function pratinjau(PratinjauReturPembelianRequest $request, NilaiReturPembelian $nilaiRetur)
    {
        $data = $request->validated();

        return DB::transaction(function () use ($data, $nilaiRetur) {
            $lpb = PenerimaanBarang::findOrFail($data['lpb_id']);
            abort_unless(request()->user()->bolehBertindakDiGudang((int) $lpb->gudang_id), 403, 'Anda tidak punya akses ke gudang LPB ini.');
            $rincian = PenerimaanBarangDetail::where('id_lpb', $lpb->id_lpb)->get()->keyBy('id');

            $lapisan = $this->lapisanPenerimaan($rincian->keys())->get();
            $diminta = [];
            $baris = collect($data['details'])->map(function (array $line) use ($rincian, $lapisan, &$diminta) {
                $detail = $rincian->get((int) $line['lpb_detail_id']);
                abort_if(!$detail, 422, 'Baris LPB yang dipilih tidak sesuai dengan LPB ini.');
                $layer = $lapisan->where('source_id', $detail->id)->first(fn (LayerPersediaan $calon) => isset($line['layer_id'])
                    ? $calon->id === (int) $line['layer_id']
                    : $calon->source_type === 'LPB_DETAIL');
                abort_if(!$layer, 422, 'Stok dari baris LPB ini tidak tersedia untuk diretur.');
                $diminta[$layer->id] = ($diminta[$layer->id] ?? 0) + (float) $line['jumlah_retur'];
                abort_if(
                    $diminta[$layer->id] > (float) $layer->remaining_quantity + 0.000001,
                    422,
                    'Jumlah retur untuk salah satu barang melebihi stok yang masih tersedia dari LPB ini.'
                );

                return [
                    'lpb_detail_id' => $detail->id,
                    'harga' => (float) $detail->harga,
                    'jumlah_retur' => (float) $line['jumlah_retur'],
                    'total_pemasok' => round((float) $line['jumlah_retur'] * (float) $detail->harga, 2),
                ];
            })->values();
            $pemasok = round((float) $baris->sum('total_pemasok'), 2);
            $faktur = $lpb->no_invoice ? FakturPembelian::where('no_invoice', $lpb->no_invoice)->first() : null;
            $faktur = $faktur && !in_array($faktur->status, [FakturPembelian::VOID, FakturPembelian::PENDING_APPROVAL], true) ? $faktur : null;

            if (!request()->user()->can('lihatNilai', ReturPembelian::class)) {
                return response()->json(['success' => true, 'data' => [
                    'bisa_lihat_nilai' => false,
                    'ada_faktur' => $faktur !== null,
                    'baris' => $baris->map(fn (array $item) => ['lpb_detail_id' => $item['lpb_detail_id'], 'jumlah_retur' => $item['jumlah_retur']]),
                ]]);
            }

            return response()->json(['success' => true, 'data' => [
                'bisa_lihat_nilai' => true,
                'ada_faktur' => $faktur !== null,
                'baris' => $baris,
                'no_faktur_pajak_acuan' => $faktur?->nomorFakturPajakAcuan(),
            ] + ($faktur ? $nilaiRetur->hitung($faktur, $pemasok) : [
                'total_pemasok' => $pemasok, 'porsi_diskon' => 0.0, 'nilai_bersih' => $pemasok, 'dpp' => 0.0, 'ppn' => 0.0,
            ])]);
        });
    }

    private function lapisanPenerimaan(iterable $detailIds)
    {
        return LayerPersediaan::whereIn('source_id', $detailIds)
            ->where(fn ($query) => $query->where('source_type', 'LPB_DETAIL')->orWhere('source_type', 'like', 'QC_REJECT_%'));
    }

    public function show(ReturPembelian $returPembelian)
    {
        $this->authorize('view', $returPembelian);
        $returPembelian->load(['lpb.pembelian.supplier', 'details.lpbDetail.bahan', 'creator']);

        if (!request()->user()->can('lihatNilai', ReturPembelian::class)) {
            return response()->json(['success' => true, 'data' => $this->tanpaNilai($returPembelian) + [
                'bisa_lihat_nilai' => false,
                'can_isi_nota_retur' => false,
            ]]);
        }

        return response()->json(['success' => true, 'data' => $returPembelian->toArray()
            + $returPembelian->rincianNilai((float) $returPembelian->details->sum(fn ($detail) => (float) ($detail->total_pemasok ?? $detail->total_harga))) + [
            'bisa_lihat_nilai' => true,
            'no_faktur_pajak_acuan' => $returPembelian->invoice?->nomorFakturPajakAcuan(),
            'can_isi_nota_retur' => request()->user()->can('isiNotaRetur', $returPembelian) && $returPembelian->bisaIsiNotaRetur(),
        ]]);
    }

    private function tanpaNilai(ReturPembelian $retur): array
    {
        $retur->setVisible([...self::KOLOM_TANPA_NILAI, 'lpb', 'details', 'creator']);
        $retur->creator?->setVisible(['id', 'name']);
        $retur->lpb?->setVisible(['id', 'id_lpb', 'pembelian']);
        $retur->lpb?->pembelian?->setVisible(['id', 'no_po', 'supplier']);
        $retur->lpb?->pembelian?->supplier?->setVisible(['id', 'nama']);
        foreach ($retur->details as $detail) {
            $detail->setVisible(['id', 'lpb_detail_id', 'jumlah_retur', 'lpbDetail']);
            $detail->lpbDetail?->setVisible(['id', 'bahan']);
            $detail->lpbDetail?->bahan?->setVisible(['id', 'nama', 'satuan']);
        }

        return $retur->toArray();
    }
}
