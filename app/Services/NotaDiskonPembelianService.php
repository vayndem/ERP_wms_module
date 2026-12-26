<?php

namespace App\Services;

use App\Exceptions\AturanBisnis;
use App\Models\FakturPembelian;
use App\Models\NotaDiskonPembelian;
use App\Models\PembalikanDokumen;
use App\Models\PembayaranFaktur;
use Illuminate\Support\Collection;
use App\Models\ReturPembelian;
use App\Models\TaxRate;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class NotaDiskonPembelianService
{
    public const JENIS_PEMBALIKAN = 'NOTA_DISKON_PEMBELIAN';

    public function __construct(
        private WmsAccountingService $akuntansi,
        private AccountingPeriodService $periods,
        private DocumentNumberService $numbers,
    ) {}

    public function buat(FakturPembelian $faktur, array $data, User $user): NotaDiskonPembelian
    {
        return DB::transaction(function () use ($faktur, $data, $user) {
            $faktur = $this->kunciFaktur($faktur->id);
            $nilai = round((float) $data['nilai'], 2);
            $this->pastikanMuat($faktur, $nilai);

            $pengganti = $data['jenis'] === NotaDiskonPembelian::FP_PENGGANTI;
            if ($pengganti && $faktur->jenis_pajak !== 'PPN') {
                throw new AturanBisnis('Faktur ini tidak ber-PPN, jadi tidak ada Faktur Pajak pengganti.');
            }

            if ($pengganti) {
                $this->pastikanTanpaReturBerPpn($faktur);
            }

            $potong = $data['jenis'] === NotaDiskonPembelian::POTONG_PPH;

            return NotaDiskonPembelian::create([
                'nomor' => $data['nomor'],
                'tanggal' => $data['tanggal'],
                'faktur_pembelian_id' => $faktur->id,
                'jenis' => $data['jenis'],
                'nilai' => $nilai,
                'ppn' => $pengganti ? TaxRate::ppnRupiah($nilai, (float) $faktur->tarif_ppn) : 0,
                'pph' => $potong ? round((float) $data['pph'], 2) : 0,
                'no_faktur_pajak_pengganti' => $pengganti ? $data['no_faktur_pajak_pengganti'] : null,
                'tanggal_faktur_pajak_pengganti' => $pengganti ? $data['tanggal_faktur_pajak_pengganti'] : null,
                'nomor_bukti_potong' => $potong ? $data['nomor_bukti_potong'] : null,
                'alasan' => $data['alasan'] ?? null,
                'status' => NotaDiskonPembelian::MENUNGGU,
                'dibuat_oleh' => $user->id,
            ]);
        });
    }

    public function setujui(NotaDiskonPembelian $nota, User $user): NotaDiskonPembelian
    {
        return DB::transaction(function () use ($nota, $user) {
            $faktur = $this->kunciFaktur($nota->faktur_pembelian_id);
            $nota = $this->kunciNota($nota);
            $this->periods->assertOpen($nota->tanggal, 'Nota diskon pembelian');
            $this->pastikanMuat($faktur, (float) $nota->nilai, $nota->id);
            if ($nota->jenis === NotaDiskonPembelian::FP_PENGGANTI) {
                $this->pastikanTanpaReturBerPpn($faktur);
            }

            $this->akuntansi->postNotaDiskonPembelian($nota, $faktur, $user->id);
            $nota->update([
                'status' => NotaDiskonPembelian::DISETUJUI,
                'perlu_koreksi_pph' => $faktur->jenis_pph && (float) $faktur->payments()->lockForUpdate()->sum('potongan_pph') > 0,
                'disetujui_oleh' => $user->id,
                'disetujui_pada' => now(),
            ]);

            return $nota->fresh();
        });
    }

    public function batalkan(NotaDiskonPembelian $nota): NotaDiskonPembelian
    {
        return DB::transaction(function () use ($nota) {
            $nota = $this->kunciNota($nota);
            $nota->update(['status' => NotaDiskonPembelian::BATAL]);

            return $nota;
        });
    }

    public function balik(NotaDiskonPembelian $nota, string $alasan, User $user): NotaDiskonPembelian
    {
        return DB::transaction(function () use ($nota, $alasan, $user) {
            $faktur = $this->kunciFaktur($nota->faktur_pembelian_id);
            $nota = NotaDiskonPembelian::lockForUpdate()->findOrFail($nota->id);

            if ($nota->status !== NotaDiskonPembelian::DISETUJUI) {
                throw new AturanBisnis('Hanya nota diskon yang sudah disetujui yang bisa dibatalkan lewat pembalikan.');
            }

            $uangMuka = $nota->payment_id ? PembayaranFaktur::lockForUpdate()->findOrFail($nota->payment_id) : null;
            if ($uangMuka && $uangMuka->pemakaianUangMuka()->lockForUpdate()->exists()) {
                throw new AturanBisnis('Uang muka dari diskon ini sudah dipakai pada pembayaran lain; batalkan pembayaran yang memakai uang muka tersebut dulu.');
            }
            if (ReturPembelian::where('invoice_id', $faktur->id)->where('status', ReturPembelian::POSTED)
                ->where('created_at', '>=', $nota->disetujui_pada)->lockForUpdate()->exists()) {
                throw new AturanBisnis('Sudah ada retur sesudah diskon ini yang ikut menghitungnya. Balik retur itu dulu.');
            }
            if ($faktur->jenis_pph && $faktur->payments()->where('potongan_pph', '>', 0)
                ->where('created_at', '>=', $nota->disetujui_pada)->lockForUpdate()->exists()) {
                throw new AturanBisnis('Sudah ada pembayaran yang memotong PPh sesudah diskon ini, jadi diskon tidak bisa dibatalkan.');
            }

            $jurnal = $this->akuntansi->reverseAutomaticJournal('NOTA_DISKON_PEMBELIAN', $nota->id, "Pembatalan diskon susulan {$nota->nomor}: {$alasan}");

            $grandTotal = round((float) $faktur->grand_total + (float) $nota->porsi_hutang, 2);
            $faktur->update([
                'grand_total' => $grandTotal,
                'sisa_tagihan' => round((float) $faktur->sisa_tagihan + (float) $nota->porsi_hutang, 2),
                'status' => FakturPembelian::paymentStatus($grandTotal, (float) $faktur->payments()->lockForUpdate()->sum('total_transaksi_pengurang_hutang')),
            ]);
            $uangMuka?->update([
                'status' => PembayaranFaktur::VOID,
                'voided_by' => $user->id,
                'voided_at' => now(),
                'void_reason' => "Diskon susulan {$nota->nomor} dibatalkan: {$alasan}",
            ]);
            $nota->update(['status' => NotaDiskonPembelian::BATAL, 'perlu_koreksi_pph' => false]);
            PembalikanDokumen::create([
                'number' => $this->numbers->internal('RVS', 'DOC'),
                'document_type' => self::JENIS_PEMBALIKAN,
                'document_id' => $nota->id,
                'reason' => $alasan,
                'reversal_journal_id' => $jurnal->id,
                'created_by' => $user->id,
                'posted_at' => now(),
            ]);

            return $nota->fresh();
        });
    }

    public function daftar(FakturPembelian $faktur, User $user): Collection
    {
        $nota = NotaDiskonPembelian::where('faktur_pembelian_id', $faktur->id)->orderBy('id')->get();
        $pembalikan = PembalikanDokumen::where('document_type', self::JENIS_PEMBALIKAN)
            ->whereIn('document_id', $nota->pluck('id'))->get()->keyBy('document_id');
        $penyetuju = $user->can('setujuiNotaDiskon', $faktur);

        return $nota->map(function (NotaDiskonPembelian $item) use ($faktur, $pembalikan, $penyetuju) {
            $menunggu = $item->status === NotaDiskonPembelian::MENUNGGU;
            $pph = round((float) $item->pph, 2);
            $bayar = round((float) $item->nilai + (float) $item->ppn - $pph, 2);
            $hutang = $menunggu ? round(min($bayar, max(0, (float) $faktur->sisa_tagihan)), 2) : (float) $item->porsi_hutang;
            $batal = $item->status === NotaDiskonPembelian::BATAL;

            return $item->toArray() + [
                'pengaruh_hutang' => $batal ? 0.0 : $hutang,
                'pengaruh_uang_muka' => $batal ? 0.0 : ($menunggu ? round($bayar - $hutang, 2) : (float) $item->porsi_uang_muka),
                'pengaruh_pph' => $batal ? 0.0 : $pph,
                'perkiraan' => $menunggu,
                'bisa_dibalik' => $penyetuju && $item->status === NotaDiskonPembelian::DISETUJUI,
                'alasan_batal' => $pembalikan->get($item->id)?->reason,
                'dibalik_pada' => $pembalikan->get($item->id)?->posted_at,
            ];
        });
    }

    private function pastikanTanpaReturBerPpn(FakturPembelian $faktur): void
    {
        if (ReturPembelian::where('invoice_id', $faktur->id)->where('status', ReturPembelian::POSTED)
            ->where('ppn', '>', 0)->lockForUpdate()->exists()) {
            throw new AturanBisnis('Faktur ini sudah punya retur ber-PPN, jadi Faktur Pajak pengganti belum bisa dicatat di sistem. Koreksi SPT masa retur dikerjakan manual oleh Accounting.');
        }
    }

    private function kunciNota(NotaDiskonPembelian $nota): NotaDiskonPembelian
    {
        $nota = NotaDiskonPembelian::lockForUpdate()->findOrFail($nota->id);

        if ($nota->status !== NotaDiskonPembelian::MENUNGGU) {
            throw new AturanBisnis('Nota diskon ini sudah disetujui atau dibatalkan.');
        }

        return $nota;
    }

    private function kunciFaktur(int $id): FakturPembelian
    {
        $faktur = FakturPembelian::lockForUpdate()->findOrFail($id);

        if (in_array($faktur->status, [FakturPembelian::VOID, FakturPembelian::PENDING_APPROVAL], true)) {
            throw new AturanBisnis('Diskon susulan hanya untuk faktur yang sudah disetujui dan tidak dibatalkan.');
        }

        return $faktur;
    }

    private function pastikanMuat(FakturPembelian $faktur, float $nilai, ?int $kecuali = null): void
    {
        $terpakai = (float) NotaDiskonPembelian::where('faktur_pembelian_id', $faktur->id)
            ->where('status', '!=', NotaDiskonPembelian::BATAL)
            ->when($kecuali, fn ($query) => $query->whereKeyNot($kecuali))
            ->lockForUpdate()
            ->sum('nilai');
        $diretur = (float) ReturPembelian::where('invoice_id', $faktur->id)
            ->where('status', ReturPembelian::POSTED)
            ->lockForUpdate()
            ->sum('nilai_bersih');
        $tersedia = round((float) $faktur->sub_total - (float) $faktur->diskon - $diretur - $terpakai, 2);

        if ($nilai > $tersedia + 0.005) {
            throw new AturanBisnis('Diskon susulan melebihi nilai faktur yang tersisa (Rp ' . \App\Support\Rupiah::angka(max(0, $tersedia)) . ').');
        }
    }
}
