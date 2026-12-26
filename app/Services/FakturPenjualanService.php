<?php

namespace App\Services;

use App\Exceptions\AturanBisnis;
use App\Models\FakturPenjualan;
use App\Models\PenerimaanPembayaran;
use App\Models\ReturPenjualan;
use App\Models\UangMukaPelanggan;
use App\Models\SuratJalan;
use App\Models\SuratJalanDetail;
use App\Models\User;
use App\Models\TaxRate;
use Illuminate\Support\Facades\DB;

class FakturPenjualanService
{
    public function __construct(
        private WmsAccountingService $akuntansi,
        private DocumentNumberService $numbers,
    ) {}

    public function buatDariSuratJalan(SuratJalan $suratJalan, array $data, User $user): FakturPenjualan
    {
        return DB::transaction(function () use ($suratJalan, $data, $user) {
            $suratJalan = SuratJalan::with('pesanan', 'pelanggan')
                ->lockForUpdate()
                ->findOrFail($suratJalan->id);
            $suratJalan->load(SuratJalan::relasiTagihanTerkunci());

            if (!$suratJalan->isPosted()) {
                throw new AturanBisnis('Hanya surat jalan yang sudah diposting yang dapat difakturkan.');
            }

            $pesanan = $suratJalan->pesanan;
            $terminHari = (int) ($suratJalan->pelanggan?->termin_hari ?? 30);
            $tanggal = $data['tanggal'];

            $faktur = FakturPenjualan::create([
                'nomor' => $this->numbers->external('FJL'),
                'tanggal' => $tanggal,
                'jatuh_tempo' => $data['jatuh_tempo'] ?? now()->parse($tanggal)->addDays($terminHari)->toDateString(),
                'pelanggan_id' => $suratJalan->pelanggan_id,
                'sales_user_id' => $pesanan?->sales_user_id,
                'no_faktur_pajak' => $data['no_faktur_pajak'] ?? null,
                'tanggal_faktur_pajak' => $data['tanggal_faktur_pajak'] ?? null,
                'ppnbm' => $data['ppnbm'] ?? 0,
                'is_ppn' => (bool) ($pesanan?->is_ppn ?? true),
                'tarif_ppn' => $pesanan?->tarif_ppn ?? 11,
                'status' => FakturPenjualan::DRAFT,
                'keterangan' => $data['keterangan'] ?? null,
                'dibuat_oleh' => $user->id,
            ]);

            $adaBaris = false;

            foreach ($suratJalan->details as $detail) {
                $sisa = $detail->sisaFaktur();

                if ($sisa <= 0.000001) {
                    continue;
                }

                $harga = (float) $detail->harga_satuan;

                $faktur->details()->create([
                    'surat_jalan_detail_id' => $detail->id,
                    'bahan_id' => $detail->bahan_id,
                    'jumlah' => $sisa,
                    'harga_satuan' => $harga,
                    'total_harga' => round($sisa * $harga, 2),
                ]);

                $adaBaris = true;
            }

            if (!$adaBaris) {
                throw new AturanBisnis('Seluruh baris surat jalan ini sudah difakturkan.');
            }

            return $this->hitungTotal($faktur);
        });
    }

    public function hitungTotal(FakturPenjualan $faktur): FakturPenjualan
    {
        $faktur->loadMissing('details');

        $dpp = round((float) $faktur->details->sum('total_harga'), 2);
        $ppn = $faktur->is_ppn ? TaxRate::ppnRupiah($dpp, (float) $faktur->tarif_ppn) : 0.0;
        $total = round($dpp + $ppn, 2);

        $faktur->update([
            'total_dpp' => $dpp,
            'total_ppn' => $ppn,
            'grand_total' => $total,
            'sisa_tagihan' => $faktur->isDraft() ? $total : $faktur->sisa_tagihan,
        ]);

        return $faktur->fresh('details');
    }

    public function posting(FakturPenjualan $faktur, User $user): FakturPenjualan
    {
        return DB::transaction(function () use ($faktur, $user) {
            $faktur = FakturPenjualan::with('details', 'pelanggan')->lockForUpdate()->findOrFail($faktur->id);

            if (!$faktur->isDraft()) {
                throw new AturanBisnis('Hanya faktur penjualan draft yang dapat diposting.');
            }

            $jurnal = $this->akuntansi->postFakturPenjualan($faktur);
            $pelanggan = $faktur->pelanggan;

            foreach ($faktur->details as $baris) {
                SuratJalanDetail::whereKey($baris->surat_jalan_detail_id)
                    ->update(['jumlah_terfaktur' => DB::raw('jumlah_terfaktur + ' . (float) $baris->jumlah)]);
            }

            $faktur->update([
                'status' => FakturPenjualan::POSTED,
                'sisa_tagihan' => $faktur->grand_total,
                'journal_id' => $jurnal->id,
                'diposting_oleh' => $user->id,
                'diposting_pada' => now(),
                'pembeli_nama' => $pelanggan?->nama,
                'pembeli_npwp' => $pelanggan?->npwp,
                'pembeli_nik' => $pelanggan?->nik,
                'pembeli_nitku' => $pelanggan?->nitku,
                'pembeli_alamat' => $pelanggan?->alamat,
            ]);

            return $faktur->fresh('details');
        });
    }

    public function terimaPembayaran(FakturPenjualan $faktur, array $data, User $user): PenerimaanPembayaran
    {
        return DB::transaction(function () use ($faktur, $data, $user) {
            $faktur = FakturPenjualan::lockForUpdate()->findOrFail($faktur->id);

            if (!$faktur->isTertagih()) {
                throw new AturanBisnis('Faktur ini tidak dalam status yang dapat menerima pembayaran.');
            }

            $jumlah = round((float) $data['jumlah'], 2);

            if ($jumlah <= 0) {
                throw new AturanBisnis('Nilai pembayaran harus lebih besar dari nol.');
            }

            $terpakai = round(min($jumlah, (float) $faktur->sisa_tagihan), 2);
            $kelebihan = round($jumlah - $terpakai, 2);

            $pembayaran = PenerimaanPembayaran::create([
                'nomor' => $this->numbers->external('RCP'),
                'tanggal' => $data['tanggal'],
                'faktur_penjualan_id' => $faktur->id,
                'pelanggan_id' => $faktur->pelanggan_id,
                'coa_kas_bank_id' => $data['coa_kas_bank_id'],
                'jumlah' => $terpakai,
                'jumlah_uang_muka' => $kelebihan,
                'referensi' => $data['referensi'] ?? null,
                'status' => PenerimaanPembayaran::POSTED,
                'dibuat_oleh' => $user->id,
            ]);

            $jurnal = $this->akuntansi->postPenerimaanPembayaran($pembayaran);
            $pembayaran->update(['journal_id' => $jurnal->id]);

            if ($kelebihan > 0) {
                UangMukaPelanggan::create([
                    'nomor' => $this->numbers->external('UMP'),
                    'tanggal' => $data['tanggal'],
                    'pelanggan_id' => $faktur->pelanggan_id,
                    'penerimaan_pembayaran_id' => $pembayaran->id,
                    'jumlah' => $kelebihan,
                    'sisa' => $kelebihan,
                    'status' => UangMukaPelanggan::AKTIF,
                    'keterangan' => "Kelebihan bayar faktur {$faktur->nomor}",
                    'dibuat_oleh' => $user->id,
                ]);
            }

            $this->sinkronSisaTagihan($faktur);

            return $pembayaran->fresh();
        });
    }

    public function gunakanUangMuka(FakturPenjualan $faktur, UangMukaPelanggan $uangMuka, float $jumlah, $tanggal, User $user): PenerimaanPembayaran
    {
        return DB::transaction(function () use ($faktur, $uangMuka, $jumlah, $tanggal, $user) {
            $faktur = FakturPenjualan::lockForUpdate()->findOrFail($faktur->id);
            $uangMuka = UangMukaPelanggan::lockForUpdate()->findOrFail($uangMuka->id);

            if (!$faktur->isTertagih()) {
                throw new AturanBisnis('Faktur ini tidak dalam status yang dapat menerima pembayaran.');
            }

            if ((int) $uangMuka->pelanggan_id !== (int) $faktur->pelanggan_id) {
                throw new AturanBisnis('Uang muka ini milik pelanggan lain.');
            }

            if (!$uangMuka->isAktif()) {
                throw new AturanBisnis('Uang muka ini sudah habis terpakai.');
            }

            $jumlah = round($jumlah, 2);

            if ($jumlah <= 0) {
                throw new AturanBisnis('Nilai pemakaian uang muka harus lebih besar dari nol.');
            }

            if ($jumlah > (float) $uangMuka->sisa + 0.005) {
                throw new AturanBisnis('Nilai pemakaian melebihi sisa uang muka.');
            }

            if ($jumlah > (float) $faktur->sisa_tagihan + 0.005) {
                throw new AturanBisnis('Nilai pemakaian melebihi sisa tagihan faktur.');
            }

            $pembayaran = PenerimaanPembayaran::create([
                'nomor' => $this->numbers->external('RCP'),
                'tanggal' => $tanggal,
                'faktur_penjualan_id' => $faktur->id,
                'pelanggan_id' => $faktur->pelanggan_id,
                'coa_kas_bank_id' => null,
                'uang_muka_id' => $uangMuka->id,
                'jumlah' => $jumlah,
                'jumlah_uang_muka' => 0,
                'referensi' => "Uang muka {$uangMuka->nomor}",
                'status' => PenerimaanPembayaran::POSTED,
                'dibuat_oleh' => $user->id,
            ]);

            $jurnal = $this->akuntansi->postPenerimaanPembayaran($pembayaran);
            $pembayaran->update(['journal_id' => $jurnal->id]);

            $sisa = round((float) $uangMuka->sisa - $jumlah, 2);
            $uangMuka->update([
                'sisa' => $sisa,
                'status' => $sisa > 0.005 ? UangMukaPelanggan::AKTIF : UangMukaPelanggan::TERPAKAI,
            ]);

            $this->sinkronSisaTagihan($faktur);

            return $pembayaran->fresh();
        });
    }

    public function terapkanRetur(FakturPenjualan $faktur, ReturPenjualan $retur, float $porsiPiutang, float $porsiSaldo, $tanggal, User $user): void
    {
        if ($porsiPiutang > 0) {
            $faktur->update(['grand_total' => max(0, round((float) $faktur->grand_total - $porsiPiutang, 2))]);
            $this->sinkronSisaTagihan($faktur);
        }

        if ($porsiSaldo <= 0) {
            return;
        }

        $saldo = UangMukaPelanggan::where('retur_penjualan_id', $retur->id)->lockForUpdate()->first();

        if ($saldo) {
            $saldo->update([
                'jumlah' => round((float) $saldo->jumlah + $porsiSaldo, 2),
                'sisa' => round((float) $saldo->sisa + $porsiSaldo, 2),
                'status' => UangMukaPelanggan::AKTIF,
            ]);

            return;
        }

        UangMukaPelanggan::create([
            'nomor' => $this->numbers->external('UMP'),
            'tanggal' => $tanggal,
            'pelanggan_id' => $faktur->pelanggan_id,
            'asal' => UangMukaPelanggan::ASAL_RETUR,
            'retur_penjualan_id' => $retur->id,
            'jumlah' => $porsiSaldo,
            'sisa' => $porsiSaldo,
            'status' => UangMukaPelanggan::AKTIF,
            'keterangan' => "Retur {$retur->nomor} atas faktur {$faktur->nomor}",
            'dibuat_oleh' => $user->id,
        ]);
    }

    public function sinkronSisaTagihan(FakturPenjualan $faktur): FakturPenjualan
    {
        $dibayar = round((float) $faktur->pembayaran()
            ->where('status', PenerimaanPembayaran::POSTED)
            ->lockForUpdate()
            ->sum('jumlah'), 2);

        $total = round((float) $faktur->grand_total, 2);

        $faktur->update([
            'sisa_tagihan' => max(0, round($total - $dibayar, 2)),
            'status' => FakturPenjualan::statusPembayaran($total, $dibayar),
        ]);

        return $faktur->fresh();
    }

    public function sisaBelumTerfaktur(SuratJalan $suratJalan)
    {
        return $suratJalan->loadMissing('details.fakturDetails.faktur', 'details.returDetails.retur.faktur')
            ->details
            ->filter(fn (SuratJalanDetail $detail) => $detail->sisaFaktur() > 0.000001);
    }
}
