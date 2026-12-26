<?php

namespace App\Http\Requests;

use App\Models\FakturPembelian;
use App\Models\NotaDiskonPembelian;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreNotaDiskonPembelianRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('buatNotaDiskon', $this->faktur()) ?? false;
    }

    public function faktur(): FakturPembelian
    {
        return FakturPembelian::findOrFail($this->route('id'));
    }

    public function rules(): array
    {
        $pengganti = $this->input('jenis') === NotaDiskonPembelian::FP_PENGGANTI;
        $potong = $this->input('jenis') === NotaDiskonPembelian::POTONG_PPH;

        return [
            'nomor' => ['required', 'string', 'max:50', Rule::unique('wms_nota_diskon_pembelian', 'nomor')->where('faktur_pembelian_id', $this->route('id'))],
            'tanggal' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'jenis' => ['required', Rule::in([NotaDiskonPembelian::TANPA_FP, NotaDiskonPembelian::FP_PENGGANTI, NotaDiskonPembelian::POTONG_PPH])],
            'nilai' => ['required', 'numeric', 'decimal:0,2', 'gt:0'],
            'pph' => $potong ? ['required', 'numeric', 'decimal:0,2', 'gt:0', 'lt:nilai'] : ['nullable'],
            'nomor_bukti_potong' => $potong ? ['required', 'string', 'max:50'] : ['nullable'],
            'no_faktur_pajak_pengganti' => $pengganti ? ['required', 'regex:/^\d{17}$/'] : ['nullable'],
            'tanggal_faktur_pajak_pengganti' => $pengganti ? ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'] : ['nullable'],
            'alasan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'nomor.unique' => 'Nomor nota diskon ini sudah dicatat untuk faktur tersebut.',
            'no_faktur_pajak_pengganti.regex' => 'Nomor Faktur Pajak pengganti harus 17 digit angka.',
        ];
    }
}
