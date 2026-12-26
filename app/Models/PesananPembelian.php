<?php

namespace App\Models;

use App\Models\Concerns\HasLampiran;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PesananPembelian extends Model
{
    use HasFactory, HasLampiran;

    public const OPEN = 'OPEN';
    public const CLOSED = 'CLOSED';

    public const STATUS_PO = [
        'TERBUKA' => 'Terbuka',
        'SEBAGIAN' => 'Diterima Sebagian',
        'DITERIMA' => 'Diterima Penuh',
        'SELESAI' => 'Selesai',
        'DITUTUP' => 'Ditutup',
    ];

    public const STATUS_PO_TERBUKA = 'TERBUKA_SEMUA';

    public const STATUS_PO_BELUM_SELESAI = 'BELUM_SELESAI';

    protected $table = 'wms_pesanan_pembelian';
    protected $guarded = ['id'];
    protected $casts = ['tanggal' => 'date:Y-m-d', 'kunci' => 'boolean'];

    protected $appends = [
        'id_suplier',
        'untukperhatian',
        'totalexclude',
        'totalppn',
        'totalinclude',
        'GrandTotalPesananPembelian',
        'inputlabel'
    ];

    public static function sqlMenungguTagihan(): string
    {
        return "(wms_pesanan_pembelian.status <> 'CLOSED' AND EXISTS (SELECT 1 FROM wms_penerimaan_barang l"
            . " WHERE l.no_po = wms_pesanan_pembelian.no_po AND l.status <> 'REVERSED'"
            . " AND NOT EXISTS (SELECT 1 FROM wms_faktur_pembelian_penerimaan fp JOIN wms_faktur_pembelian f ON f.id = fp.invoice_lpb_id"
            . " WHERE fp.lpb_id = l.id AND f.status NOT IN ('VOID', 'PENDING_APPROVAL'))))";
    }

    public static function sqlStatusPo(): string
    {
        $adaDatang = "EXISTS (SELECT 1 FROM wms_pesanan_pembelian_detail d WHERE d.no_po = wms_pesanan_pembelian.no_po AND d.diterima > 0)"
            . " OR EXISTS (SELECT 1 FROM wms_pesanan_jasa_detail s JOIN wms_penerimaan_jasa_detail r ON r.service_po_detail_id = s.id"
            . " JOIN wms_penerimaan_barang l ON l.id = r.lpb_id WHERE s.pembelian_id = wms_pesanan_pembelian.id AND l.status <> 'REVERSED')";
        $kurang = "EXISTS (SELECT 1 FROM wms_pesanan_pembelian_detail d WHERE d.no_po = wms_pesanan_pembelian.no_po AND d.diterima + 0.000001 < d.jumlah)"
            . " OR EXISTS (SELECT 1 FROM wms_pesanan_jasa_detail s WHERE s.pembelian_id = wms_pesanan_pembelian.id AND (SELECT COALESCE(SUM(r.progress_percent), 0)"
            . " FROM wms_penerimaan_jasa_detail r JOIN wms_penerimaan_barang l ON l.id = r.lpb_id WHERE r.service_po_detail_id = s.id AND l.status <> 'REVERSED') + 0.0001 < 100)";

        return "(CASE WHEN wms_pesanan_pembelian.status = 'CLOSED' THEN 'DITUTUP'"
            . " WHEN NOT ({$adaDatang}) THEN 'TERBUKA'"
            . " WHEN ({$kurang}) THEN 'SEBAGIAN'"
            . " WHEN " . self::sqlMenungguTagihan() . " THEN 'DITERIMA'"
            . " ELSE 'SELESAI' END)";
    }

    public function scopeDenganStatusPo(Builder $query): Builder
    {
        if ($query->getQuery()->columns === null) {
            $query->select('wms_pesanan_pembelian.*');
        }

        return $query->selectRaw(self::sqlStatusPo() . ' AS status_po')->selectRaw(self::sqlMenungguTagihan() . ' AS menunggu_tagihan');
    }

    public function scopeBerstatusPo(Builder $query, ?string $status): Builder
    {
        $daftar = match (true) {
            $status === self::STATUS_PO_TERBUKA => ['TERBUKA', 'SEBAGIAN'],
            $status === self::STATUS_PO_BELUM_SELESAI => ['TERBUKA', 'SEBAGIAN', 'DITERIMA'],
            isset(self::STATUS_PO[$status]) => [$status],
            default => [],
        };

        return $daftar === [] ? $query : $query->whereRaw(self::sqlStatusPo() . ' IN (' . implode(',', array_fill(0, count($daftar), '?')) . ')', $daftar);
    }

    public function scopeMenungguTagihan(Builder $query): Builder
    {
        return $query->whereRaw(self::sqlMenungguTagihan());
    }

    public function getStatusPoLabelAttribute(): ?string
    {
        return self::STATUS_PO[$this->attributes['status_po'] ?? ''] ?? null;
    }

    public function getIdSuplierAttribute()
    {
        return $this->attributes['supplier_id'] ?? null;
    }

    public function getUntukperhatianAttribute()
    {
        return $this->attributes['untuk_perhatian'] ?? '-';
    }

    public function getTotalexcludeAttribute()
    {
        return $this->attributes['total_exclude'] ?? 0;
    }

    public function getTotalppnAttribute()
    {
        return $this->attributes['total_ppn'] ?? 0;
    }

    public function getTotalincludeAttribute()
    {
        return $this->attributes['total_include'] ?? 0;
    }

    public function getGrandTotalPesananPembelianAttribute()
    {
        return $this->attributes['grand_total'] ?? 0;
    }

    public function getInputlabelAttribute()
    {
        return $this->attributes['input_label'] ?? 'Freight Handling';
    }

    public function details(): HasMany
    {
        return $this->hasMany(PesananPembelianDetail::class, 'no_po', 'no_po');
    }

    public function lpbs(): HasMany
    {
        return $this->hasMany(PenerimaanBarang::class, 'no_po', 'no_po');
    }

    public function serviceDetails(): HasMany
    {
        return $this->hasMany(PesananJasaDetail::class, 'pembelian_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function gudang(): BelongsTo
    {
        return $this->belongsTo(Gudang::class);
    }

    public function penerimaanBarangs()
    {
        return $this->hasMany(PenerimaanBarang::class, 'no_po', 'no_po');
    }

    public function sudahAdaBarangDatang(): bool
    {
        return $this->details->sum('diterima') > 0
            || ($this->getAttribute('memiliki_lpb') ?? $this->penerimaanBarangs()->exists());
    }

    public function bisaDiubah(): bool
    {
        return $this->status !== self::CLOSED;
    }

    public function bisaDihapus(): bool
    {
        return $this->bisaDiubah() && !$this->sudahAdaBarangDatang();
    }
}
