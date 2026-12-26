<?php

namespace App\Http\Requests;

use App\Models\Jurnal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreJurnalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Jurnal::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'tanggal'          => 'required|date_format:Y-m-d|after_or_equal:2000-01-01|before_or_equal:today',
            'keterangan'       => 'nullable|string',
            'sumber_transaksi' => 'nullable|string|max:100',
            'reff_id'          => 'nullable|integer',
            'details'          => 'required|array|min:2',
            'details.*.coa_id' => ['required', 'integer', Rule::exists('wms_bagan_akun', 'id')->where(
                fn($query) => $query->where('is_active', 1)->where('is_postable', 1)
            )],
            'details.*.debit'  => 'nullable|numeric|decimal:0,2|min:0',
            'details.*.kredit' => 'nullable|numeric|decimal:0,2|min:0',
            'details.*.keterangan' => 'nullable|string|max:500',
        ];
    }

    public function messages(): array
    {
        return ['tanggal.before_or_equal' => 'Tanggal jurnal tidak boleh di masa depan. Isi hari ini atau tanggal sebelumnya.'];
    }

    public function after(): array
    {
        return [function ($validator) {
            $debit = 0;
            $credit = 0;
            foreach ($this->input('details', []) as $line) {
                $d = (float) ($line['debit'] ?? 0);
                $c = (float) ($line['kredit'] ?? 0);
                if (($d > 0) === ($c > 0)) {
                    $validator->errors()->add('details', 'Setiap baris harus berisi tepat salah satu debit atau kredit.');
                }
                $debit += $d;
                $credit += $c;
            }
            if ($debit <= 0 || abs($debit - $credit) > 0.01) {
                $validator->errors()->add('details', 'Total debit dan kredit jurnal harus seimbang.');
            }
        }];
    }
}
