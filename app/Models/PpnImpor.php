<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PpnImpor extends Model
{
    use Auditable;

    public const POSTED = 'POSTED';

    public const BATAL = 'BATAL';

    protected $table = 'wms_ppn_impor';

    protected $fillable = [
        'faktur_pembelian_id', 'tanggal', 'nomor_pib', 'jumlah', 'coa_kas_bank_id', 'status',
        'dicatat_oleh', 'dibatalkan_oleh', 'dibatalkan_pada', 'alasan_batal',
    ];

    protected $casts = [
        'tanggal' => 'date:Y-m-d',
        'jumlah' => 'decimal:2',
        'dibatalkan_pada' => 'datetime',
    ];

    public function faktur(): BelongsTo
    {
        return $this->belongsTo(FakturPembelian::class, 'faktur_pembelian_id');
    }

    public function kasBank(): BelongsTo
    {
        return $this->belongsTo(BaganAkun::class, 'coa_kas_bank_id');
    }
}
