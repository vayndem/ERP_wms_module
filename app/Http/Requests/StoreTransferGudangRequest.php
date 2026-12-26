<?php

namespace App\Http\Requests;

use App\Models\TransferGudang;
use Illuminate\Foundation\Http\FormRequest;

class StoreTransferGudangRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', TransferGudang::class) ?? false;
    }
    public function rules(): array
    {
        return ['tanggal' => 'required|date_format:Y-m-d|after_or_equal:2000-01-01', 'gudang_asal_id' => 'required|different:gudang_tujuan_id|exists:gudangs,id', 'gudang_tujuan_id' => 'required|exists:gudangs,id', 'keterangan' => 'nullable|string|max:2000', 'details' => 'required|array|min:1', 'details.*.bahan_id' => 'required|distinct|exists:bahans,id', 'details.*.jumlah' => 'required|numeric|gt:0', 'details.*.keterangan' => 'nullable|string|max:1000'];
    }
}
