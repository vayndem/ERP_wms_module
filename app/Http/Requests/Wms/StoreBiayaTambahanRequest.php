<?php

namespace App\Http\Requests\Wms;

class StoreBiayaTambahanRequest extends InventoryFinancialControlRequest
{
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:today'],
            'description' => ['required', 'string', 'max:255'],
            'allocation_basis' => ['required', 'in:VALUE,QUANTITY'],
            'total_amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0'],
            'credit_coa_id' => ['required', 'integer', 'exists:wms_bagan_akun,id'],
            'layer_ids' => ['required', 'array', 'min:1'],
            'layer_ids.*' => ['integer', 'distinct', 'exists:wms_layer_persediaan,id'],
        ];
    }

    public function messages(): array
    {
        return ['date.before_or_equal' => 'Tanggal biaya tambahan tidak boleh di masa depan. Isi hari ini atau tanggal sebelumnya.'];
    }
}
