<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PenerimaanBarangDetail extends Model
{
    use HasFactory;

    protected $table = 'wms_penerimaan_barang_detail';

    protected $fillable = [
        'id_lpb',
        'id_bahan',
        'id_kategori',
        'jumlah_barang_diterima',
        'lot_number',
        'harga',
        'nilai_awal',
        'jumlah_dipakai',
        'jumlah_tersisa',
        'jumlah_retur',
        'flag_dipakai',
    ];

    protected $casts = [
        'jumlah_barang_diterima' => 'decimal:6',
        'jumlah_dipakai' => 'decimal:6',
        'jumlah_tersisa' => 'decimal:6',
        'jumlah_retur' => 'decimal:6',
        'harga' => 'decimal:4',
        'nilai_awal' => 'decimal:2',
    ];

    public function bahan(): BelongsTo
    {
        return $this->belongsTo(Bahan::class, 'id_bahan', 'id');
    }

    public function kategori(): BelongsTo
    {
        return $this->belongsTo(KategoriBahan::class, 'id_kategori', 'id');
    }

    public function lpb(): BelongsTo
    {
        return $this->belongsTo(PenerimaanBarang::class, 'id_lpb', 'id_lpb');
    }

    public function jumlahDitagih(): float
    {
        return max(0.0, round((float) $this->jumlah_barang_diterima - (float) $this->jumlah_retur, 6));
    }
}
