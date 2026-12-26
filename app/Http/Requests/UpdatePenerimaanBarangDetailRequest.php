<?php

namespace App\Http\Requests;

use App\Models\PenerimaanBarang;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePenerimaanBarangDetailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', PenerimaanBarang::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'id_kategori'            => 'nullable|integer|exists:kategori_bahans,id',
            'jumlah_barang_diterima' => 'required|numeric|gt:0',
            'lot_number'             => 'nullable|string|max:80',
            'harga'                  => 'nullable|numeric|decimal:0,4|min:0',
        ];
    }
}
