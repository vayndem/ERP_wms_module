<?php

namespace App\Services;

use App\Exceptions\AturanBisnis;
use App\Exceptions\DokumenTerkunci;
use App\Models\Bahan;
use App\Models\LayerPersediaan;
use App\Models\Jurnal;
use App\Models\StockOpname;
use App\Models\StockOpnameDetail;
use App\Models\BaganAkun;
use App\Models\StokGudang;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class StockOpnameService
{
    public function __construct(
        private AccountingPeriodService $periods,
        private DocumentNumberService $numbers,
        private StokGudangService $stokGudang
    ) {}

    public function confirmPhysical(StockOpname $opname): void
    {
        $opname->loadMissing('details.bahan.tipeBarang');
        foreach ($opname->details as $detail) {
            $difference = (float) $detail->physical_quantity - (float) $detail->system_quantity;
            if (abs($difference) > 0 && !$detail->reason) {
                throw new AturanBisnis("Alasan selisih {$detail->bahan->nama} wajib diisi.");
            }
            $this->assertMapping($detail);
            $detail->update([
                'difference_quantity' => $difference,
                'physical_confirmed_by' => Auth::id(),
                'physical_confirmed_at' => now(),
                'valuation_confirmed_by' => null,
                'valuation_confirmed_at' => null,
            ]);
        }
    }

    public function confirmValuation(StockOpname $opname, array $costs): void
    {
        $opname->loadMissing('details.bahan.tipeBarang');
        $costs = collect($costs)->keyBy('id');
        foreach ($opname->details as $detail) {
            $difference = (float) $detail->difference_quantity;
            $cost = 0;
            $value = 0;
            if ($difference > 0) {
                $cost = (float) data_get($costs->get($detail->id), 'unit_cost', 0);
                if ($cost <= 0) {
                    throw new AturanBisnis("Harga koreksi positif {$detail->bahan->nama} wajib diisi Accounting.");
                }
                $value = round($difference * $cost, 2);
            } elseif ($difference < 0) {
                $value = $this->fifoValue($detail, abs($difference), $opname->warehouse_id, false);
                $cost = abs($difference) > 0 ? round($value / abs($difference), 4) : 0;
            }
            $this->assertMapping($detail);
            $detail->update([
                'unit_cost' => $cost,
                'difference_value' => $value,
                'valuation_confirmed_by' => Auth::id(),
                'valuation_confirmed_at' => now(),
            ]);
        }
    }

    public function hitungUlang(StockOpname $opname): void
    {
        $this->periods->assertOpen(now(), 'Stock opname');
        DB::transaction(function () use ($opname) {
            $opname = PenjagaDokumen::kunci($opname, fn (StockOpname $d) => $d->bisaDihitungUlang(), 'Hanya stock opname approved yang dapat dihitung ulang.');
            $saldo = StokGudang::where('gudang_id', $opname->warehouse_id)
                ->whereIn('bahan_id', $opname->details->pluck('bahan_id'))
                ->pluck('stok_tersedia', 'bahan_id');

            foreach ($opname->details as $detail) {
                $sistem = (float) ($saldo[$detail->bahan_id] ?? 0);
                $detail->update([
                    'system_quantity' => $sistem,
                    'difference_quantity' => (float) $detail->physical_quantity - $sistem,
                    'unit_cost' => 0,
                    'difference_value' => 0,
                    'physical_confirmed_by' => null,
                    'physical_confirmed_at' => null,
                    'valuation_confirmed_by' => null,
                    'valuation_confirmed_at' => null,
                ]);
            }

            $opname->update([
                'status' => StockOpname::DRAFT,
                'cutoff_at' => now(),
                'submitted_by' => null,
                'submitted_at' => null,
                'approved_by' => null,
                'approved_at' => null,
                'approval_note' => null,
            ]);
        });
    }

    public function batalkan(StockOpname $opname, string $alasan): void
    {
        DB::transaction(function () use ($opname, $alasan) {
            PenjagaDokumen::kunci($opname, fn (StockOpname $d) => $d->bisaDibatalkan(), 'Hanya stock opname approved yang dapat dibatalkan.')
                ->update(['status' => StockOpname::CANCELLED, 'approval_note' => $alasan]);
        });
    }

    public function post(StockOpname $opname): ?Jurnal
    {
        $this->periods->assertOpen($opname->cutoff_at, 'Stock opname');
        return DB::transaction(function () use ($opname) {
            $opname = StockOpname::lockForUpdate()->with('details.bahan.tipeBarang')->findOrFail($opname->id);
            DokumenTerkunci::jika($opname->status !== StockOpname::APPROVED, 'Hanya stock opname approved yang dapat diposting.');
            if ($opname->details->contains(fn($detail) => !$detail->physical_confirmed_at || !$detail->valuation_confirmed_at)) {
                throw new AturanBisnis('Konfirmasi fisik Gudang dan valuasi Accounting harus lengkap sebelum posting.');
            }

            $lines = [];
            foreach ($opname->details as $detail) {
                $bahan = Bahan::lockForUpdate()->findOrFail($detail->bahan_id);
                $saldo = StokGudang::where('gudang_id', $opname->warehouse_id)->where('bahan_id', $bahan->id)->lockForUpdate()->first();
                if (!$saldo || abs((float) $saldo->stok_tersedia - (float) $detail->system_quantity) > 0.000001) {
                    throw new AturanBisnis("Stok {$bahan->nama} berubah setelah penghitungan. Opname harus dihitung ulang.");
                }

                $difference = (float) $detail->difference_quantity;
                $value = (float) $detail->difference_value;
                if ($difference < 0) {
                    $value = $this->fifoValue($detail, abs($difference), $opname->warehouse_id, true);
                    $this->line($lines, $detail->bahan->tipeBarang->coa_beban_selisih_opname_id, $value, 0, "Beban selisih opname {$bahan->nama}", $opname->warehouse_id);
                    $this->line($lines, $detail->bahan->tipeBarang->coa_persediaan_id, 0, $value, "Pengurangan persediaan {$bahan->nama}", $opname->warehouse_id);
                    $this->stokGudang->keluar($opname->warehouse_id, $bahan->id, abs($difference), $detail->unit_cost, 'OPNAME_KELUAR', 'STOCK_OPNAME', $opname->id, $opname->number);
                } elseif ($difference > 0) {
                    LayerPersediaan::create([
                        'bahan_id' => $bahan->id,
                        'gudang_id' => $opname->warehouse_id,
                        'source_type' => 'STOCK_OPNAME_DETAIL',
                        'source_id' => $detail->id,
                        'transaction_date' => $opname->cutoff_at->toDateString(),
                        'initial_quantity' => $difference,
                        'remaining_quantity' => $difference,
                        'unit_cost' => $detail->unit_cost,
                    ]);
                    $this->line($lines, $detail->bahan->tipeBarang->coa_persediaan_id, $value, 0, "Penambahan persediaan {$bahan->nama}", $opname->warehouse_id);
                    $this->line($lines, $detail->bahan->tipeBarang->coa_koreksi_opname_id, 0, $value, "Koreksi positif opname {$bahan->nama}", $opname->warehouse_id);
                    $this->stokGudang->masuk($opname->warehouse_id, $bahan->id, $difference, $detail->unit_cost, 'OPNAME_MASUK', 'STOCK_OPNAME', $opname->id, $opname->number);
                }
            }

            $debit = round(collect($lines)->sum('debit'), 2);
            $credit = round(collect($lines)->sum('kredit'), 2);
            if ($debit > 0 && abs($debit - $credit) > 0.01) {
                throw new AturanBisnis('Jurnal stock opname tidak seimbang.');
            }

            $journal = null;
            if ($lines) {
                $journal = Jurnal::create([
                    'no_jurnal' => $this->numbers->financial('JR', $opname->cutoff_at),
                    'tanggal' => $opname->cutoff_at->toDateString(),
                    'keterangan' => 'Penyesuaian Stock Opname ' . $opname->number,
                    'sumber_transaksi' => 'STOCK_OPNAME',
                    'reff_id' => $opname->id,
                    'status' => 'POSTED',
                    'created_by' => Auth::id(),
                    'posted_by' => Auth::id(),
                    'posted_at' => now(),
                    'total_debit' => $debit,
                    'total_kredit' => $credit,
                ]);
                $journal->details()->createMany($lines);
            }
            $opname->update(['status' => StockOpname::POSTED, 'posted_by' => Auth::id(), 'posted_at' => now()]);
            return $journal;
        });
    }

    private function fifoValue(StockOpnameDetail $detail, float $quantity, int $warehouseId, bool $consume): float
    {
        $layers = LayerPersediaan::where('bahan_id', $detail->bahan_id)->where('gudang_id', $warehouseId)
            ->where('stock_status', 'AVAILABLE')
            ->whereDate('transaction_date', '<=', $detail->opname->cutoff_at)
            ->where('remaining_quantity', '>', 0)->orderBy('transaction_date')->orderBy('id')->lockForUpdate()->get();
        if ((float) $layers->sum('remaining_quantity') + 0.000001 < $quantity) {
            throw new AturanBisnis("Layer stok {$detail->bahan->nama} tidak mencukupi.");
        }
        $remaining = $quantity;
        $total = 0;
        foreach ($layers as $layer) {
            if ($remaining <= 0) break;
            $take = min($remaining, (float) $layer->remaining_quantity);
            $lineValue = round($take * (float) $layer->unit_cost, 2);
            $total += $lineValue;
            if ($consume) {
                DB::table('wms_stock_opname_alokasi')->insert([
                    'stock_opname_detail_id' => $detail->id,
                    'inventory_layer_id' => $layer->id,
                    'quantity' => $take,
                    'unit_cost' => $layer->unit_cost,
                    'total_cost' => $lineValue,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $layer->decrement('remaining_quantity', $take);
            }
            if ($consume && $layer->source_type === 'LPB_DETAIL') {
                DB::table('wms_penerimaan_barang_detail')->where('id', $layer->source_id)->update([
                    'jumlah_dipakai' => DB::raw('jumlah_dipakai + ' . (float) $take),
                    'jumlah_tersisa' => DB::raw('GREATEST(jumlah_tersisa - ' . (float) $take . ', 0)'),
                    'flag_dipakai' => DB::raw("CASE WHEN jumlah_tersisa - " . (float) $take . " > 0 THEN 1 ELSE 0 END"),
                    'updated_at' => now(),
                ]);
            }
            $remaining -= $take;
        }
        return round($total, 2);
    }

    private function assertMapping(StockOpnameDetail $detail): void
    {
        $category = $detail->bahan?->tipeBarang;
        if (!$category || !$category->coa_persediaan_id || !$category->coa_beban_selisih_opname_id || !$category->coa_koreksi_opname_id) {
            throw new AturanBisnis("Mapping COA stock opname kategori {$category?->katnama} belum lengkap.");
        }
        BaganAkun::assertUsable($category->coa_persediaan_id, [['ASET', 'DEBIT']], 'persediaan stock opname');
        BaganAkun::assertUsable($category->coa_beban_selisih_opname_id, [['BEBAN', 'DEBIT']], 'beban selisih stock opname');
        BaganAkun::assertUsable($category->coa_koreksi_opname_id, [['PENDAPATAN', 'KREDIT']], 'koreksi positif stock opname');
    }

    private function line(array &$lines, ?int $accountId, float $debit, float $credit, string $description, ?int $gudangId = null): void
    {
        if (!$accountId) throw new AturanBisnis("Mapping akun {$description} belum tersedia.");
        $lines[] = ['coa_id' => $accountId, 'gudang_id' => $gudangId, 'debit' => $debit, 'kredit' => $credit, 'keterangan' => $description];
    }
}
