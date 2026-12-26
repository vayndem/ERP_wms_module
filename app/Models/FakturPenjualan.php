<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasLampiran;
use App\Models\Concerns\PunyaNomorFakturPajak;
use Illuminate\Support\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FakturPenjualan extends Model
{
    use Auditable, HasLampiran, PunyaNomorFakturPajak;

    public const DRAFT = 'DRAFT';
    public const POSTED = 'POSTED';
    public const PARTIALLY_PAID = 'PARTIALLY_PAID';
    public const PAID = 'PAID';
    public const VOID = 'VOID';

    protected $table = 'wms_faktur_penjualan';

    protected $fillable = [
        'nomor', 'tanggal', 'jatuh_tempo', 'pelanggan_id', 'sales_user_id', 'no_faktur_pajak',
        'tanggal_faktur_pajak', 'ppnbm',
        'pembeli_nama', 'pembeli_npwp', 'pembeli_nik', 'pembeli_nitku', 'pembeli_alamat',
        'is_ppn', 'tarif_ppn', 'total_dpp', 'total_ppn', 'grand_total', 'sisa_tagihan',
        'status', 'keterangan', 'journal_id', 'dibuat_oleh', 'diposting_oleh', 'diposting_pada',
    ];

    protected $casts = [
        'tanggal' => 'date:Y-m-d',
        'jatuh_tempo' => 'date:Y-m-d',
        'is_ppn' => 'boolean',
        'tarif_ppn' => 'decimal:4',
        'total_dpp' => 'decimal:2',
        'total_ppn' => 'decimal:2',
        'ppnbm' => 'decimal:2',
        'tanggal_faktur_pajak' => 'date:Y-m-d',
        'grand_total' => 'decimal:2',
        'sisa_tagihan' => 'decimal:2',
        'diposting_pada' => 'datetime',
    ];

    public function butuhNomorPajak(): bool
    {
        return (bool) $this->is_ppn && $this->status !== self::VOID;
    }

    public function bisaIsiNomorPajak(): bool
    {
        return $this->butuhNomorPajak() && $this->status !== self::DRAFT;
    }

    public function pelanggan(): BelongsTo
    {
        return $this->belongsTo(Pelanggan::class, 'pelanggan_id');
    }

    public function sales(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_user_id');
    }

    public function details(): HasMany
    {
        return $this->hasMany(FakturPenjualanDetail::class, 'faktur_penjualan_id');
    }

    public function pembayaran(): HasMany
    {
        return $this->hasMany(PenerimaanPembayaran::class, 'faktur_penjualan_id');
    }

    public function rincianTotal(Collection $retur): array
    {
        $angka = fn ($nilai) => round((float) $nilai, 2);
        $dibayar = $angka($this->pembayaran->where('status', PenerimaanPembayaran::POSTED)->sum('jumlah'));

        return [
            'dpp' => $angka($this->total_dpp),
            'ppn' => $angka($this->total_ppn),
            'total_faktur' => $angka((float) $this->total_dpp + (float) $this->total_ppn),
            'retur' => $angka($retur->sum('potong_piutang')),
            'total_setelah_pengurang' => $angka($this->grand_total),
            'pembayaran' => $dibayar,
            'sisa' => $this->isDraft() ? $angka($this->grand_total) : $angka($this->sisa_tagihan),
            'saldo_dari_retur' => $angka($retur->sum('jadi_saldo')),
            'ppnbm_tercatat' => $angka($this->ppnbm),
            'daftar_retur' => $retur->sortBy('tanggal')->values()->map(fn (ReturPenjualan $item) => [
                'nomor' => $item->nomor,
                'tanggal' => $item->tanggal?->toDateString(),
                'dpp' => $angka($item->total_dpp),
                'ppn' => $angka($item->total_ppn),
                'total' => $angka($item->total_retur),
                'pengurang_piutang' => $angka($item->potong_piutang),
                'jadi_saldo' => $angka($item->jadi_saldo),
                'status_nota' => $item->status_nota,
            ])->all(),
        ];
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    public function isTertagih(): bool
    {
        return in_array($this->status, [self::POSTED, self::PARTIALLY_PAID], true);
    }

    public static function statusPembayaran(float $grandTotal, float $dibayar): string
    {
        if ($dibayar + 0.005 >= $grandTotal) {
            return self::PAID;
        }

        return $dibayar > 0.005 ? self::PARTIALLY_PAID : self::POSTED;
    }
}
