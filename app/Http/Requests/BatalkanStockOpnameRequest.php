<?php

namespace App\Http\Requests;

use App\Models\StockOpname;
use Illuminate\Foundation\Http\FormRequest;

class BatalkanStockOpnameRequest extends FormRequest
{
    public function authorize(): bool
    {
        $opname = $this->route('stock_opname');

        return $opname instanceof StockOpname && ($this->user()?->can('cancel', $opname) ?? false);
    }

    public function rules(): array
    {
        return ['approval_note' => ['required', 'string', 'max:2000']];
    }

    public function attributes(): array
    {
        return ['approval_note' => 'alasan pembatalan'];
    }
}
