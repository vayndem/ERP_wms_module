<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\PunyaNotaRetur;
use App\Models\Concerns\HasLampiran;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ReturPembelian extends Model
{
    use Auditable, HasFactory, HasLampiran, PunyaNotaRetur;

    public const POSTED = 'POSTED';
    public const REVERSED = 'REVERSED';

    protected $table = 'wms_retur_pembelian';

    protected $fillable = [
        'no_retur',
        'lpb_id',
        'invoice_id',
        'tanggal',
        'alasan',
        'status',
        'total_nilai',
        'hutang_reduction',
        'advance_payment_id',
        'dpp',
        'nilai_bersih',
        'ppn',
        'status_nota',
        'nomor_nota_retur',
        'tanggal_nota_retur',
        'alasan_tolak_nota',
        'ppn_journal_id',
        'ppn_advance_payment_id',
        'created_by',
        'posted_at',
    ];

    protected $casts = [
        'tanggal' => 'date:Y-m-d',
        'total_nilai' => 'decimal:2',
        'hutang_reduction' => 'decimal:2',
        'dpp' => 'decimal:2',
        'nilai_bersih' => 'decimal:2',
        'ppn' => 'decimal:2',
        'tanggal_nota_retur' => 'date:Y-m-d',
        'posted_at' => 'datetime',
    ];

    public function rincianNilai(float $pemasok): array
    {
        $bersih = $this->invoice_id ? (float) $this->nilai_bersih : $pemasok;
        $ppnDibukukan = $this->ppn_journal_id ? (float) $this->ppn : 0.0;

        return [
            'total_pemasok' => round($pemasok, 2),
            'selisih_persediaan' => round((float) $this->total_nilai - $pemasok, 2),
            'porsi_diskon' => round($pemasok - $bersih, 2),
            'nilai_bersih' => round($bersih, 2),
            'ppn_dibukukan' => round($ppnDibukukan, 2),
            'total_pengurang' => round($bersih + $ppnDibukukan, 2),
        ];
    }

    public function lpb()
    {
        return $this->belongsTo(PenerimaanBarang::class, 'lpb_id');
    }

    public function invoice()
    {
        return $this->belongsTo(FakturPembelian::class, 'invoice_id');
    }

    public function advancePayment()
    {
        return $this->belongsTo(PembayaranFaktur::class, 'advance_payment_id');
    }

    public function details()
    {
        return $this->hasMany(ReturPembelianDetail::class, 'retur_pembelian_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
