<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotaDiskonPembelian extends Model
{
    use Auditable;

    public const TANPA_FP = 'TANPA_FP';
    public const FP_PENGGANTI = 'FP_PENGGANTI';
    public const POTONG_PPH = 'POTONG_PPH';

    public const MENUNGGU = 'MENUNGGU_PERSETUJUAN';
    public const DISETUJUI = 'DISETUJUI';
    public const BATAL = 'BATAL';

    protected $table = 'wms_nota_diskon_pembelian';

    protected $fillable = [
        'nomor', 'tanggal', 'faktur_pembelian_id', 'jenis', 'nilai', 'ppn', 'pph',
        'no_faktur_pajak_pengganti', 'tanggal_faktur_pajak_pengganti', 'nomor_bukti_potong', 'alasan', 'status',
        'porsi_hutang', 'porsi_uang_muka', 'payment_id', 'journal_id', 'perlu_koreksi_pph',
        'dibuat_oleh', 'disetujui_oleh', 'disetujui_pada',
    ];

    protected $casts = [
        'tanggal' => 'date:Y-m-d',
        'tanggal_faktur_pajak_pengganti' => 'date:Y-m-d',
        'nilai' => 'decimal:2',
        'ppn' => 'decimal:2',
        'pph' => 'decimal:2',
        'porsi_hutang' => 'decimal:2',
        'porsi_uang_muka' => 'decimal:2',
        'perlu_koreksi_pph' => 'boolean',
        'disetujui_pada' => 'datetime',
    ];

    public function faktur(): BelongsTo
    {
        return $this->belongsTo(FakturPembelian::class, 'faktur_pembelian_id');
    }
}
