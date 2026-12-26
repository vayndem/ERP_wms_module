<?php

namespace App\Http\Requests;

use App\Models\TaxRate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTaxRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $taxRate = $this->route('tax_rate');
        return $taxRate
            ? ($this->user()?->can('update', $taxRate) ?? false)
            : ($this->user()?->can('create', TaxRate::class) ?? false);
    }

    public function rules(): array
    {
        return [
            'tax_type' => ['required', Rule::in(['PPN', 'PPH23', 'PPH22', 'PPH4A2'])],
            'rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'effective_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'effective_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'after_or_equal:effective_from'],
            'is_active' => ['required', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
