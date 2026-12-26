<?php

namespace App\Http\Requests;

use App\Models\ReturPembelian;
use App\Models\ReturPenjualan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IsiNotaReturRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('isiNotaRetur', $this->retur()) ?? false;
    }

    public function retur(): ReturPenjualan|ReturPembelian
    {
        return $this->route('retur') ?? $this->route('returPembelian');
    }

    public function rules(): array
    {
        return [
            'nomor_nota_retur' => ['required', 'string', 'max:50', Rule::unique($this->retur()->getTable(), 'nomor_nota_retur')->ignore($this->retur()->getKey())],
            'tanggal_nota_retur' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'status_nota' => ['required', Rule::in(['MENUNGGU', 'DISETUJUI', 'DITOLAK'])],
            'alasan_tolak_nota' => ['nullable', 'required_if:status_nota,DITOLAK', 'string', 'min:5', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'nomor_nota_retur.unique' => 'Nomor nota retur ini sudah dipakai retur lain.',
            'alasan_tolak_nota.required_if' => 'Alasan penolakan wajib diisi.',
        ];
    }
}
