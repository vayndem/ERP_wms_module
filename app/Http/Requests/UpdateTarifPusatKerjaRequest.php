<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTarifPusatKerjaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('aturTarif', $this->route('pusatKerja')) ?? false;
    }

    public function rules(): array
    {
        return [
            'tarif_tenaga_kerja_per_jam' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999'],
            'tarif_overhead_per_jam' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999'],
        ];
    }

    public function attributes(): array
    {
        return [
            'tarif_tenaga_kerja_per_jam' => 'tarif tenaga kerja per jam',
            'tarif_overhead_per_jam' => 'tarif overhead per jam',
        ];
    }
}
