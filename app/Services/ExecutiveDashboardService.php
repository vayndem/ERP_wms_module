<?php

namespace App\Services;

use App\Models\AccountingSetting;
use App\Models\FakturPembelian;
use App\Models\Jurnal;
use App\Models\JurnalDetail;
use App\Models\KategoriBahan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ExecutiveDashboardService
{
    public function inventoryValueTrend(int $months = 6): array
    {
        $persediaanAccountIds = DB::table('kategori_bahans as k')
            ->join('bahans as b', 'b.tipe_barang', '=', 'k.id')
            ->join('wms_bagan_akun as akun', 'akun.id', '=', 'k.coa_persediaan_id')
            ->where('akun.kategori_akun', 'ASET')
            ->distinct()
            ->pluck('akun.id')
            ->merge(AccountingSetting::where('key', AccountingSetting::PERSEDIAAN_DALAM_PERJALANAN)->pluck('coa_id'))
            ->filter()
            ->unique();
        $monthEnds = collect(range($months - 1, 0))->map(fn ($i) => now()->subMonths($i)->endOfMonth());
        $firstMonth = $monthEnds->first()->format('Y-m');
        $movements = JurnalDetail::query()
            ->join('wms_jurnal', 'wms_jurnal.id', '=', 'wms_jurnal_detail.jurnal_id')
            ->whereIn('wms_jurnal_detail.coa_id', $persediaanAccountIds)
            ->whereIn('wms_jurnal.status', Jurnal::STATUS_BERLAKU)
            ->whereDate('wms_jurnal.tanggal', '<=', $monthEnds->last())
            ->selectRaw("DATE_FORMAT(wms_jurnal.tanggal, '%Y-%m') as bulan, SUM(wms_jurnal_detail.debit - wms_jurnal_detail.kredit) as mutasi")
            ->groupByRaw("DATE_FORMAT(wms_jurnal.tanggal, '%Y-%m')")
            ->pluck('mutasi', 'bulan');
        $balance = $movements->filter(fn ($nilai, $bulan) => $bulan < $firstMonth)->sum();
        $labels = [];
        $data = [];
        $selisih_transfer = [];
        $kurang = $this->transferShortages();
        $dibebankan = DB::table('wms_jurnal_detail')
            ->join('wms_jurnal', 'wms_jurnal.id', '=', 'wms_jurnal_detail.jurnal_id')
            ->whereIn('wms_jurnal.status', Jurnal::STATUS_BERLAKU)
            ->where('wms_jurnal.sumber_transaksi', 'TRANSFER_SELISIH')
            ->get(['wms_jurnal.tanggal', 'wms_jurnal_detail.kredit']);

        foreach ($monthEnds as $monthEnd) {
            $balance += (float) ($movements->get($monthEnd->format('Y-m')) ?? 0);
            $batas = $monthEnd->toDateString();
            $belumSelesai = round(
                (float) $kurang->filter(fn ($baris) => substr((string) $baris->diterima_pada, 0, 10) <= $batas)->sum('nilai')
                - (float) $dibebankan->filter(fn ($baris) => substr((string) $baris->tanggal, 0, 10) <= $batas)->sum('kredit'),
                2
            );
            $labels[] = $monthEnd->translatedFormat('M Y');
            $data[] = round((float) $balance - $belumSelesai, 2);
            $selisih_transfer[] = $belumSelesai;
        }

        return compact('labels', 'data', 'selisih_transfer');
    }

    private function transferShortages(): Collection
    {
        return DB::table('detail_transfer_gudangs as d')
            ->join('transfer_gudangs as t', 't.id', '=', 'd.transfer_gudang_id')
            ->joinSub(
                DB::table('alokasi_transfer_gudangs')->select('detail_transfer_gudang_id')
                    ->selectRaw('SUM(total_nilai) nilai_kirim')
                    ->groupBy('detail_transfer_gudang_id'),
                'a',
                'a.detail_transfer_gudang_id',
                '=',
                'd.id'
            )
            ->where('d.jumlah_selisih', '>', 0)
            ->where('d.jumlah_dikirim', '>', 0)
            ->selectRaw('t.diterima_pada, a.nilai_kirim / d.jumlah_dikirim * d.jumlah_selisih as nilai')
            ->get();
    }

    public function apAgingBuckets(): array
    {
        $buckets = [
            'Belum Jatuh Tempo' => 0.0,
            '1-30 Hari' => 0.0,
            '31-60 Hari' => 0.0,
            '61-90 Hari' => 0.0,
            '> 90 Hari' => 0.0,
        ];

        $today = now()->startOfDay();
        FakturPembelian::whereNotIn('status', [FakturPembelian::VOID, FakturPembelian::PENDING_APPROVAL])
            ->where('sisa_tagihan', '>', 0)
            ->get(['sisa_tagihan', 'tgl_deadline_pembayaran'])
            ->each(function ($invoice) use (&$buckets, $today) {
                $dueDate = $invoice->tgl_deadline_pembayaran ? Carbon::parse($invoice->tgl_deadline_pembayaran)->startOfDay() : null;
                if (!$dueDate || $dueDate->greaterThanOrEqualTo($today)) {
                    $buckets['Belum Jatuh Tempo'] += (float) $invoice->sisa_tagihan;
                    return;
                }
                $daysOverdue = $dueDate->diffInDays($today);
                $bucket = match (true) {
                    $daysOverdue <= 30 => '1-30 Hari',
                    $daysOverdue <= 60 => '31-60 Hari',
                    $daysOverdue <= 90 => '61-90 Hari',
                    default => '> 90 Hari',
                };
                $buckets[$bucket] += (float) $invoice->sisa_tagihan;
            });

        return [
            'labels' => array_keys($buckets),
            'data' => array_map(fn($amount) => round($amount, 2), array_values($buckets)),
        ];
    }

    public function topSuppliers(int $limit = 5): array
    {
        $faktur = FakturPembelian::whereNotIn('status', [FakturPembelian::VOID, FakturPembelian::PENDING_APPROVAL])
            ->with('supplier')
            ->get(['id', 'kode_supplier', 'sub_total', 'diskon', 'ppn', 'ppn_impor', 'ongkir', 'grand_total', 'total_pembayaran', 'sisa_tagihan']);
        $rincian = app(RincianFakturPembelian::class)->untuk($faktur);

        $rows = $faktur->groupBy('kode_supplier')->map(function ($kelompok) use ($rincian) {
            $jumlah = fn (string $kunci) => round((float) $kelompok->sum(fn (FakturPembelian $item) => $rincian[$item->id][$kunci]), 2);
            $total = $jumlah('total_faktur');
            $diskon = $jumlah('diskon_susulan_penuh');
            $retur = $jumlah('retur_penuh');

            return [
                'supplier' => $kelompok->first()->supplier->nama ?? '-',
                'jumlah_faktur' => $kelompok->count(),
                'total_faktur' => $total,
                'diskon_susulan' => $diskon,
                'retur' => $retur,
                'bersih' => round($total - $diskon - $retur, 2),
            ];
        })->sortByDesc('bersih')->take($limit)->values();

        return [
            'labels' => $rows->pluck('supplier')->all(),
            'data' => $rows->pluck('bersih')->all(),
            'rincian' => $rows->all(),
        ];
    }

    public function costByCategoryThisYear(): array
    {
        $categories = KategoriBahan::whereNotNull('coa_beban_id')->get(['id', 'katnama', 'coa_beban_id']);
        $bebanSums = JurnalDetail::query()
            ->whereIn('coa_id', $categories->pluck('coa_beban_id')->unique())
            ->whereHas('jurnal', fn($query) => $query->berlaku()->whereYear('tanggal', now()->year))
            ->selectRaw('coa_id, SUM(debit) as total')
            ->groupBy('coa_id')
            ->get()
            ->keyBy('coa_id');

        $rows = $categories->groupBy('coa_beban_id')->map(function ($group) use ($bebanSums) {
            $coaId = $group->first()->coa_beban_id;
            return [
                'label' => $group->pluck('katnama')->implode(' / '),
                'amount' => round((float) ($bebanSums->get($coaId)?->total ?? 0), 2),
            ];
        })->filter(fn($row) => $row['amount'] > 0)->sortByDesc('amount')->values();

        return [
            'labels' => $rows->pluck('label')->all(),
            'data' => $rows->pluck('amount')->all(),
        ];
    }
}
