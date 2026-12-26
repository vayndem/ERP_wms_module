<?php

namespace App\Http\Controllers;

use App\Http\Requests\BalikNotaDiskonRequest;
use App\Http\Requests\StoreNotaDiskonPembelianRequest;
use App\Models\NotaDiskonPembelian;
use App\Services\NotaDiskonPembelianService;
use Illuminate\Http\Request;

class NotaDiskonPembelianController extends Controller
{
    public function __construct(private NotaDiskonPembelianService $layanan) {}

    public function store(StoreNotaDiskonPembelianRequest $request)
    {
        $nota = $this->layanan->buat($request->faktur(), $request->validated(), $request->user());

        return response()->json(['success' => true, 'message' => 'Nota diskon tersimpan, menunggu persetujuan Accounting Manager.', 'data' => $nota], 201);
    }

    public function setujui(Request $request, NotaDiskonPembelian $nota)
    {
        $this->authorize('setujuiNotaDiskon', $nota->faktur);

        return response()->json(['success' => true, 'message' => 'Nota diskon disetujui dan dijurnal.', 'data' => $this->layanan->setujui($nota, $request->user())]);
    }

    public function balik(BalikNotaDiskonRequest $request, NotaDiskonPembelian $nota)
    {
        return response()->json(['success' => true, 'message' => 'Nota diskon yang sudah disetujui dibatalkan dengan jurnal pembalik.', 'data' => $this->layanan->balik($nota, $request->validated()['alasan'], $request->user())]);
    }

    public function batal(NotaDiskonPembelian $nota)
    {
        $this->authorize('buatNotaDiskon', $nota->faktur);

        return response()->json(['success' => true, 'message' => 'Nota diskon dibatalkan.', 'data' => $this->layanan->batalkan($nota)]);
    }
}
