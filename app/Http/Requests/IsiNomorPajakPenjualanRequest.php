<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IsiNomorPajakPenjualanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('isiNomorPajak', $this->route('faktur')) ?? false;
    }

    public function rules(): array
    {
        return [
            'no_faktur_pajak' => [
                'required', 'string', 'regex:/^\d{17}$/',
                Rule::unique('wms_faktur_penjualan', 'no_faktur_pajak')->ignore($this->route('faktur')),
            ],
            'tanggal_faktur_pajak' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
        ];
    }

    public function messages(): array
    {
        return [
            'no_faktur_pajak.regex' => 'Nomor faktur pajak harus 17 digit angka.',
            'no_faktur_pajak.unique' => 'Nomor faktur pajak ini sudah dipakai faktur lain.',
        ];
    }
}
