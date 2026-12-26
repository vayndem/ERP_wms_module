<?php

namespace App\Http\Requests\Wms;

use App\Models\ReturPembelian;
use Illuminate\Validation\Rule;

class ReverseReturPembelianRequest extends ReverseInventoryDocumentRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'konfirmasi_nota_dibatalkan' => [Rule::when(
                $this->route('returPembelian')?->status_nota === ReturPembelian::NOTA_DISETUJUI,
                ['accepted'],
                ['nullable']
            )],
        ];
    }

    public function messages(): array
    {
        return ['konfirmasi_nota_dibatalkan.accepted' => 'Nota retur ini sudah disetujui. Batalkan dulu di Coretax, lalu centang konfirmasinya.'];
    }
}
