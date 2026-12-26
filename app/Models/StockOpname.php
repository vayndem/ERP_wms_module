<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StockOpname extends Model
{
    use HasFactory;

    protected $table = 'wms_stock_opname';

    public const DRAFT = 'DRAFT';
    public const SUBMITTED = 'SUBMITTED';
    public const APPROVED = 'APPROVED';
    public const POSTED = 'POSTED';

    public const PENUH = 'PENUH';
    public const SIKLUS = 'SIKLUS';
    public const REJECTED = 'REJECTED';
    public const CANCELLED = 'CANCELLED';

    protected $fillable = [
        'number',
        'warehouse_id',
        'jenis',
        'kelas_abc',
        'zona',
        'cutoff_at',
        'status',
        'notes',
        'created_by',
        'submitted_by',
        'submitted_at',
        'approved_by',
        'approved_at',
        'approval_note',
        'posted_by',
        'posted_at',
    ];

    protected $casts = [
        'cutoff_at' => 'datetime',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'posted_at' => 'datetime',
    ];

    public function details()
    {
        return $this->hasMany(StockOpnameDetail::class, 'stock_opname_id');
    }

    public function warehouse()
    {
        return $this->belongsTo(Gudang::class, 'warehouse_id');
    }

    public function bisaDiajukan(): bool
    {
        return in_array($this->status, [self::DRAFT, self::REJECTED], true);
    }

    public function bisaDiubah(): bool
    {
        return $this->bisaDiajukan();
    }

    public function bisaDihapus(): bool
    {
        return $this->status === self::DRAFT;
    }

    public function bisaDiputuskan(): bool
    {
        return $this->status === self::SUBMITTED;
    }

    public function bisaDiposting(): bool
    {
        return $this->status === self::APPROVED;
    }

    public function bisaDihitungUlang(): bool
    {
        return $this->status === self::APPROVED;
    }

    public function bisaDibatalkan(): bool
    {
        return $this->status === self::APPROVED;
    }
}
