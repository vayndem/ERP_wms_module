<?php

namespace App\Services;

use App\Exceptions\AturanBisnis;
use App\Models\FakturPenjualan;
use App\Models\FakturPenjualanDetail;
use App\Models\LayerPersediaan;
use App\Models\ReturPenjualan;
use App\Models\SuratJalan;
use App\Models\SuratJalanAlokasi;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReturPenjualanService
{
    public function __construct(
        private StokGudangService $stok,
        private WmsAccountingService $akuntansi,
        private DocumentNumberService $numbers,
        private FakturPenjualanService $faktur,
    ) {}

    public function buat(SuratJalan $suratJalan, array $data, User $user): ReturPenjualan
    {
        return DB::transaction(function () use ($suratJalan, $data, $user) {
            $suratJalan = SuratJalan::with('details.alokasi', 'pesanan')
                ->lockForUpdate()
                ->findOrFail($suratJalan->id);

            if (!$suratJalan->isPosted()) {
                throw new AturanBisnis('Hanya surat jalan yang sudah diposting yang dapat diretur.');
            }

            [$faktur, $potonganDraf] = $this->pilahTagihan($suratJalan, $data['details']);

            $retur = ReturPenjualan::create([
                'nomor' => $this->numbers->external('RJL'),
                'tanggal' => $data['tanggal'],
                'surat_jalan_id' => $suratJalan->id,
                'pelanggan_id' => $suratJalan->pelanggan_id,
                'faktur_penjualan_id' => $faktur?->id,
                'status' => ReturPenjualan::POSTED,
                'alasan' => $data['alasan'],
                'dibuat_oleh' => $user->id,
            ]);

            $totalDpp = 0.0;
            $totalHpp = 0.0;

            foreach ($data['details'] as $baris) {
                $jumlah = round((float) ($baris['jumlah'] ?? 0), 6);

                if ($jumlah <= 0) {
                    continue;
                }

                $detail = $suratJalan->details->firstWhere('id', (int) $baris['surat_jalan_detail_id']);

                if (!$detail) {
                    throw new AturanBisnis('Baris surat jalan tidak ditemukan.');
                }

                $sudahDiretur = (float) $retur->details()
                    ->where('surat_jalan_detail_id', $detail->id)
                    ->lockForUpdate()->sum('jumlah');

                $diretur = (float) DB::table('wms_retur_penjualan_detail')
                    ->where('surat_jalan_detail_id', $detail->id)
                    ->lockForUpdate()->sum('jumlah');

                if ($diretur + $sudahDiretur + $jumlah > (float) $detail->jumlah + 0.000001) {
                    throw new AturanBisnis("Jumlah retur {$detail->bahan?->nama} melebihi jumlah yang dikirim.");
                }

                $harga = (float) $detail->harga_satuan;
                $hppSatuan = (float) $detail->jumlah > 0 ? (float) $detail->hpp / (float) $detail->jumlah : 0.0;
                $hpp = round($jumlah * $hppSatuan, 2);

                $barisRetur = $retur->details()->create([
                    'surat_jalan_detail_id' => $detail->id,
                    'bahan_id' => $detail->bahan_id,
                    'jumlah' => $jumlah,
                    'harga_satuan' => $harga,
                    'total_harga' => round($jumlah * $harga, 2),
                    'hpp' => $hpp,
                ]);

                $this->kembalikanStok($suratJalan, $detail, $jumlah, $hppSatuan, $retur, $barisRetur->id);

                $totalDpp += round($jumlah * $harga, 2);
                $totalHpp += $hpp;
            }

            if ($totalDpp <= 0) {
                throw new AturanBisnis('Retur penjualan harus memiliki minimal satu baris dengan jumlah lebih dari nol.');
            }

            $totalDpp = round($totalDpp, 2);
            $ppn = $faktur ? $this->porsiPpn($faktur, $retur, $totalDpp) : 0.0;

            $retur->update([
                'total_dpp' => $totalDpp,
                'total_ppn' => $ppn,
                'total_hpp' => round($totalHpp, 2),
                'status_nota' => $ppn > 0 ? ReturPenjualan::NOTA_MENUNGGU : ReturPenjualan::NOTA_TIDAK_PERLU,
            ]);

            if ($faktur) {
                $porsiPiutang = round(min($totalDpp, max(0, (float) $faktur->sisa_tagihan)), 2);
                $retur->update(['porsi_piutang' => $porsiPiutang, 'porsi_saldo' => round($totalDpp - $porsiPiutang, 2)]);
            }

            $jurnal = $this->akuntansi->postReturPenjualan($retur->fresh('details.bahan.tipeBarang', 'suratJalan'));
            $retur->update(['journal_id' => $jurnal->id]);

            if ($faktur) {
                $this->faktur->terapkanRetur($faktur, $retur, (float) $retur->porsi_piutang, (float) $retur->porsi_saldo, $retur->tanggal, $user);
            }

            $this->sesuaikanDraf($potonganDraf);

            return $retur->fresh('details');
        });
    }

    private function porsiPpn(FakturPenjualan $faktur, ReturPenjualan $retur, float $dpp): float
    {
        $dppFaktur = (float) $faktur->total_dpp;
        if (!$faktur->is_ppn || $dppFaktur <= 0) {
            return 0.0;
        }

        $sebelum = ReturPenjualan::where('faktur_penjualan_id', $faktur->id)
            ->where('status', ReturPenjualan::POSTED)
            ->whereKeyNot($retur->id)
            ->lockForUpdate()->selectRaw('COALESCE(SUM(total_dpp), 0) dpp, COALESCE(SUM(total_ppn), 0) ppn')
            ->first();

        $kumulatif = round((float) $faktur->total_ppn * min($dppFaktur, (float) $sebelum->dpp + $dpp) / $dppFaktur);

        return max(0.0, round($kumulatif - (float) $sebelum->ppn, 2));
    }

    private function pilahTagihan(SuratJalan $suratJalan, array $baris): array
    {
        $diminta = collect($baris)
            ->groupBy(fn ($item) => (int) ($item['surat_jalan_detail_id'] ?? 0))
            ->map(fn ($kelompok) => round((float) $kelompok->sum(fn ($item) => (float) ($item['jumlah'] ?? 0)), 6))
            ->filter(fn ($jumlah) => $jumlah > 0);

        $suratJalan->load(SuratJalan::relasiTagihanTerkunci() + ['details.alokasi', 'details.bahan']);
        foreach ($diminta as $detailId => $jumlah) {
            $detail = $suratJalan->details->firstWhere('id', $detailId);
            if ($detail && (float) $detail->returDetails->sum('jumlah') + $jumlah > (float) $detail->jumlah + 0.000001) {
                throw new AturanBisnis("Jumlah retur {$detail->bahan?->nama} melebihi jumlah yang dikirim.");
            }
        }

        $tagihan = FakturPenjualanDetail::whereIn('surat_jalan_detail_id', $diminta->keys())->lockForUpdate()->get();
        $faktur = FakturPenjualan::whereIn('id', $tagihan->pluck('faktur_penjualan_id')->unique())
            ->where('status', '!=', FakturPenjualan::VOID)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $belumAtauDraf = false;
        $perluTagihan = [];
        $potonganDraf = [];

        foreach ($diminta as $detailId => $jumlah) {
            $detail = $suratJalan->details->firstWhere('id', $detailId);
            if (!$detail) {
                continue;
            }

            $dariSisa = min($jumlah, $detail->sisaFaktur());
            $sisa = round($jumlah - $dariSisa, 6);
            $belumAtauDraf = $belumAtauDraf || $dariSisa > 0.000001;

            foreach ($tagihan->where('surat_jalan_detail_id', $detailId)->sortByDesc('id') as $barisFaktur) {
                if ($sisa <= 0.000001 || !$faktur->get($barisFaktur->faktur_penjualan_id)?->isDraft()) {
                    continue;
                }
                $potong = min($sisa, (float) $barisFaktur->jumlah);
                $potonganDraf[] = [$barisFaktur, $potong];
                $sisa = round($sisa - $potong, 6);
                $belumAtauDraf = true;
            }

            if ($sisa > 0.000001) {
                $perluTagihan[$detailId] = $sisa;
            }
        }

        if ($perluTagihan === []) {
            return [null, $potonganDraf];
        }

        $tertagih = $belumAtauDraf ? null : $faktur
            ->reject(fn (FakturPenjualan $item) => $item->isDraft())
            ->first(fn (FakturPenjualan $item) => collect($perluTagihan)->every(function ($jumlah, $detailId) use ($item, $tagihan, $suratJalan) {
                $ditagih = (float) $tagihan->where('faktur_penjualan_id', $item->id)->where('surat_jalan_detail_id', $detailId)->sum('jumlah');
                $sudahDiretur = (float) $suratJalan->details->firstWhere('id', $detailId)->returDetails
                    ->filter(fn ($retur) => (int) $retur->retur?->faktur_penjualan_id === $item->id)
                    ->sum('jumlah');

                return $ditagih - $sudahDiretur + 0.000001 >= $jumlah;
            }));

        if (!$tertagih) {
            throw new AturanBisnis('Jumlah retur mencakup barang dari tagihan yang berbeda. Buat retur terpisah untuk tiap faktur dan untuk barang yang belum ditagih.');
        }

        return [$tertagih, $potonganDraf];
    }

    private function sesuaikanDraf(array $potongan): void
    {
        $fakturIds = [];

        foreach ($potongan as [$baris, $jumlah]) {
            $fakturIds[] = $baris->faktur_penjualan_id;
            $sisa = round((float) $baris->jumlah - $jumlah, 6);

            if ($sisa <= 0.000001) {
                $baris->delete();
                continue;
            }

            $baris->update(['jumlah' => $sisa, 'total_harga' => round($sisa * (float) $baris->harga_satuan, 2)]);
        }

        foreach (FakturPenjualan::whereIn('id', array_unique($fakturIds))->get() as $draf) {
            if ($draf->details()->doesntExist()) {
                $draf->delete();
                continue;
            }

            $this->faktur->hitungTotal($draf->load('details'));
        }
    }

    private function kembalikanStok(SuratJalan $suratJalan, $detail, float $jumlah, float $hppSatuan, ReturPenjualan $retur, int $barisReturId): void
    {
        LayerPersediaan::create([
            'bahan_id' => $detail->bahan_id,
            'gudang_id' => $suratJalan->gudang_id,
            'stock_status' => 'AVAILABLE',
            'source_type' => 'RETUR_PENJUALAN_DETAIL',
            'source_id' => $barisReturId,
            'transaction_date' => $retur->tanggal,
            'initial_quantity' => $jumlah,
            'remaining_quantity' => $jumlah,
            'unit_cost' => $hppSatuan,
        ]);

        $this->stok->masuk(
            (int) $suratJalan->gudang_id,
            (int) $detail->bahan_id,
            $jumlah,
            $hppSatuan,
            'RETUR_PENJUALAN_MASUK',
            'RETUR_PENJUALAN',
            $retur->id,
            $retur->nomor
        );
    }
}
