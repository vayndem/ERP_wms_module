<?php

namespace App\Http\Requests;

use App\Models\FakturPembelian;
use Illuminate\Foundation\Http\FormRequest;

class BatalPpnImporRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('catatPpnImpor', FakturPembelian::class) ?? false;
    }

    public function rules(): array
    {
        return ['alasan' => ['required', 'string', 'min:5', 'max:255']];
    }
}
