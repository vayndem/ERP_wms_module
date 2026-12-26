<?php

namespace App\Http\Controllers;

use App\Exceptions\AturanBisnis;
use Illuminate\Database\QueryException;
use App\Http\Requests\StoreFakturPenjualanRequest;
use App\Http\Requests\StoreReturPenjualanRequest;
use App\Models\ReturPenjualan;
use App\Models\SuratJalan;
use App\Services\FakturPenjualanService;
use App\Services\HargaTersembunyi;
use App\Services\PenjualanService;
use App\Services\ReturPenjualanService;
use Illuminate\Http\Request;

class SuratJalanController extends Controller
{
    public function __construct(
        private PenjualanService $penjualan,
        private FakturPenjualanService $faktur,
        private ReturPenjualanService $retur,
    ) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', SuratJalan::class);

        $status = $request->input('status');

        $suratJalan = SuratJalan::with(['pelanggan', 'gudang', 'pesanan'])
            ->when($status, fn ($query) => $query->where('status', $status))
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        if ($request->user()->cannot('lihatHarga')) {
            HargaTersembunyi::dariModel($suratJalan->items());
        }

        return view('surat_jalan.index', compact('suratJalan', 'status'));
    }

    public function show(SuratJalan $suratJalan)
    {
        $this->authorize('view', $suratJalan);

        $suratJalan->load(['pelanggan', 'gudang', 'pesanan', 'details.bahan', 'details.alokasi.layer']);

        $lihatNilaiRetur = request()->user()->can('viewAny', \App\Models\FakturPenjualan::class);
        $daftarRetur = ReturPenjualan::where('surat_jalan_id', $suratJalan->id)->orderBy('tanggal')->orderBy('id');
        $lihatNilaiRetur
            ? $daftarRetur->with(['faktur', 'details.bahan'])
            : $daftarRetur->select(['id', 'nomor', 'tanggal', 'surat_jalan_id', 'status', 'status_nota'])
                ->with(['details:id,retur_penjualan_id,surat_jalan_detail_id,bahan_id,jumlah', 'details.bahan']);

        $belumTerfaktur = $this->faktur->sisaBelumTerfaktur($suratJalan);

        if (request()->user()->cannot('lihatHarga')) {
            HargaTersembunyi::dariModel([$suratJalan]);
        }

        return view('surat_jalan.show', [
            'suratJalan' => $suratJalan,
            'belumTerfaktur' => $belumTerfaktur,
            'lihatNilaiRetur' => $lihatNilaiRetur,
            'daftarRetur' => $daftarRetur->get(),
        ]);
    }

    public function post(Request $request, SuratJalan $suratJalan)
    {
        $this->authorize('post', $suratJalan);

        try {
            $this->penjualan->postingSuratJalan($suratJalan, $request->user());
        } catch (QueryException $e) {
            throw $e;
        } catch (AturanBisnis $e) {
            return back()->withErrors(['surat_jalan' => $e->getMessage()]);
        }

        return back()->with('success', 'Surat jalan diposting: stok berkurang dan jurnal harga pokok terbentuk.');
    }

    public function faktur(StoreFakturPenjualanRequest $request, SuratJalan $suratJalan)
    {
        try {
            $faktur = $this->faktur->buatDariSuratJalan($suratJalan, $request->validated(), $request->user());
        } catch (QueryException $e) {
            throw $e;
        } catch (AturanBisnis $e) {
            return back()->withErrors(['surat_jalan' => $e->getMessage()]);
        }

        return redirect()->route('faktur-penjualan.show', $faktur)
            ->with('success', "Faktur penjualan {$faktur->nomor} dibuat sebagai draft.");
    }

    public function retur(StoreReturPenjualanRequest $request, SuratJalan $suratJalan)
    {
        try {
            $retur = $this->retur->buat($suratJalan, $request->validated(), $request->user());
        } catch (QueryException $e) {
            throw $e;
        } catch (AturanBisnis $e) {
            return back()->withErrors(['surat_jalan' => $e->getMessage()]);
        }

        $saldo = $request->user()->can('lihatHarga') && (float) $retur->porsi_saldo > 0
            ? ' Rp ' . \App\Support\Rupiah::angka((float) $retur->porsi_saldo) . ' menjadi saldo pelanggan.'
            : '';

        return back()->with('success', "Retur penjualan {$retur->nomor} tercatat dan stok dikembalikan.{$saldo}");
    }
}
