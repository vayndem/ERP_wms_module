<?php

namespace App\Http\Requests;

use App\Models\StockOpname;
use Illuminate\Foundation\Http\FormRequest;

class StoreStockOpnameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', StockOpname::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'warehouse_id' => 'required|integer|exists:gudangs,id',
            'cutoff_at' => 'required|date|after_or_equal:2000-01-01|before:2100-01-01',
            'notes' => 'nullable|string|max:2000',
            'items' => 'required|array|min:1',
            'items.*.bahan_id' => 'required|integer|distinct|exists:bahans,id',
            'items.*.physical_quantity' => 'required|numeric|min:0',
            'items.*.reason' => 'nullable|string|max:150',
            'items.*.notes' => 'nullable|string|max:1000',
        ];
    }
}
