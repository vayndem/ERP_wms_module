<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BalikNotaDiskonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('setujuiNotaDiskon', $this->route('nota')->faktur) ?? false;
    }

    public function rules(): array
    {
        return ['alasan' => ['required', 'string', 'min:5', 'max:255']];
    }

    public function messages(): array
    {
        return ['alasan.required' => 'Alasan pembatalan wajib diisi.', 'alasan.min' => 'Alasan pembatalan minimal 5 huruf.'];
    }
}
