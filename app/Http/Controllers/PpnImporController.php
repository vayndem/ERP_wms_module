<?php

namespace App\Http\Controllers;

use App\Http\Requests\BatalPpnImporRequest;
use App\Http\Requests\StorePpnImporRequest;
use App\Models\FakturPembelian;
use App\Models\PpnImpor;
use App\Services\PpnImporService;

class PpnImporController extends Controller
{
    public function __construct(private PpnImporService $impor) {}

    public function store(StorePpnImporRequest $request, FakturPembelian $faktur)
    {
        $impor = $this->impor->catat($faktur, $request->validated(), $request->user());

        return response()->json(['success' => true, 'message' => "PPN impor PIB {$impor->nomor_pib} dicatat.", 'data' => $impor], 201);
    }

    public function batal(BatalPpnImporRequest $request, PpnImpor $ppnImpor)
    {
        $impor = $this->impor->batalkan($ppnImpor, $request->validated('alasan'), $request->user());

        return response()->json(['success' => true, 'message' => "PPN impor PIB {$impor->nomor_pib} dibatalkan.", 'data' => $impor]);
    }
}
