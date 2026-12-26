<?php

namespace App\Http\Requests;

use App\Models\AccountingPeriodLock;
use Illuminate\Foundation\Http\FormRequest;

class StoreAccountingPeriodLockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', AccountingPeriodLock::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'period_start' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'after_or_equal:period_start'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }
}
