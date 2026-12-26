<?php

namespace App\Http\Requests;

use App\Models\FakturPenjualan;
use Illuminate\Foundation\Http\FormRequest;

class PakaiUangMukaPelangganRequest extends FormRequest
{
    public function authorize(): bool
    {
        $faktur = $this->route('faktur');

        return $faktur instanceof FakturPenjualan && ($this->user()?->can('terimaPembayaran', $faktur) ?? false);
    }

    public function rules(): array
    {
        return [
            'tanggal' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:today'],
            'uang_muka_id' => ['required', 'integer', 'exists:wms_uang_muka_pelanggan,id'],
            'jumlah' => ['required', 'numeric', 'decimal:0,2', 'gt:0'],
        ];
    }

    public function attributes(): array
    {
        return [
            'uang_muka_id' => 'uang muka pelanggan',
            'jumlah' => 'nilai pemakaian',
        ];
    }

    public function messages(): array
    {
        return [
            'tanggal.before_or_equal' => 'Tanggal pemakaian uang muka tidak boleh di masa depan. Isi hari ini atau tanggal sebelumnya.',
        ];
    }
}
