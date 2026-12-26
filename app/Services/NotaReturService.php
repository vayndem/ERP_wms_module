<?php

namespace App\Services;

use App\Exceptions\AturanBisnis;
use App\Models\FakturPembelian;
use App\Models\FakturPenjualan;
use App\Models\ReturPembelian;
use App\Models\ReturPenjualan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class NotaReturService
{
    public function __construct(
        private WmsAccountingService $akuntansi,
        private AccountingPeriodService $periods,
        private FakturPenjualanService $faktur,
    ) {}

    public function isi(ReturPenjualan|ReturPembelian $retur, array $data, User $user): ReturPenjualan|ReturPembelian
    {
        return DB::transaction(function () use ($retur, $data, $user) {
            $retur = $retur::query()->lockForUpdate()->findOrFail($retur->getKey());

            if (!$retur->bisaIsiNotaRetur()) {
                throw new AturanBisnis('Nota retur ini tidak bisa diisi: sudah disetujui, tidak diperlukan, atau returnya sudah dibalik.');
            }

            $retur->update([
                'nomor_nota_retur' => $data['nomor_nota_retur'],
                'tanggal_nota_retur' => $data['tanggal_nota_retur'],
                'status_nota' => $data['status_nota'],
                'alasan_tolak_nota' => $data['status_nota'] === $retur::NOTA_DITOLAK ? $data['alasan_tolak_nota'] : null,
            ]);

            if ($data['status_nota'] === $retur::NOTA_DISETUJUI) {
                $retur instanceof ReturPenjualan
                    ? $this->balikPpnPenjualan($retur, $user)
                    : $this->balikPpnPembelian($retur, $user);
            }

            return $retur->fresh();
        });
    }

    private function tanggalJurnal($tanggalRetur): string
    {
        try {
            $this->periods->assertOpen($tanggalRetur, 'Nota retur');
        } catch (AturanBisnis) {
            return today()->toDateString();
        }

        return $tanggalRetur->toDateString();
    }

    private function balikPpnPenjualan(ReturPenjualan $retur, User $user): void
    {
        $faktur = FakturPenjualan::lockForUpdate()->findOrFail($retur->faktur_penjualan_id);

        if (blank($faktur->no_faktur_pajak)) {
            throw new AturanBisnis("Faktur {$faktur->nomor} belum punya nomor faktur pajak. Isi nomornya dulu sebelum menyetujui nota retur.");
        }

        $ppn = round((float) $retur->total_ppn, 2);
        $tanggal = $this->tanggalJurnal($retur->tanggal);
        $porsiPiutang = round(min($ppn, max(0, (float) $faktur->sisa_tagihan)), 2);
        $retur->update(['ppn_porsi_piutang' => $porsiPiutang, 'ppn_porsi_saldo' => round($ppn - $porsiPiutang, 2)]);

        $jurnal = $this->akuntansi->postNotaReturPenjualan($retur, $tanggal);
        $retur->update(['ppn_journal_id' => $jurnal->id]);

        $this->faktur->terapkanRetur($faktur, $retur, (float) $retur->ppn_porsi_piutang, (float) $retur->ppn_porsi_saldo, $tanggal, $user);
    }

    private function balikPpnPembelian(ReturPembelian $retur, User $user): void
    {
        $invoice = FakturPembelian::lockForUpdate()->findOrFail($retur->invoice_id);
        $this->akuntansi->postNotaReturPembelian($retur, $invoice, $this->tanggalJurnal($retur->tanggal), $user->id);
    }
}
