<?php

namespace App\Models\Concerns;

trait PunyaNotaRetur
{
    public const NOTA_TIDAK_PERLU = 'TIDAK_PERLU';
    public const NOTA_MENUNGGU = 'MENUNGGU';
    public const NOTA_DISETUJUI = 'DISETUJUI';
    public const NOTA_DITOLAK = 'DITOLAK';

    public function bisaIsiNotaRetur(): bool
    {
        return $this->status === self::POSTED
            && in_array($this->status_nota, [self::NOTA_MENUNGGU, self::NOTA_DITOLAK], true);
    }
}
