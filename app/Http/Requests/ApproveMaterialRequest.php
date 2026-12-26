<?php

namespace App\Http\Requests;

use Illuminate\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class ApproveMaterialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('approve', $this->route('request')) ?? false;
    }

    public function rules(): array
    {
        return [
            'items'              => 'required|array|min:1',
            'items.*.jumlah_acc' => 'required|numeric|min:0',
            'catatan_approver'   => 'nullable|string',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $milik = $this->route('request')->details()->get()->keyBy('id');
            $dikirim = $this->input('items', []);

            if (array_diff(array_keys($dikirim), $milik->keys()->all()) || array_diff($milik->keys()->all(), array_keys($dikirim))) {
                $validator->errors()->add('items', 'Daftar barang harus persis sama dengan baris permintaan ini.');
                return;
            }

            foreach ($dikirim as $id => $item) {
                if ((float) $item['jumlah_acc'] > (float) $milik[$id]->jumlah_minta) {
                    $validator->errors()->add("items.{$id}.jumlah_acc", 'Jumlah disetujui tidak boleh melebihi jumlah diminta.');
                }
            }
        }];
    }
}
