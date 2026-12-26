<?php

namespace App\Http\Controllers;

use App\Exceptions\AturanBisnis;
use Illuminate\Database\QueryException;
use App\Http\Requests\Wms\InventoryFinancialActionRequest;
use App\Http\Requests\Wms\MatchInvoiceRequest;
use App\Http\Requests\Wms\ReverseInventoryDocumentRequest;
use App\Http\Requests\Wms\ReverseReturPembelianRequest;
use App\Http\Requests\Wms\StoreBiayaTambahanRequest;
use App\Models\FakturPembelian;
use App\Models\BiayaTambahan;
use App\Models\PenerimaanBarang;
use App\Models\PemakaianBarang;
use App\Models\ReturPembelian;
use App\Services\DocumentNumberService;
use App\Models\PermintaanPersetujuan;
use App\Services\PersetujuanOperasiService;
use App\Services\LandedCostService;
use App\Services\ThreeWayMatchService;
use Illuminate\Http\RedirectResponse;

class InventoryFinancialControlController extends Controller
{
    public function matchInvoice(MatchInvoiceRequest $request, FakturPembelian $invoice, ThreeWayMatchService $service): RedirectResponse
    {
        $service->evaluate(
            $invoice,
            (float) $request->input('price_tolerance', 0.5),
            (float) $request->input('quantity_tolerance', 0)
        );

        return back()->with('success', 'Three-way matching diperbarui.');
    }

    public function storeLandedCost(StoreBiayaTambahanRequest $request, LandedCostService $service, DocumentNumberService $numbers): RedirectResponse
    {
        $data = $request->validated();
        $cost = BiayaTambahan::create([
            'number' => $numbers->internal('LDC', 'INV'),
            'date' => $data['date'],
            'description' => $data['description'],
            'allocation_basis' => $data['allocation_basis'],
            'total_amount' => $data['total_amount'],
            'credit_coa_id' => $data['credit_coa_id'],
            'created_by' => $request->user()->id,
        ]);
        $service->allocate($cost, $data['layer_ids']);

        return back()->with('success', 'Draft landed cost dan alokasinya dibuat.');
    }

    public function postLandedCost(InventoryFinancialActionRequest $request, BiayaTambahan $landedCost, LandedCostService $service): RedirectResponse
    {
        $service->post($landedCost);

        return back()->with('success', 'Landed cost diposting ke layer dan GL.');
    }

    public function reverseLpb(ReverseInventoryDocumentRequest $request, PenerimaanBarang $lpb, PersetujuanOperasiService $persetujuan): RedirectResponse
    {
        return $this->ajukanPembalikan(
            $request,
            $persetujuan,
            PersetujuanOperasiService::REVERSE_LPB,
            "Pembalikan penerimaan barang {$lpb->id_lpb}",
            $lpb
        );
    }

    public function reverseNpk(ReverseInventoryDocumentRequest $request, PemakaianBarang $npk, PersetujuanOperasiService $persetujuan): RedirectResponse
    {
        return $this->ajukanPembalikan(
            $request,
            $persetujuan,
            PersetujuanOperasiService::REVERSE_NPK,
            "Pembalikan pemakaian barang {$npk->kode}",
            $npk
        );
    }

    public function reverseReturPembelian(ReverseReturPembelianRequest $request, ReturPembelian $returPembelian, PersetujuanOperasiService $persetujuan): RedirectResponse
    {
        return $this->ajukanPembalikan(
            $request,
            $persetujuan,
            PersetujuanOperasiService::REVERSE_RETUR,
            "Pembalikan retur pembelian {$returPembelian->no_retur}",
            $returPembelian,
            $returPembelian->status_nota === ReturPembelian::NOTA_DISETUJUI && $request->boolean('konfirmasi_nota_dibatalkan')
                ? ['nota_coretax_dibatalkan' => $returPembelian->nomor_nota_retur]
                : []
        );
    }

    private function ajukanPembalikan(
        ReverseInventoryDocumentRequest $request,
        PersetujuanOperasiService $persetujuan,
        string $subJenis,
        string $ringkasan,
        $dokumen,
        array $payload = []
    ): RedirectResponse {
        try {
            $permintaan = $persetujuan->ajukan(
                PermintaanPersetujuan::PEMBALIKAN_DOKUMEN,
                $subJenis,
                $ringkasan,
                $payload,
                (string) $request->validated('reason'),
                $request->user(),
                $dokumen
            );
        } catch (QueryException $e) {
            throw $e;
        } catch (AturanBisnis $e) {
            return back()->withErrors(['persetujuan' => $e->getMessage()]);
        }

        return back()->with('success', "Pembalikan diajukan sebagai {$permintaan->nomor} dan menunggu persetujuan Accounting Manager.");
    }
}
