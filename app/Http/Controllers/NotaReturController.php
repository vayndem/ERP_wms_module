<?php

namespace App\Http\Controllers;

use App\Http\Requests\IsiNotaReturRequest;
use App\Models\ReturPembelian;
use App\Models\ReturPenjualan;
use App\Services\NotaReturService;

class NotaReturController extends Controller
{
    public function __construct(private NotaReturService $layanan) {}

    public function penjualan(IsiNotaReturRequest $request, ReturPenjualan $retur)
    {
        return $this->simpan($request, $retur);
    }

    public function pembelian(IsiNotaReturRequest $request, ReturPembelian $returPembelian)
    {
        return $this->simpan($request, $returPembelian);
    }

    private function simpan(IsiNotaReturRequest $request, ReturPenjualan|ReturPembelian $retur)
    {
        $retur = $this->layanan->isi($retur, $request->validated(), $request->user());
        $pesan = 'Nota retur tersimpan.';

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => $pesan, 'data' => $retur]);
        }

        return back()->with('success', $pesan);
    }
}
