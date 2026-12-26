<?php

namespace App\Services;

use App\Exceptions\AturanBisnis;
use App\Models\FakturPenjualan;
use App\Models\Pelanggan;
use App\Models\PesananPenjualan;
use App\Models\TaxRate;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class PlafonKreditService
{
    public function eksposur(Pelanggan $pelanggan, ?int $kecualiPesananId = null): array
    {
        return $this->eksposurBanyak([$pelanggan], $kecualiPesananId)[$pelanggan->id];
    }

    public function eksposurBanyak(iterable $pelanggan, ?int $kecualiPesananId = null): array
    {
        $pelanggan = collect($pelanggan);
        $ids = $pelanggan->pluck('id');

        if ($ids->isEmpty()) {
            return [];
        }

        $piutang = FakturPenjualan::whereIn('pelanggan_id', $ids)
            ->whereNotIn('status', [FakturPenjualan::DRAFT, FakturPenjualan::VOID])
            ->groupBy('pelanggan_id')
            ->selectRaw('pelanggan_id, SUM(sisa_tagihan) as nilai')
            ->pluck('nilai', 'pelanggan_id');

        $terkirimBelumFaktur = $this->denganPpn(DB::table('wms_surat_jalan_detail as d')
            ->join('wms_surat_jalan as sj', 'sj.id', '=', 'd.surat_jalan_id')
            ->join('wms_pesanan_penjualan as p', 'p.id', '=', 'sj.pesanan_penjualan_id')
            ->whereIn('p.pelanggan_id', $ids)
            ->where('sj.status', 'POSTED')
            ->when($kecualiPesananId, fn ($q) => $q->where('p.id', '!=', $kecualiPesananId))
            ->groupBy('sj.id', 'p.pelanggan_id', 'p.is_ppn', 'p.tarif_ppn')
            ->selectRaw('p.pelanggan_id, p.is_ppn, p.tarif_ppn, SUM(GREATEST(d.jumlah - d.jumlah_terfaktur, 0) * d.harga_satuan) as dpp'));

        $dipesanBelumKirim = $this->denganPpn(DB::table('wms_pesanan_penjualan_detail as d')
            ->join('wms_pesanan_penjualan as p', 'p.id', '=', 'd.pesanan_penjualan_id')
            ->whereIn('p.pelanggan_id', $ids)
            ->where('p.status', PesananPenjualan::OPEN)
            ->when($kecualiPesananId, fn ($q) => $q->where('p.id', '!=', $kecualiPesananId))
            ->groupBy('p.id', 'p.pelanggan_id', 'p.is_ppn', 'p.tarif_ppn')
            ->selectRaw('p.pelanggan_id, p.is_ppn, p.tarif_ppn, SUM(GREATEST(d.jumlah - d.jumlah_terkirim, 0) * d.harga_satuan) as dpp'));

        return $pelanggan->mapWithKeys(function (Pelanggan $baris) use ($piutang, $terkirimBelumFaktur, $dipesanBelumKirim) {
            $a = round((float) ($piutang[$baris->id] ?? 0), 2);
            $b = round((float) ($terkirimBelumFaktur[$baris->id] ?? 0), 2);
            $c = round((float) ($dipesanBelumKirim[$baris->id] ?? 0), 2);
            $total = round($a + $b + $c, 2);
            $plafon = round((float) $baris->plafon_kredit, 2);

            return [$baris->id => [
                'pelanggan' => $baris,
                'plafon' => $plafon,
                'tanpa_batas' => $plafon <= 0,
                'piutang' => $a,
                'terkirim_belum_faktur' => $b,
                'dipesan_belum_kirim' => $c,
                'total' => $total,
                'sisa_plafon' => $plafon <= 0 ? null : round($plafon - $total, 2),
            ]];
        })->all();
    }

    private function denganPpn(Builder $dokumen): Collection
    {
        return $dokumen->get()->groupBy('pelanggan_id')->map(fn (Collection $baris) => $baris->sum(function ($item) {
            $dpp = round((float) $item->dpp, 2);

            return $dpp + ($item->is_ppn ? TaxRate::ppnRupiah($dpp, (float) $item->tarif_ppn) : 0.0);
        }));
    }

    public function periksa(Pelanggan $pelanggan, float $nilaiPesananBaru, User $user, ?string $alasan = null): array
    {
        $eksposur = $this->eksposur($pelanggan);

        if ($eksposur['tanpa_batas']) {
            return $eksposur + ['dilampaui' => false];
        }

        $setelah = round($eksposur['total'] + $nilaiPesananBaru, 2);

        if ($setelah <= $eksposur['plafon'] + 0.005) {
            return $eksposur + ['dilampaui' => false];
        }

        $pesan = sprintf(
            'Pesanan ini membuat eksposur %s menjadi Rp %s, melewati plafon kredit Rp %s.',
            $pelanggan->nama,
            number_format($setelah, 2, ',', '.'),
            number_format($eksposur['plafon'], 2, ',', '.')
        );

        if (Gate::forUser($user)->denies('tembusPlafonKredit')) {
            throw new AturanBisnis($pesan . ' Hanya Super Admin yang dapat menembus plafon, dengan alasan tertulis.');
        }

        if (trim((string) $alasan) === '') {
            throw new AturanBisnis($pesan . ' Isi alasan penembusan plafon untuk melanjutkan.');
        }

        return $eksposur + ['dilampaui' => true, 'eksposur_setelah' => $setelah];
    }
}
