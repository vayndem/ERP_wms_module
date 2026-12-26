<?php

namespace App\Http\Requests;

use App\Models\Aset;
use Illuminate\Foundation\Http\FormRequest;

class StoreAutomaticDepreciationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('depreciateAny', Aset::class) ?? false;
    }

    public function rules(): array
    {
        return ['posting_date' => 'required|date_format:Y-m-d|after_or_equal:2000-01-01', 'period_label' => 'required|string|max:100'];
    }
}
