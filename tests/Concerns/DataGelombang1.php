<?php

namespace Tests\Concerns;

use App\Models\BaganAkun;
use App\Models\Bahan;
use App\Models\FakturPembelian;
use App\Models\FakturPenjualan;
use App\Models\Gudang;
use App\Models\Jurnal;
use App\Models\KategoriBahan;
use App\Models\Pelanggan;
use App\Models\PembagianGudang;
use App\Models\PenerimaanBarang;
use App\Models\PesananPembelian;
use App\Models\Supplier;
use App\Models\TipeBarang;
use App\Models\User;
use Illuminate\Support\Str;

trait DataGelombang1
{
    protected function pengguna(int $peran): User
    {
        return User::factory()->create(['type' => $peran]);
    }

    protected function superAdmin(): User
    {
        return $this->pengguna(User::ROLE_SUPER_ADMIN);
    }

    protected function kode(string $awalan): string
    {
        return $awalan . '-' . Str::upper(Str::random(8));
    }

    protected function gudangBaru(): Gudang
    {
        return Gudang::create(Gudang::firstOrFail()->replicate()->fill(['nama' => $this->kode('GD'), 'kode' => $this->kode('GD')])->getAttributes());
    }

    protected function petugasDi(Gudang $gudang, int $peran = User::ROLE_WAREHOUSE): User
    {
        $petugas = $this->pengguna($peran);
        PembagianGudang::create(['user_id' => $petugas->id, 'gudang_id' => $gudang->id, 'boleh_menerima' => true, 'boleh_npk' => true, 'boleh_transfer' => true, 'boleh_opname' => true]);

        return $petugas;
    }

    protected function bahanBaru(): Bahan
    {
        $bahan = Bahan::firstOrFail()->replicate(['deleted_at']);
        $bahan->nama = $this->kode('Bahan');
        foreach (['kode', 'kode_barang', 'barcode'] as $kolom) {
            if (array_key_exists($kolom, $bahan->getAttributes())) {
                $bahan->{$kolom} = $this->kode('BR');
            }
        }
        $bahan->save();

        return $bahan;
    }

    protected function supplierBaru(): Supplier
    {
        return Supplier::create(['nama' => $this->kode('Supplier'), 'alamat' => 'Jalan Uji', 'telp' => '0800000000', 'pembayaran' => 'Transfer']);
    }

    protected function akun(): array
    {
        return BaganAkun::where('is_active', 1)->where('is_postable', 1)->orderBy('id')->limit(2)->pluck('id')->all();
    }

    protected function jurnalBaru(string $status = 'DRAFT', array $atribut = []): Jurnal
    {
        [$debit, $kredit] = $this->akun();
        $jurnal = Jurnal::create($atribut + [
            'no_jurnal' => $this->kode('UJI'),
            'tanggal' => today()->toDateString(),
            'status' => $status,
            'sumber_transaksi' => 'MANUAL',
            'keterangan' => 'Jurnal uji',
            'total_debit' => 1000,
            'total_kredit' => 1000,
        ]);
        $jurnal->details()->create(['coa_id' => $debit, 'debit' => 1000, 'kredit' => 0]);
        $jurnal->details()->create(['coa_id' => $kredit, 'debit' => 0, 'kredit' => 1000]);

        return $jurnal;
    }

    protected function poBaru(array $atribut = [], float $jumlah = 10, float $diterima = 0): PesananPembelian
    {
        $po = PesananPembelian::create($atribut + [
            'no_po' => $this->kode('PO'),
            'tanggal' => today()->toDateString(),
            'supplier_id' => $this->supplierBaru()->id,
            'gudang_id' => Gudang::firstOrFail()->id,
            'status' => 'OPEN',
            'document_type' => PesananPembelian::firstOrFail()->document_type,
        ]);
        $po->details()->create(['bahan_id' => $this->bahanBaru()->id, 'jumlah' => $jumlah, 'harga' => 5000, 'exclude' => $jumlah * 5000, 'ppn' => 0, 'include' => $jumlah * 5000, 'diterima' => $diterima, 'jenis' => 0]);

        return $po;
    }

    protected function lpbBaru(string $status = 'POSTED', ?Gudang $gudang = null): PenerimaanBarang
    {
        $gudang ??= Gudang::firstOrFail();
        $po = $this->poBaru(['gudang_id' => $gudang->id]);
        $lpb = PenerimaanBarang::create([
            'id_lpb' => $this->kode('LPB'),
            'document_type' => PenerimaanBarang::firstOrFail()->document_type,
            'tanggal' => today()->toDateString(),
            'no_po' => $po->no_po,
            'gudang_id' => $gudang->id,
            'no_sj' => 'SJ-UJI',
            'id_user' => User::firstOrFail()->id,
            'status' => $status,
        ]);
        $lpb->details()->create([
            'id_bahan' => $po->details()->first()->bahan_id,
            'id_kategori' => KategoriBahan::firstOrFail()->id,
            'jumlah_barang_diterima' => 10,
            'jumlah_tersisa' => 10,
            'harga' => 5000,
        ]);

        return $lpb;
    }

    protected function fakturPembelianBaru(array $atribut = []): FakturPembelian
    {
        return FakturPembelian::create($atribut + [
            'no_invoice' => $this->kode('INV'),
            'kode_supplier' => $this->supplierBaru()->id,
            'tanggal' => today()->toDateString(),
            'sub_total' => 100000,
            'grand_total' => 100000,
            'sisa_tagihan' => 100000,
            'status' => FakturPembelian::UNPAID,
        ]);
    }
}
