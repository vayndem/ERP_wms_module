<?php

namespace App\Http\Requests;

use App\Models\ReturPembelian;
use Illuminate\Foundation\Http\FormRequest;

class PratinjauReturPembelianRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ReturPembelian::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'lpb_id' => ['required', 'integer', 'exists:wms_penerimaan_barang,id'],
            'details' => ['required', 'array', 'min:1'],
            'details.*.lpb_detail_id' => ['required', 'integer'],
            'details.*.layer_id' => ['nullable', 'integer'],
            'details.*.jumlah_retur' => ['required', 'numeric', 'min:0.000001', 'max:999999999999'],
        ];
    }
}
