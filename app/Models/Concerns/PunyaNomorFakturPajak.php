<?php

namespace App\Models\Concerns;

use Illuminate\Support\Carbon;

trait PunyaNomorFakturPajak
{
    abstract public function butuhNomorPajak(): bool;

    abstract public function bisaIsiNomorPajak(): bool;

    public function batasNomorPajak(): ?Carbon
    {
        return $this->tanggal ? Carbon::parse($this->tanggal)->startOfMonth()->addMonthNoOverflow()->day(20) : null;
    }

    public function getStatusNomorPajakAttribute(): string
    {
        if (!$this->butuhNomorPajak()) {
            return 'TIDAK_PERLU';
        }

        if (filled($this->no_faktur_pajak)) {
            return 'LENGKAP';
        }

        return $this->batasNomorPajak()?->lt(today()) ? 'TERLAMBAT' : 'MENUNGGU_NOMOR';
    }
}
