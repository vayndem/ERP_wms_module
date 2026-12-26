<?php

namespace App\Http\Requests;

use App\Models\BaganAkun;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePenerimaanPembayaranRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('terimaPembayaran', $this->route('faktur')) ?? false;
    }

    public function rules(): array
    {
        return [
            'tanggal' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:today'],
            'coa_kas_bank_id' => ['required', 'integer', Rule::exists('wms_bagan_akun', 'id')
                ->where(fn ($query) => $query->where('is_cash_bank', 1)->where('is_active', 1)->where('is_postable', 1))],
            'jumlah' => ['required', 'numeric', 'decimal:0,2', 'gt:0'],
            'referensi' => ['nullable', 'string', 'max:50'],
        ];
    }

    public function attributes(): array
    {
        return ['coa_kas_bank_id' => 'akun kas/bank'];
    }

    public function messages(): array
    {
        return [
            'tanggal.before_or_equal' => 'Tanggal bayar tidak boleh di masa depan. Isi hari ini atau tanggal sebelumnya.',
        ];
    }
}
