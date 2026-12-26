<?php

namespace App\Http\Controllers;

use App\Exceptions\DokumenTerkunci;
use App\Models\PesananPembelian;
use App\Models\PesananPembelianDetail;
use App\Models\RequestDetail;
use App\Http\Requests\StorePesananPembelianDetailRequest;
use App\Http\Requests\UpdatePesananPembelianDetailRequest;
use App\Services\MaterialRequestFulfillmentService;
use App\Traits\CalculatesPesananPembelianTotals;
use Illuminate\Support\Facades\DB;

class PesananPembelianDetailController extends Controller
{
    use CalculatesPesananPembelianTotals;

    public function __construct(private MaterialRequestFulfillmentService $fulfillment) {}

    public function index($no_po)
    {
        $pembelian = PesananPembelian::where('no_po', $no_po)->firstOrFail();
        $this->authorize('view', $pembelian);

        $details = PesananPembelianDetail::where('no_po', $no_po)->with('bahan')->get();

        return response()->json([
            'success' => true,
            'data'    => $details
        ]);
    }

    public function store(StorePesananPembelianDetailRequest $request, $no_po)
    {
        $pembelian = PesananPembelian::where('no_po', $no_po)->firstOrFail();

        $this->authorize('create', [PesananPembelianDetail::class, $pembelian]);

        $validated = $request->validated();

        DB::transaction(function () use ($pembelian, $validated) {
            $subExclude = $validated['jumlah'] * $validated['harga'];
            $subPpn = round(($subExclude * $pembelian->ppn) / 100, 2);

            $pembelian->details()->create([
                'bahan_id'          => $validated['bahan_id'],
                'jumlah'            => $validated['jumlah'],
                'harga'             => $validated['harga'],
                'exclude'           => $subExclude,
                'ppn'               => $subPpn,
                'include'           => $subExclude + $subPpn,
                'request_detail_id' => $validated['request_detail_id'] ?? null,
                'jenis'             => 0,
            ]);

            if (!empty($validated['request_detail_id'])) {
                $reqDetail = RequestDetail::find($validated['request_detail_id']);
                if ($reqDetail) {
                    $this->fulfillment->syncRealisasi($reqDetail);
                }
            }

            $this->recalculatePembelianTotals($pembelian);
        });

        return response()->json([
            'success' => true,
            'message' => 'Item detail berhasil ditambahkan ke PO.'
        ], 201);
    }

    public function update(UpdatePesananPembelianDetailRequest $request, PesananPembelianDetail $pembeliandetail)
    {
        $this->authorize('update', $pembeliandetail);

        $validated = $request->validated();
        $pembelian = $pembeliandetail->pembelian;

        DB::transaction(function () use ($pembeliandetail, $pembelian, $validated) {
            $this->tolakBilaMelanggarPenerimaan($pembeliandetail, (float) $validated['jumlah'], (float) $validated['harga']);
            $subExclude = $validated['jumlah'] * $validated['harga'];
            $subPpn = round(($subExclude * $pembelian->ppn) / 100, 2);

            $pembeliandetail->update([
                'jumlah'  => $validated['jumlah'],
                'harga'   => $validated['harga'],
                'exclude' => $subExclude,
                'ppn'     => $subPpn,
                'include' => $subExclude + $subPpn,
            ]);

            if ($pembeliandetail->request_detail_id) {
                $reqDetail = RequestDetail::find($pembeliandetail->request_detail_id);
                if ($reqDetail) {
                    $this->fulfillment->syncRealisasi($reqDetail);
                }
            }

            $this->recalculatePembelianTotals($pembelian);
        });

        return response()->json([
            'success' => true,
            'message' => 'Baris item detail berhasil diperbarui.'
        ]);
    }

    public function destroy(PesananPembelianDetail $pembeliandetail)
    {
        $this->authorize('delete', $pembeliandetail);

        $pembelian = $pembeliandetail->pembelian;

        DB::transaction(function () use ($pembeliandetail, $pembelian) {
            $this->tolakBilaMelanggarPenerimaan($pembeliandetail, null, null);
            $reqDetailId = $pembeliandetail->request_detail_id;

            $pembeliandetail->delete();

            if ($reqDetailId) {
                $reqDetail = RequestDetail::find($reqDetailId);
                if ($reqDetail) {
                    $this->fulfillment->syncRealisasi($reqDetail);
                }
            }

            if ($pembelian->details()->count() === 0) {
                $pembelian->delete();
            } else {
                $this->recalculatePembelianTotals($pembelian);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Item detail berhasil dihapus.'
        ]);
    }

    private function tolakBilaMelanggarPenerimaan(PesananPembelianDetail $detail, ?float $jumlah, ?float $harga): void
    {
        $baris = PesananPembelianDetail::lockForUpdate()->findOrFail($detail->id);
        DokumenTerkunci::jika(!$detail->pembelian->bisaDiubah(), 'PO yang sudah ditutup tidak bisa diubah.');

        if ((float) $baris->diterima <= 0) {
            return;
        }

        DokumenTerkunci::jika($jumlah === null, 'Baris yang barangnya sudah diterima tidak bisa dihapus.');
        DokumenTerkunci::jika($jumlah + 0.000001 < min((float) $baris->diterima, (float) $baris->jumlah), 'Jumlah tidak boleh di bawah barang yang sudah diterima.');
        DokumenTerkunci::jika(abs($harga - (float) $baris->harga) > 0.005, 'Harga barang yang sudah diterima tidak bisa diubah.');
    }
}
