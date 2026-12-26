<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Schema;
use App\Models\Bahan;
use App\Models\Gudang;
use App\Models\LayerPersediaan;
use App\Models\KategoriBahan;
use App\Models\StokGudang;
use App\Http\Requests\UpdateBahanRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

class BahanController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', Bahan::class);

        if ($request->ajax()) {
            $kategoriId = $request->input('kategori_id');
            $gudangId = $request->input('gudang_id');
            $gudangNama = $gudangId
                ? (Gudang::query()->whereKey($gudangId)->value('nama') ?? '-')
                : 'Seluruh gudang';

            $financial = $request->user()->can('viewFinancials', Bahan::class);
            $layerSummary = LayerPersediaan::query()
                ->select('bahan_id')
                ->selectRaw('COUNT(*) as layer_count')
                ->selectRaw('SUM(remaining_quantity) as layer_quantity')
                ->selectRaw("SUM(CASE WHEN stock_status = 'IN_TRANSIT' THEN remaining_quantity ELSE 0 END) as transit_quantity")
                ->when($gudangId, fn($query) => $query->where('gudang_id', $gudangId))
                ->groupBy('bahan_id');
            $stockSummary = StokGudang::query()->select('bahan_id')
                ->selectRaw('SUM(stok_tersedia) as stok_tersedia')
                ->selectRaw('SUM(stok_dipesan) as stok_dipesan')
                ->when($gudangId, fn($query) => $query->where('gudang_id', $gudangId))
                ->groupBy('bahan_id');
            if ($financial) {
                $layerSummary
                    ->selectRaw('SUM(remaining_quantity * unit_cost) as inventory_value')
                    ->selectRaw('CASE WHEN SUM(remaining_quantity) > 0 THEN SUM(remaining_quantity * unit_cost) / SUM(remaining_quantity) ELSE 0 END as average_cost');
            }

            $query = Bahan::with(['kategoriBahan', 'tipeBarang'])
                ->leftJoinSub($layerSummary, 'layer_summary', 'layer_summary.bahan_id', '=', 'bahans.id')
                ->leftJoinSub($stockSummary, 'stock_summary', 'stock_summary.bahan_id', '=', 'bahans.id')
                ->select(array_map(fn($kolom) => 'bahans.' . $kolom, array_values(array_diff(Schema::getColumnListing('bahans'), ['stok_onhand', 'stok_onpurchase']))))
                ->addSelect([
                    DB::raw('COALESCE(stock_summary.stok_tersedia, 0) as stok_onhand'),
                    DB::raw('COALESCE(stock_summary.stok_dipesan, 0) as stok_onpurchase'),
                    DB::raw('COALESCE(layer_summary.layer_count, 0) as layer_count'),
                    DB::raw('COALESCE(layer_summary.layer_quantity, 0) as layer_quantity'),
                    DB::raw('COALESCE(layer_summary.transit_quantity, 0) as stok_dalam_perjalanan'),
                ])
                ->when(!empty($kategoriId), function ($q) use ($kategoriId) {
                    return $q->where('kategori', $kategoriId);
                })
                ->when(!empty($gudangId), fn($q) => $q->whereNotNull('stock_summary.bahan_id'))
                ->when($request->boolean('bawah_planning'), fn($q) => $q->diBawahPlanning($gudangId ? (int) $gudangId : null));

            if ($financial) {
                $query->addSelect([
                    DB::raw('COALESCE(layer_summary.average_cost, 0) as average_cost'),
                    DB::raw('COALESCE(layer_summary.inventory_value, 0) as inventory_value'),
                ]);
            }

            $angkaStok = [
                'stok_onhand' => 'COALESCE(stock_summary.stok_tersedia, 0)',
                'stok_onpurchase' => 'COALESCE(stock_summary.stok_dipesan, 0)',
                'layer_quantity' => 'COALESCE(layer_summary.layer_quantity, 0)',
                'stok_dalam_perjalanan' => 'COALESCE(layer_summary.transit_quantity, 0)',
            ] + ($financial ? [
                'average_cost' => 'COALESCE(layer_summary.average_cost, 0)',
                'inventory_value' => 'COALESCE(layer_summary.inventory_value, 0)',
            ] : []);

            $dataTable = datatables()->of($query)
                ->whitelist(array_merge(['nama', 'kategori_nama'], array_keys($angkaStok)))
                ->filterColumn('kategori_nama', fn ($builder, $keyword) => $builder->whereHas('kategoriBahan', fn ($kategori) => $kategori->where('katnama', 'like', "%{$keyword}%")))
                ->orderColumn('kategori_nama', fn ($builder, $arah) => $builder->orderBy(KategoriBahan::select('katnama')->whereColumn((new KategoriBahan)->qualifyColumn('id'), 'bahans.kategori'), $arah))
                ->addColumn('kategori_nama', function ($row) {
                    return $row->kategoriBahan->katnama ?? '-';
                })
                ->addColumn('gudang_nama', fn() => $gudangNama)
                ->addColumn('tipe_barang_nama', function ($row) {
                    return $row->tipeBarang->katnama ?? '-';
                })
                ->addColumn(
                    'stock_status',
                    fn($row) =>
                    abs((float) $row->stok_onhand + (float) $row->stok_dalam_perjalanan - (float) $row->layer_quantity) <= 0.000001 ? 'VALID' : 'SELISIH'
                )
                ->addColumn('di_bawah_planning', fn($row) => (float) $row->stok_onhand < (float) $row->planning)
                ->addColumn('can_update', fn($row) => $request->user()->can('update', $row));

            foreach ($angkaStok as $kolom => $rumus) {
                $dataTable->filterColumn($kolom, fn ($builder, $keyword) => $builder->whereRaw("{$rumus} like ?", ["%{$keyword}%"]));
            }

            return $dataTable->make(true);
        }

        $kategoris = KategoriBahan::orderBy('katnama')->get();
        $gudangs = Gudang::where('aktif', true)->orderBy('nama')->get();

        $financial = $request->user()->can('viewFinancials', Bahan::class);

        return view('bahan.index', compact('kategoris', 'gudangs', 'financial'));
    }

    public function show(Bahan $bahan)
    {
        $this->authorize('view', $bahan);

        $bahan->load(['kategoriBahan', 'gudang', 'tipeBarang', 'stokGudangs.gudang']);
        $financial = request()->user()->can('viewFinancials', Bahan::class);
        $layers = LayerPersediaan::query()->with('gudang')->where('bahan_id', $bahan->id)
            ->orderByDesc('transaction_date')->orderByDesc('id')
            ->get($financial
                ? ['id', 'gudang_id', 'source_type', 'source_id', 'transaction_date', 'initial_quantity', 'remaining_quantity', 'unit_cost']
                : ['id', 'gudang_id', 'source_type', 'source_id', 'transaction_date', 'initial_quantity', 'remaining_quantity']);

        $dalamPerjalanan = LayerPersediaan::query()->with('gudang:id,nama')->where('bahan_id', $bahan->id)
            ->where('stock_status', 'IN_TRANSIT')->where('remaining_quantity', '>', 0)
            ->selectRaw('gudang_id, SUM(remaining_quantity) as jumlah')->groupBy('gudang_id')->get();

        return view('bahan.show', compact('bahan', 'layers', 'financial', 'dalamPerjalanan'));
    }

    public function edit(Bahan $bahan)
    {
        $this->authorize('update', $bahan);

        return view('bahan.edit', [
            'bahan' => $bahan,
            'kategoris' => KategoriBahan::orderBy('katnama')->get(),
            'gudangs' => Gudang::where('aktif', true)->orderBy('nama')->get(),
        ]);
    }

    public function update(UpdateBahanRequest $request, Bahan $bahan)
    {
        $data = $request->validated();
        $data['kategori'] = $bahan->kategori;
        $data['tipe_barang'] = $bahan->tipe_barang;
        $data['berat_kecil'] = $request->filled('satuan_kecil')
            ? (float) $data['berat_kecil']
            : 1;
        $data['satuan_kecil'] = $request->filled('satuan_kecil')
            ? trim((string) $data['satuan_kecil'])
            : null;
        $data['wajib_lot'] = $request->boolean('wajib_lot');
        $data['wajib_expiry'] = $request->boolean('wajib_expiry');

        $bahan->update($data);

        return redirect()->route('bahan.show', $bahan)
            ->with('success', 'Master bahan dan konversi satuan berhasil diperbarui.');
    }
}
