<?php

namespace App\Services;

use App\Exceptions\AturanBisnis;
use App\Models\FakturPembelian;
use App\Models\PpnImpor;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PpnImporService
{
    public function __construct(private WmsAccountingService $accounting, private AccountingPeriodService $periods) {}

    public function catat(FakturPembelian $faktur, array $data, User $user): PpnImpor
    {
        $this->periods->assertOpen($data['tanggal'], 'Pencatatan PPN impor');

        return DB::transaction(function () use ($faktur, $data, $user) {
            $faktur = FakturPembelian::lockForUpdate()->findOrFail($faktur->id);
            if (in_array($faktur->status, [FakturPembelian::VOID, FakturPembelian::PENDING_APPROVAL], true)) {
                throw new AturanBisnis('PPN impor hanya dicatat untuk faktur yang sudah disetujui dan tidak dibatalkan.');
            }
            if (PpnImpor::where('nomor_pib', $data['nomor_pib'])->where('status', PpnImpor::POSTED)->lockForUpdate()->exists()) {
                throw new AturanBisnis("PIB {$data['nomor_pib']} sudah pernah dicatat.");
            }

            $impor = PpnImpor::create($data + [
                'faktur_pembelian_id' => $faktur->id,
                'status' => PpnImpor::POSTED,
                'dicatat_oleh' => $user->id,
            ]);
            $this->accounting->postPpnImpor($impor, $faktur);

            return $impor;
        });
    }

    public function batalkan(PpnImpor $impor, string $alasan, User $user): PpnImpor
    {
        return DB::transaction(function () use ($impor, $alasan, $user) {
            $impor = PpnImpor::lockForUpdate()->findOrFail($impor->id);
            if ($impor->status !== PpnImpor::POSTED) {
                throw new AturanBisnis('PPN impor ini sudah dibatalkan.');
            }
            $this->accounting->reverseAutomaticJournal('PPN_IMPOR', $impor->id, "Pembatalan PPN impor PIB {$impor->nomor_pib}: {$alasan}");
            $impor->update([
                'status' => PpnImpor::BATAL,
                'dibatalkan_oleh' => $user->id,
                'dibatalkan_pada' => now(),
                'alasan_batal' => $alasan,
            ]);

            return $impor;
        });
    }

    public function daftar(FakturPembelian $faktur): array
    {
        return PpnImpor::with('kasBank')->where('faktur_pembelian_id', $faktur->id)->orderBy('tanggal')->orderBy('id')->get()
            ->map(fn (PpnImpor $item) => [
                'id' => $item->id,
                'tanggal' => $item->tanggal->toDateString(),
                'nomor_pib' => $item->nomor_pib,
                'jumlah' => (float) $item->jumlah,
                'akun' => trim(($item->kasBank?->kode_akun ?? '') . ' ' . ($item->kasBank?->nama_akun ?? '')),
                'status' => $item->status,
                'alasan_batal' => $item->alasan_batal,
            ])->all();
    }
}
