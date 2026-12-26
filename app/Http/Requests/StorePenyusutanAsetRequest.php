<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePenyusutanAsetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('depreciate', $this->route('aset'));
    }
    public function rules(): array
    {
        return ['posting_date' => 'required|date_format:Y-m-d|after_or_equal:2000-01-01', 'period_label' => 'required|string|max:100', 'amount' => 'nullable|numeric|decimal:0,2|min:0.01', 'reason' => 'nullable|string|max:1000'];
    }
}
