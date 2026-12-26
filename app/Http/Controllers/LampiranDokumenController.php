<?php

namespace App\Http\Controllers;

use App\Exceptions\AturanBisnis;
use App\Models\Aset;
use Illuminate\Database\QueryException;
use App\Http\Requests\StoreLampiranDokumenRequest;
use App\Models\LampiranDokumen;
use App\Services\LampiranService;

class LampiranDokumenController extends Controller
{
    public function __construct(private LampiranService $lampiran) {}

    public function store(StoreLampiranDokumenRequest $request)
    {
        $validated = $request->validated();
        $induk = $this->lampiran->induk($validated['lampiran_type'], (int) $validated['lampiran_id']);

        $this->authorize($induk instanceof Aset ? 'viewFinancials' : 'view', $induk);

        try {
            $this->lampiran->simpan(
                $induk,
                $request->file('berkas'),
                $validated['kategori'],
                $validated['keterangan'] ?? null,
                $request->user(),
            );
        } catch (QueryException $e) {
            throw $e;
        } catch (AturanBisnis $e) {
            return back()->withErrors(['berkas' => $e->getMessage()]);
        }

        return back()->with('success', 'Lampiran berhasil diunggah.');
    }

    public function download(LampiranDokumen $lampiran)
    {
        $this->authorize('view', $lampiran);

        try {
            return $this->lampiran->unduh($lampiran);
        } catch (QueryException $e) {
            throw $e;
        } catch (AturanBisnis $e) {
            return back()->withErrors(['lampiran' => $e->getMessage()]);
        }
    }

    public function destroy(LampiranDokumen $lampiran)
    {
        $this->authorize('delete', $lampiran);

        $this->lampiran->hapus($lampiran);

        return back()->with('success', 'Lampiran berhasil dihapus.');
    }
}
