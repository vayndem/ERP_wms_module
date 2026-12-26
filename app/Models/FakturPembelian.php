<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasLampiran;
use App\Models\Concerns\PunyaNomorFakturPajak;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FakturPembelian extends Model
{
    use HasFactory, Auditable, HasLampiran, PunyaNomorFakturPajak;

    public const PENDING_APPROVAL = 'PENDING_APPROVAL';
    public const UNPAID = 'UNPAID';
    public const PARTIALLY_PAID = 'PARTIALLY_PAID';
    public const PAID = 'PAID';
    public const VOID = 'VOID';

    protected $table = 'wms_faktur_pembelian';

    protected $fillable = [
        'no_invoice',
        'kode_supplier',
        'tanggal',
        'tgl_deadline_pembayaran',
        'sub_total',
        'jenis_pajak',
        'dpp_ppn',
        'tarif_ppn',
        'ppn',
        'no_faktur_pajak',
        'tanggal_faktur_pajak',
        'ppnbm',
        'jenis_pph',
        'kode_objek_pajak',
        'dasar_pph',
        'tarif_pph',
        'diskon',
        'diskon_di_faktur_pajak',
        'ppn_faktur_pajak',
        'ongkir',
        'ppn_impor',
        'pph',
        'grand_total',
        'total_pembayaran',
        'sisa_tagihan',
        'note',
        'mata_uang_asing',
        'kurs',
        'nilai_asing',
        'status',
        'match_status',
        'match_summary',
        'matched_by',
        'matched_at',
        'voided_by',
        'voided_at',
        'void_reason',
        'approved_by',
        'approved_at',
    ];

    protected $appends = ['status_pembayaran'];

    public static function paymentStatus(float $grandTotal, float $totalPaid): string
    {
        if ($totalPaid >= $grandTotal - 0.01) {
            return self::PAID;
        }

        return $totalPaid > 0 ? self::PARTIALLY_PAID : self::UNPAID;
    }

    public static function statusDariLabel(string $cari): array
    {
        return collect([self::PENDING_APPROVAL, self::UNPAID, self::PARTIALLY_PAID, self::PAID, self::VOID])
            ->filter(fn (string $status) => str_contains(mb_strtolower((new self(['status' => $status]))->status_pembayaran . ' ' . $status), mb_strtolower($cari)))
            ->values()
            ->all();
    }

    public static function angkaDariCari(string $cari): ?string
    {
        $angka = str_replace(['Rp', ' ', '.'], '', $cari);
        $angka = str_replace(',', '.', $angka);

        return is_numeric($angka) ? $angka : null;
    }

    public function getStatusPembayaranAttribute(): string
    {
        return match ($this->status) {
            self::PENDING_APPROVAL => 'Menunggu Persetujuan',
            self::PAID => 'Lunas',
            self::PARTIALLY_PAID => 'Dibayar Sebagian',
            self::VOID => 'Dibatalkan',
            default => 'Belum Dibayar',
        };
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class, 'kode_supplier');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function payments()
    {
        return $this->hasMany(PembayaranFaktur::class, 'invoice_lpb_id')
            ->where('status', PembayaranFaktur::POSTED);
    }

    public function jurnalFaktur()
    {
        return $this->hasMany(Jurnal::class, 'reff_id')
            ->where('sumber_transaksi', 'INVOICE_SUPPLIER');
    }

    public function receipts()
    {
        return $this->hasMany(FakturPembelianPenerimaan::class, 'invoice_lpb_id');
    }

    public function lpbs()
    {
        return $this->belongsToMany(PenerimaanBarang::class, 'wms_faktur_pembelian_penerimaan', 'invoice_lpb_id', 'lpb_id')
            ->withPivot('amount')->withTimestamps();
    }

    protected $casts = [
        'tanggal' => 'date:Y-m-d',
        'tanggal_faktur_pajak' => 'date:Y-m-d',
        'ppnbm' => 'decimal:2',
        'tgl_deadline_pembayaran' => 'date:Y-m-d',
        'sub_total' => 'decimal:2',
        'ppn' => 'decimal:2',
        'dpp_ppn' => 'decimal:2',
        'diskon_di_faktur_pajak' => 'boolean',
        'ppn_faktur_pajak' => 'decimal:2',
        'tarif_ppn' => 'decimal:4',
        'dasar_pph' => 'decimal:2',
        'tarif_pph' => 'decimal:4',
        'grand_total' => 'decimal:2',
        'voided_at' => 'datetime',
        'match_summary' => 'array',
        'matched_at' => 'datetime',
    ];

    public function bisaDisetujui(): bool
    {
        return $this->status === self::PENDING_APPROVAL;
    }

    public function bisaDibayar(): bool
    {
        return !in_array($this->status, [self::VOID, self::PENDING_APPROVAL], true) && (float) $this->sisa_tagihan > 0;
    }

    public function butuhNomorPajak(): bool
    {
        return $this->jenis_pajak === 'PPN' && $this->status !== self::VOID;
    }

    public function bisaIsiNomorPajak(): bool
    {
        return $this->butuhNomorPajak() && $this->status !== self::PENDING_APPROVAL;
    }

    public function bisaDiubah(): bool
    {
        $adaPembayaran = $this->getAttribute('memiliki_pembayaran') ?? $this->payments()->exists();
        $adaJurnal = $this->getAttribute('memiliki_jurnal_faktur')
            ?? Jurnal::where('sumber_transaksi', 'INVOICE_SUPPLIER')->where('reff_id', $this->id)->exists();

        return $this->status === self::PENDING_APPROVAL && !$adaPembayaran && !$adaJurnal;
    }

    public function bisaDibatalkan(): bool
    {
        return $this->status !== self::VOID && !($this->getAttribute('memiliki_pembayaran') ?? $this->payments()->exists());
    }

    public function nomorFakturPajakAcuan(): ?string
    {
        return NotaDiskonPembelian::where('faktur_pembelian_id', $this->id)
            ->where('status', NotaDiskonPembelian::DISETUJUI)
            ->where('jenis', NotaDiskonPembelian::FP_PENGGANTI)
            ->latest('id')
            ->value('no_faktur_pajak_pengganti') ?? $this->no_faktur_pajak;
    }

    public function dasarPphBerlaku(): float
    {
        $dasar = (float) $this->dasar_pph;
        $bersih = (float) $this->sub_total - (float) $this->diskon;

        if (!in_array($this->jenis_pph, ['PPH22', 'PPH23'], true) || $bersih <= 0) {
            return $dasar;
        }

        $diskonSusulan = (float) NotaDiskonPembelian::where('faktur_pembelian_id', $this->id)
            ->where('status', NotaDiskonPembelian::DISETUJUI)
            ->lockForUpdate()
            ->sum('nilai');

        return round($dasar * max(0, $bersih - $diskonSusulan) / $bersih, 2);
    }

    public function getPeringatanPpnAttribute(): ?array
    {
        if ($this->ppn_faktur_pajak === null || abs((float) $this->ppn - (float) $this->ppn_faktur_pajak) < 0.005) {
            return null;
        }

        return [
            'ppn_sistem' => (float) $this->ppn,
            'ppn_faktur_pajak' => (float) $this->ppn_faktur_pajak,
            'selisih' => round((float) $this->ppn_faktur_pajak - (float) $this->ppn, 2),
        ];
    }

    public function kalimatPeringatanPpn(): ?string
    {
        $beda = $this->peringatan_ppn;

        return $beda === null ? null : sprintf(
            'PPN menurut sistem Rp %s, sedangkan di Faktur Pajak Rp %s. Periksa sebelum disetujui.',
            \App\Support\Rupiah::angka($beda['ppn_sistem']),
            \App\Support\Rupiah::angka($beda['ppn_faktur_pajak']),
        );
    }
}
