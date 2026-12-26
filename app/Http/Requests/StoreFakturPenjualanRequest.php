<?php

namespace App\Http\Requests;

use App\Rules\NsfpValid;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFakturPenjualanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('faktur', $this->route('suratJalan')) ?? false;
    }

    public function rules(): array
    {
        return [
            'tanggal' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'jatuh_tempo' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'after_or_equal:tanggal'],
            'no_faktur_pajak' => [
                'nullable', 'string', 'max:30', new NsfpValid(),
                Rule::unique('wms_faktur_penjualan', 'no_faktur_pajak'),
            ],
            'tanggal_faktur_pajak' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'ppnbm' => ['nullable', 'numeric', 'max:0', 'min:0'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return ['ppnbm.max' => 'PPnBM tidak dicatat di sistem ini. Kosongkan isian PPnBM.'];
    }
}
