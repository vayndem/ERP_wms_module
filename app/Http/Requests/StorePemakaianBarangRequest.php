<?php

namespace App\Http\Requests;

use App\Models\PemakaianBarang;
use Illuminate\Foundation\Http\FormRequest;

class StorePemakaianBarangRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', PemakaianBarang::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'kode_datapesanan' => 'nullable|string|max:100',
            'data_pesanan_id'  => ['nullable', 'integer', 'exists:wms_data_pesanan,id'],
            'tanggal'          => 'required|date_format:Y-m-d|after_or_equal:2000-01-01',
            'id_barang'        => 'required|exists:bahans,id',
            'id_gudang_asal'   => 'required|exists:gudangs,id',
            'id_gudang_tujuan' => 'nullable|exists:gudangs,id',
            'inventory_reservation_id' => 'nullable|exists:wms_reservasi_persediaan,id',
            'jumlah'           => 'required|numeric|gt:0',
            'status'           => 'required|in:DRAFT,POSTED',
            'keterangan'       => 'nullable|string',
            'operator'         => 'nullable|string|max:100',
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            $id = $this->input('data_pesanan_id');

            if (!$id) {
                return;
            }

            $pesanan = \App\Models\DataPesanan::find($id);

            if (!$pesanan) {
                return;
            }

            if (!$pesanan->menerimaBiaya()) {
                $validator->errors()->add(
                    'data_pesanan_id',
                    "Perintah kerja {$pesanan->nomor} berstatus {$pesanan->status} dan tidak dapat lagi menerima biaya."
                );
            }

            if ($this->filled('id_gudang_asal') && (int) $this->input('id_gudang_asal') !== (int) $pesanan->gudang_id) {
                $validator->errors()->add(
                    'data_pesanan_id',
                    "Perintah kerja {$pesanan->nomor} dikerjakan di gudang lain, jadi pemakaian ini tidak bisa dibebankan ke sana."
                );
            }
        }];
    }

}
