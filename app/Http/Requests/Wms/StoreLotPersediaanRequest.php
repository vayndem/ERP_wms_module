<?php

namespace App\Http\Requests\Wms;

class StoreLotPersediaanRequest extends WarehouseOperationRequest
{
    public function rules(): array
    {
        return [
            'bahan_id' => ['required', 'integer', 'exists:bahans,id'],
            'lot_number' => ['required', 'string', 'max:100'],
            'manufactured_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'expires_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'after_or_equal:manufactured_at'],
        ];
    }
}
