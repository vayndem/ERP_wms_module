<?php

namespace App\Services;

use App\Exceptions\AturanBisnis;
use App\Models\PembalikanDokumen;
use App\Models\Bahan;
use App\Models\FakturPembelian;
use App\Models\LayerPersediaan;
use App\Models\PembayaranFaktur;
use App\Models\PenerimaanBarang;
use App\Models\PenerimaanBarangDetail;
use App\Models\PemakaianBarang;
use App\Models\PesananPembelianDetail;
use App\Models\ReturPembelian;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InventoryReversalService
{
    public function __construct(
        private StokGudangService $stock,
        private WmsAccountingService $accounting,
        private DocumentNumberService $numbers,
        private AccountingPeriodService $periods,
        private DataPesananService $dataPesanan,
    ) {}

    public function reverseNpk(PemakaianBarang $npk, string $reason, ?int $userId = null): PembalikanDokumen
    {
        $this->periods->assertOpen(now(), 'Reversal NPK');
        return DB::transaction(function () use ($npk, $reason, $userId) {
            $actorId = $userId ?? Auth::id();
            $npk = PemakaianBarang::lockForUpdate()->findOrFail($npk->id);
            $this->assertNotReversed('NPK', $npk->id);
            if ($npk->status !== PemakaianBarang::POSTED) throw new AturanBisnis('Hanya NPK posted yang dapat dibalik.');
            $unitCost = (float) $npk->harga_satuan;
            $quantity = (float) $npk->jumlah_stok > 0 ? (float) $npk->jumlah_stok : (float) $npk->jumlah;
            if ($quantity <= 0) throw new AturanBisnis('Jumlah NPK tidak valid untuk reversal.');
            $pesananProduksi = $npk->data_pesanan_id ? \App\Models\DataPesanan::lockForUpdate()->find($npk->data_pesanan_id) : null;
            if ($pesananProduksi?->status === \App\Models\DataPesanan::DIBATALKAN) {
                throw new AturanBisnis("Perintah kerja {$pesananProduksi->nomor} sudah dibatalkan dan biayanya sudah dihapus buku, jadi NPK-nya tidak bisa dibalik.");
            }
            if ($pesananProduksi) {
                $this->dataPesanan->hapusBiaya($pesananProduksi, \App\Models\DataPesananBiaya::NPK, (int) $npk->id);
            }
            $this->accounting->restoreStock($npk, false);
            $this->stock->masuk((int) $npk->id_gudang_asal, (int) $npk->id_barang, $quantity, $unitCost, 'REVERSAL_NPK', 'NPK', $npk->id, $reason, true, $actorId);
            $journal = $this->accounting->reverseAutomaticJournal('NPK', $npk->id, "Reversal NPK {$npk->kode}: {$reason}");
            $npk->update(['status' => PemakaianBarang::REVERSED]);
            return $this->record('NPK', $npk->id, $reason, $journal->id, $actorId);
        });
    }

    public function reverseLpb(PenerimaanBarang $lpb, string $reason, ?int $userId = null): PembalikanDokumen
    {
        $this->periods->assertOpen(now(), 'Reversal LPB');
        return DB::transaction(function () use ($lpb, $reason, $userId) {
            $actorId = $userId ?? Auth::id();
            $lpb = PenerimaanBarang::with('details')->lockForUpdate()->findOrFail($lpb->id);
            $this->assertNotReversed('LPB', $lpb->id);
            if ($lpb->status !== PenerimaanBarang::POSTED) throw new AturanBisnis('Hanya LPB posted aktif yang dapat dibalik.');
            if ($lpb->invoiceReceipts()->exists()) throw new AturanBisnis('LPB sudah ditagih. Void invoice terlebih dahulu.');
            $detailIds = $lpb->details->pluck('id');
            $sudahDipilahQc = LayerPersediaan::whereIn('source_id', $detailIds)->where(fn ($query) => $query
                ->where('source_type', 'like', 'QC_REJECT_%')
                ->orWhere(fn ($ditolak) => $ditolak->where('source_type', 'LPB_DETAIL')->where('stock_status', 'QC_HOLD')))->exists();
            if ($sudahDipilahQc) throw new AturanBisnis("LPB {$lpb->id_lpb} punya barang yang ditolak QC dan tidak bisa dibalik. Gunakan retur pembelian.");

            foreach ($lpb->details as $detail) {
                $layer = LayerPersediaan::where('source_type', 'LPB_DETAIL')->where('source_id', $detail->id)->lockForUpdate()->firstOrFail();
                if (abs((float) $layer->initial_quantity - (float) $layer->remaining_quantity) > 0.000001) {
                    throw new AturanBisnis("Stok LPB {$lpb->id_lpb} sudah digunakan dan tidak dapat dibalik langsung.");
                }
                $this->stock->keluar((int) $lpb->gudang_id, (int) $detail->id_bahan, (float) $detail->jumlah_barang_diterima, (float) $detail->harga, 'REVERSAL_LPB', 'LPB', $lpb->id, $reason, true, $actorId);
                $layer->update(['remaining_quantity' => 0, 'stock_status' => 'REVERSED']);
                $poLine = PesananPembelianDetail::where('no_po', $lpb->no_po)->where('bahan_id', $detail->id_bahan)->lockForUpdate()->first();
                if ($poLine) {
                    $poLine->decrement('diterima', min((float) $poLine->diterima, (float) $detail->jumlah_barang_diterima));
                    $poLine->refresh();
                    $restoreOrdered = min((float) $detail->jumlah_barang_diterima, max(0, (float) $poLine->jumlah - (float) $poLine->diterima));
                    if ($restoreOrdered > 0) {
                        Bahan::whereKey($detail->id_bahan)->increment('stok_onpurchase', $restoreOrdered);
                        $this->stock->tambahPesanan((int) $lpb->gudang_id, (int) $detail->id_bahan, $restoreOrdered);
                    }
                }
            }
            $journal = $this->accounting->reverseAutomaticJournal('LPB', $lpb->id, "Reversal LPB {$lpb->id_lpb}: {$reason}");
            $lpb->update(['cancelled_by' => $actorId, 'cancelled_at' => now(), 'cancellation_reason' => $reason, 'status' => PenerimaanBarang::REVERSED]);
            return $this->record('LPB', $lpb->id, $reason, $journal->id, $actorId);
        });
    }

    public function reverseReturPembelian(ReturPembelian $retur, string $reason, ?int $userId = null, ?string $notaDibatalkan = null): PembalikanDokumen
    {
        $this->periods->assertOpen(now(), 'Reversal retur pembelian');
        return DB::transaction(function () use ($retur, $reason, $userId, $notaDibatalkan) {
            $actorId = $userId ?? Auth::id();
            $retur = ReturPembelian::with('details')->lockForUpdate()->findOrFail($retur->id);
            $this->assertNotReversed('RETUR_PEMBELIAN', $retur->id);
            if ($retur->status !== ReturPembelian::POSTED) throw new AturanBisnis('Hanya retur pembelian posted yang dapat dibalik.');
            if ($retur->status_nota === ReturPembelian::NOTA_DISETUJUI && $notaDibatalkan !== $retur->nomor_nota_retur) {
                throw new AturanBisnis("Nota retur {$retur->nomor_nota_retur} sudah disetujui dan pembatalannya di Coretax belum dikonfirmasi pada permintaan ini. Tolak permintaan ini, lalu ajukan ulang dengan konfirmasi.");
            }
            $uangMuka = array_filter([$retur->advance_payment_id, $retur->ppn_advance_payment_id]);
            foreach ($uangMuka as $uangMukaId) {
                if (PembayaranFaktur::lockForUpdate()->findOrFail($uangMukaId)->pemakaianUangMuka()->lockForUpdate()->exists()) {
                    throw new AturanBisnis('Uang muka dari retur ini sudah dipakai pada pembayaran lain; batalkan pembayaran yang memakai uang muka tersebut terlebih dahulu.');
                }
            }
            $lpb = PenerimaanBarang::lockForUpdate()->findOrFail($retur->lpb_id);
            if (!$retur->invoice_id && $lpb->no_invoice) {
                throw new AturanBisnis("LPB retur ini sudah ditagih di faktur {$lpb->no_invoice} tanpa barang yang diretur. Batalkan faktur itu dulu.");
            }

            $this->stock->kunci((int) $lpb->gudang_id, PenerimaanBarangDetail::whereIn('id', $retur->details->pluck('lpb_detail_id'))->pluck('id_bahan')->all(),
                LayerPersediaan::whereIn('id', $retur->details->pluck('inventory_layer_id')->filter())->pluck('gudang_id')->all());

            foreach ($retur->details as $detail) {
                $lpbDetail = PenerimaanBarangDetail::lockForUpdate()->findOrFail($detail->lpb_detail_id);
                $layer = $detail->inventory_layer_id
                    ? LayerPersediaan::lockForUpdate()->findOrFail($detail->inventory_layer_id)
                    : LayerPersediaan::where('source_type', 'LPB_DETAIL')->where('source_id', $lpbDetail->id)->lockForUpdate()->firstOrFail();
                $layer->update(['remaining_quantity' => (float) $layer->remaining_quantity + (float) $detail->jumlah_retur]);
                $lpbDetail->update([
                    'jumlah_retur' => max(0, (float) $lpbDetail->jumlah_retur - (float) $detail->jumlah_retur),
                    'jumlah_tersisa' => (float) $lpbDetail->jumlah_tersisa + (float) $detail->jumlah_retur,
                ]);
                $this->stock->masuk((int) $layer->gudang_id, (int) $lpbDetail->id_bahan, (float) $detail->jumlah_retur, (float) $detail->harga, 'REVERSAL_RETUR_PEMBELIAN', 'RETUR_PEMBELIAN', $retur->id, $reason, true, $actorId);
            }

            if ($retur->invoice_id) {
                $invoice = FakturPembelian::lockForUpdate()->findOrFail($retur->invoice_id);
                $restoredGrandTotal = round((float) $invoice->grand_total + (float) $retur->hutang_reduction, 2);
                $restoredSisaTagihan = round((float) $invoice->sisa_tagihan + (float) $retur->hutang_reduction, 2);
                $invoice->update([
                    'grand_total' => $restoredGrandTotal,
                    'sisa_tagihan' => $restoredSisaTagihan,
                    'status' => FakturPembelian::paymentStatus($restoredGrandTotal, (float) $invoice->payments()->lockForUpdate()->sum('total_transaksi_pengurang_hutang')),
                ]);
            }
            if ($uangMuka) {
                PembayaranFaktur::whereKey($uangMuka)->update([
                    'status' => PembayaranFaktur::VOID,
                    'voided_by' => $actorId,
                    'voided_at' => now(),
                    'void_reason' => "Retur pembelian {$retur->no_retur} dibalik: {$reason}",
                ]);
            }

            $journal = $this->accounting->reverseAutomaticJournal('RETUR_PEMBELIAN', $retur->id, "Reversal retur pembelian {$retur->no_retur}: {$reason}");
            if ($retur->ppn_journal_id) {
                $this->accounting->reverseAutomaticJournal('NOTA_RETUR_PEMBELIAN', $retur->id, "Reversal nota retur {$retur->no_retur}: {$reason}");
            }
            $retur->update(['status' => ReturPembelian::REVERSED]);
            return $this->record('RETUR_PEMBELIAN', $retur->id, $reason, $journal->id, $actorId);
        });
    }

    private function assertNotReversed(string $type, int $id): void
    {
        if (PembalikanDokumen::where('document_type', $type)->where('document_id', $id)->exists()) throw new AturanBisnis('Dokumen sudah pernah dibalik.');
    }

    private function record(string $type, int $id, string $reason, int $journalId, ?int $userId): PembalikanDokumen
    {
        return PembalikanDokumen::create(['number' => $this->numbers->internal('RVS', 'DOC'), 'document_type' => $type, 'document_id' => $id, 'reason' => $reason, 'reversal_journal_id' => $journalId, 'created_by' => $userId, 'posted_at' => now()]);
    }
}
