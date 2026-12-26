<?php

namespace App\Services;

use App\Exceptions\DokumenTerkunci;
use Closure;
use Illuminate\Database\Eloquent\Model;

class PenjagaDokumen
{
    public static function kunci(Model $dokumen, Closure $boleh, string $pesan): Model
    {
        $terbaru = $dokumen->newQueryWithoutScopes()->lockForUpdate()->findOrFail($dokumen->getKey());

        DokumenTerkunci::jika(!$boleh($terbaru), $pesan);

        return $terbaru;
    }
}
