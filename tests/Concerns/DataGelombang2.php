<?php

namespace Tests\Concerns;

use App\Models\BaganAkun;
use App\Models\Bahan;
use App\Models\FakturPembelian;
use App\Models\FakturPenjualan;
use App\Models\Gudang;
use App\Models\Jurnal;
use App\Models\Pelanggan;
use App\Models\PenerimaanBarang;
use App\Models\PesananPembelian;
use App\Models\SuratJalan;
use App\Models\User;
use App\Services\AccountingReconciliationService;
use App\Services\FakturPenjualanService;
use App\Services\PenjualanService;
use Illuminate\Support\Facades\DB;

trait DataGelombang2
{
    use DataGelombang1;

    protected function assertInvarianValid(): void
    {
        $menyimpang = app(AccountingReconciliationService::class)->checks()->where('invalid', '>', 0)->pluck('key')->all();

        $this->assertSame($this->invarianAwal ?? [], $menyimpang, 'Invarian menyimpang: ' . implode(', ', $menyimpang));
    }

    protected function terima(Gudang $gudang, float $jumlah = 10, float $harga = 10000, ?int $bahanId = null): PenerimaanBarang
    {
        $po = $this->poBaru(['gudang_id' => $gudang->id], $jumlah);
        $po->details()->update(['harga' => $harga, 'exclude' => $jumlah * $harga, 'include' => $jumlah * $harga]);
        if ($bahanId) {
            $po->details()->update(['bahan_id' => $bahanId]);
        }

        $this->actingAs($this->superAdmin())->postJson(route('penerimaan-barang.store'), [
            'tanggal' => today()->toDateString(),
            'no_po' => $po->no_po,
            'no_sj' => 'SJ-G2',
            'details' => [[
                'id_bahan' => $po->details()->first()->bahan_id,
                'id_kategori' => Bahan::findOrFail($po->details()->first()->bahan_id)->kategori,
                'jumlah_barang_diterima' => $jumlah,
            ]],
        ])->assertSuccessful();

        return PenerimaanBarang::with('details')->where('no_po', $po->no_po)->firstOrFail();
    }

    protected function fakturkan(PenerimaanBarang $lpb, array $lain = [])
    {
        return $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING))->postJson(route('faktur-pembelian.store'), $lain + [
            'no_invoice' => $this->kode('INV'),
            'lpb_ids' => [$lpb->id],
            'kode_supplier' => PesananPembelian::where('no_po', $lpb->no_po)->value('supplier_id'),
            'tanggal' => today()->toDateString(),
            'is_ppn' => 0,
        ]);
    }

    protected function setujuiFaktur(int $id): FakturPembelian
    {
        $this->actingAs($this->pengguna(User::ROLE_ACCOUNTING_MANAGER))
            ->postJson(route('faktur-pembelian.approve', $id))->assertOk();

        return FakturPembelian::findOrFail($id);
    }

    protected function pengiriman(float $jumlah = 4, bool $ppn = false, float $harga = 100000, ?Pelanggan $pelanggan = null): SuratJalan
    {
        $lpb = $this->terima($this->gudangBaru(), max(10, $jumlah));
        $admin = $this->superAdmin();
        $this->actingAs($admin);
        $pelanggan ??= $this->pelangganBaru();
        $layanan = app(PenjualanService::class);
        $pesanan = $layanan->buatPesanan([
            'tanggal' => today()->toDateString(),
            'pelanggan_id' => $pelanggan->id,
            'gudang_id' => $lpb->gudang_id,
            'is_ppn' => $ppn,
            'details' => [['bahan_id' => $lpb->details->first()->id_bahan, 'jumlah' => $jumlah, 'harga_satuan' => $harga]],
        ], $admin);
        $suratJalan = $layanan->buatSuratJalan($pesanan, [
            'tanggal' => today()->toDateString(),
            'details' => [['pesanan_penjualan_detail_id' => $pesanan->details->first()->id, 'jumlah' => $jumlah]],
        ], $admin);

        return $layanan->postingSuratJalan($suratJalan, $admin)->load('details');
    }

    protected function pelangganBaru(): Pelanggan
    {
        return Pelanggan::create(['kode' => $this->kode('CUST'), 'nama' => 'PT Pembeli', 'termin_hari' => 30, 'is_active' => true]);
    }

    protected function fakturJual(SuratJalan $suratJalan, array $lain = []): FakturPenjualan
    {
        $akuntan = $this->pengguna(User::ROLE_ACCOUNTING);
        $this->actingAs($akuntan);
        $layanan = app(FakturPenjualanService::class);
        $faktur = $layanan->buatDariSuratJalan($suratJalan, $lain + ['tanggal' => today()->toDateString()], $akuntan);

        $this->post(route('faktur-penjualan.post', $faktur))->assertSessionHasNoErrors();

        return $faktur->fresh();
    }

    protected function kasBank(): int
    {
        return (int) BaganAkun::where('is_cash_bank', 1)->where('is_active', 1)->where('is_postable', 1)->value('id');
    }

    protected function saldoAkun(int $coaId): float
    {
        return round((float) DB::table('wms_jurnal_detail as d')
            ->join('wms_jurnal as j', 'j.id', '=', 'd.jurnal_id')
            ->whereIn('j.status', ['POSTED', 'REVERSED'])
            ->where('d.coa_id', $coaId)
            ->selectRaw('COALESCE(SUM(d.debit - d.kredit), 0) as saldo')
            ->value('saldo'), 2);
    }

    protected function barisJurnal(string $sumber, int $reff): array
    {
        $jurnal = Jurnal::with('details')->where('sumber_transaksi', $sumber)->where('reff_id', $reff)->firstOrFail();

        return $jurnal->details->groupBy('coa_id')
            ->map(fn ($baris) => [round((float) $baris->sum('debit'), 2), round((float) $baris->sum('kredit'), 2)])
            ->all();
    }
}
