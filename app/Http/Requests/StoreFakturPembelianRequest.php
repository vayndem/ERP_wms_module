<?php

namespace App\Http\Requests;

use App\Models\FakturPembelian;
use App\Models\PenerimaanBarang;
use App\Rules\KursMinimum;
use App\Rules\NsfpValid;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreFakturPembelianRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', FakturPembelian::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'kode_supplier' => $this->kode_supplier ?? $this->supplier_id ?? $this->id_suplier,
            'diskon'        => $this->diskon ?? 0,
            'ongkir'        => $this->ongkir ?? 0,
            'ppn_impor'     => $this->ppn_impor ?? 0,
            'pph'           => $this->pph ?? 0,
            'is_ppn'        => $this->boolean('is_ppn'),
            'diskon_di_faktur_pajak' => $this->boolean('is_ppn') && $this->boolean('diskon_di_faktur_pajak'),
        ]);

        if (!$this->boolean('is_ppn')) {
            $this->merge([
                'no_faktur_pajak'      => null,
                'tanggal_faktur_pajak' => null,
                'ppn_faktur_pajak'     => null,
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'no_invoice'              => 'required|string|max:100|unique:wms_faktur_pembelian,no_invoice',
            'lpb_ids'                 => 'required|array|min:1',
            'lpb_ids.*'               => 'required|integer|distinct|exists:wms_penerimaan_barang,id',
            'kode_supplier'           => 'required|exists:suppliers,id',
            'tanggal'                 => 'required|date_format:Y-m-d|after_or_equal:2000-01-01',
            'tgl_deadline_pembayaran' => 'nullable|date_format:Y-m-d|after_or_equal:2000-01-01',
            'is_ppn'                  => 'required|boolean',
            'no_faktur_pajak'         => [
                'nullable', 'string', 'max:30',
                new NsfpValid(),
                Rule::unique('wms_faktur_pembelian', 'no_faktur_pajak')
                    ->where('kode_supplier', $this->input('kode_supplier'))
                    ->whereNot('status', FakturPembelian::VOID),
            ],
            'tanggal_faktur_pajak'    => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'ppnbm'                   => ['nullable', 'numeric', 'max:0', 'min:0'],
            'kode_objek_pajak'        => [
                'nullable', 'string',
                Rule::exists('wms_kode_objek_pajak', 'kode')
                    ->where('is_active', true)
                    ->where('jenis_pph', $this->input('jenis_pph')),
            ],
            'diskon'                  => 'nullable|numeric|decimal:0,2|min:0',
            'diskon_di_faktur_pajak'  => 'required|boolean',
            'ppn_faktur_pajak'        => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999999'],
            'ongkir'                  => 'nullable|numeric|decimal:0,2|min:0',
            'ppn_impor'               => 'nullable|numeric|min:0|max:0',
            'jenis_pph'               => ['nullable', 'string', Rule::in(['PPH23', 'PPH22', 'PPH4A2'])],
            'note'                    => 'nullable|string',
            'mata_uang_asing'         => ['nullable', 'string', 'regex:/^[A-Z]{3}$/'],
            'kurs'                    => ['nullable', 'numeric', 'min:0.0001', Rule::requiredIf(fn () => filled($this->mata_uang_asing)), new KursMinimum($this->input('mata_uang_asing'))],
            'nilai_asing'             => ['nullable', 'numeric', 'decimal:0,2', 'min:0.01', Rule::requiredIf(fn () => filled($this->mata_uang_asing))],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $lpbs = PenerimaanBarang::query()
                ->whereIn('id', $this->input('lpb_ids', []))
                ->whereNull('no_invoice')
                ->where('status', PenerimaanBarang::POSTED)
                ->with('pembelian:id,no_po,supplier_id')
                ->get();

            $supplierIds = $lpbs->pluck('pembelian.supplier_id')->filter()->unique();
            if (
                $lpbs->count() !== count($this->input('lpb_ids', []))
                || $supplierIds->count() !== 1
                || (int) $supplierIds->first() !== (int) $this->input('kode_supplier')
            ) {
                $validator->errors()->add(
                    'lpb_ids',
                    'LPB/BAP harus tersedia dan seluruhnya berasal dari supplier yang dipilih.'
                );
            }
        }];
    }

    public function messages(): array
    {
        return [
            'ppnbm.max' => 'PPnBM tidak dicatat di sistem ini. Kosongkan isian PPnBM.',
            'ppn_impor.max' => 'PPN impor tidak menambah hutang pemasok. Catat terpisah dari detail faktur sesudah faktur disetujui.',
            'kode_objek_pajak.exists' => 'Kode objek pajak tidak dikenal atau tidak sesuai dengan jenis PPh yang dipilih.',
        ];
    }
}
