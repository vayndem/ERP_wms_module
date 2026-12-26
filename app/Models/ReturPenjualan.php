<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\PunyaNotaRetur;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReturPenjualan extends Model
{
    use Auditable, PunyaNotaRetur;

    public const POSTED = 'POSTED';
    public const REVERSED = 'REVERSED';

    protected $table = 'wms_retur_penjualan';

    protected $fillable = [
        'nomor', 'tanggal', 'surat_jalan_id', 'pelanggan_id', 'faktur_penjualan_id',
        'total_dpp', 'total_ppn', 'total_hpp', 'status', 'alasan', 'journal_id', 'dibuat_oleh',
        'status_nota', 'nomor_nota_retur', 'tanggal_nota_retur', 'alasan_tolak_nota', 'ppn_journal_id',
        'porsi_piutang', 'porsi_saldo', 'ppn_porsi_piutang', 'ppn_porsi_saldo',
    ];

    protected $casts = [
        'tanggal' => 'date:Y-m-d',
        'total_dpp' => 'decimal:2',
        'total_ppn' => 'decimal:2',
        'total_hpp' => 'decimal:2',
        'tanggal_nota_retur' => 'date:Y-m-d',
        'porsi_piutang' => 'decimal:2',
        'porsi_saldo' => 'decimal:2',
        'ppn_porsi_piutang' => 'decimal:2',
        'ppn_porsi_saldo' => 'decimal:2',
    ];

    public function getTotalReturAttribute(): float
    {
        return round((float) $this->total_dpp + (float) $this->total_ppn, 2);
    }

    public function getPotongPiutangAttribute(): float
    {
        return round((float) $this->porsi_piutang + (float) $this->ppn_porsi_piutang, 2);
    }

    public function getJadiSaldoAttribute(): float
    {
        return round((float) $this->porsi_saldo + (float) $this->ppn_porsi_saldo, 2);
    }

    public function getBelumDibukukanAttribute(): float
    {
        return round($this->total_retur - $this->potong_piutang - $this->jadi_saldo, 2);
    }

    public function suratJalan(): BelongsTo
    {
        return $this->belongsTo(SuratJalan::class, 'surat_jalan_id');
    }

    public function pelanggan(): BelongsTo
    {
        return $this->belongsTo(Pelanggan::class, 'pelanggan_id');
    }

    public function faktur(): BelongsTo
    {
        return $this->belongsTo(FakturPenjualan::class, 'faktur_penjualan_id');
    }

    public function details(): HasMany
    {
        return $this->hasMany(ReturPenjualanDetail::class, 'retur_penjualan_id');
    }
}
