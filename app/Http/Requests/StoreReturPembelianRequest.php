<?php

namespace App\Http\Requests;

use App\Models\ReturPembelian;
use Illuminate\Foundation\Http\FormRequest;

class StoreReturPembelianRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ReturPembelian::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'lpb_id'                       => ['required', 'integer', 'exists:wms_penerimaan_barang,id'],
            'tanggal'                      => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'alasan'                       => ['required', 'string', 'max:1000'],
            'details'                      => ['required', 'array', 'min:1'],
            'details.*.lpb_detail_id'      => ['required', 'integer', 'exists:wms_penerimaan_barang_detail,id'],
            'details.*.layer_id'           => ['nullable', 'integer'],
            'details.*.jumlah_retur'       => ['required', 'numeric', 'min:0.000001'],
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            $baris = collect($this->input('details', []))->map(fn ($item) => ($item['lpb_detail_id'] ?? '') . ':' . ($item['layer_id'] ?? ''));

            if ($baris->duplicates()->isNotEmpty()) {
                $validator->errors()->add('details', 'Baris LPB yang sama dipilih lebih dari sekali.');
            }
        }];
    }
}
