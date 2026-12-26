<?php

namespace App\Http\Requests;

use App\Models\FakturPembelian;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePpnImporRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('catatPpnImpor', FakturPembelian::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'tanggal' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:today'],
            'nomor_pib' => ['required', 'string', 'max:50'],
            'jumlah' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999999.99'],
            'coa_kas_bank_id' => ['required', 'integer', Rule::exists('wms_bagan_akun', 'id')->where('is_cash_bank', true)->where('is_active', true)],
        ];
    }

    public function messages(): array
    {
        return [
            'tanggal.before_or_equal' => 'Tanggal bayar PPN impor tidak boleh di masa depan. Isi hari ini atau tanggal sebelumnya.',
        ];
    }
}
