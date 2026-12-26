<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ReturPembelianDetail extends Model
{
    use HasFactory;

    protected $table = 'wms_retur_pembelian_detail';

    protected $fillable = [
        'retur_pembelian_id',
        'total_pemasok',
        'lpb_detail_id', 'inventory_layer_id',
        'jumlah_retur',
        'harga',
        'total_harga',
    ];

    protected $casts = [
        'jumlah_retur' => 'decimal:6',
        'harga' => 'decimal:2',
        'total_harga' => 'decimal:2',
    ];

    public function returPembelian()
    {
        return $this->belongsTo(ReturPembelian::class);
    }

    public function lpbDetail()
    {
        return $this->belongsTo(PenerimaanBarangDetail::class, 'lpb_detail_id');
    }
}
