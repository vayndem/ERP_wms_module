<?php

namespace App\Http\Requests;

use App\Models\FakturPembelian;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IsiNomorPajakPembelianRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('isiNomorPajak', $this->faktur()) ?? false;
    }

    public function faktur(): FakturPembelian
    {
        return FakturPembelian::findOrFail($this->route('id'));
    }

    public function rules(): array
    {
        return [
            'no_faktur_pajak' => [
                'required', 'string', 'regex:/^\d{17}$/',
                Rule::unique('wms_faktur_pembelian', 'no_faktur_pajak')
                    ->where('kode_supplier', $this->faktur()->kode_supplier)
                    ->whereNot('status', FakturPembelian::VOID)
                    ->ignore($this->route('id')),
            ],
            'tanggal_faktur_pajak' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
        ];
    }

    public function messages(): array
    {
        return [
            'no_faktur_pajak.regex' => 'Nomor faktur pajak harus 17 digit angka.',
            'no_faktur_pajak.unique' => 'Nomor faktur pajak ini sudah dipakai faktur lain dari supplier yang sama.',
        ];
    }
}
