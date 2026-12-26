<?php

namespace App\Services;

use App\Exceptions\AturanBisnis;
use Illuminate\Support\Facades\DB;

class DocumentOperationGuard
{
    public function claim(string $documentType, int $documentId, string $operation): void
    {
        $key = strtoupper("{$documentType}:{$documentId}:{$operation}");
        $inserted = DB::table('wms_kunci_operasi_dokumen')->insertOrIgnore([
            'operation_key' => $key,
            'document_type' => strtoupper($documentType),
            'document_id' => $documentId,
            'operation' => strtoupper($operation),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        if ($inserted !== 1) throw new AturanBisnis('Operasi dokumen sudah pernah diproses; permintaan duplikat ditolak.');
    }
}
