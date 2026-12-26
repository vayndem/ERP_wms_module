<?php

namespace App\Services;

use App\Models\FakturPembelian;
use App\Models\FakturPenjualan;
use Illuminate\Support\Facades\DB;

class NomorFakturPajakService
{
    public function isi(FakturPenjualan|FakturPembelian $faktur, string $nomor, string $tanggal): void
    {
        DB::transaction(function () use ($faktur, $nomor, $tanggal) {
            PenjagaDokumen::kunci(
                $faktur,
                fn ($dokumen) => $dokumen->bisaIsiNomorPajak(),
                'Nomor faktur pajak hanya bisa diisi pada faktur ber-PPN yang sudah diposting dan tidak batal.'
            )->update(['no_faktur_pajak' => $nomor, 'tanggal_faktur_pajak' => $tanggal]);
        });
    }
}
