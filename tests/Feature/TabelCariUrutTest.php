<?php

namespace Tests\Feature;

use App\Models\PenerimaanBarang;
use App\Models\ReturPembelian;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\DataGelombang2;
use Tests\TestCase;

class TabelCariUrutTest extends TestCase
{
    use DatabaseTransactions;
    use DataGelombang2;

    private const TABEL = [
        'period-lock.index' => ['period_start', 'period_end', 'status', 'reason', 'locked_by_name'],
        'bagan-akun.index' => ['kode_akun', 'nama_akun', 'kategori_akun', 'posisi_normal', 'keterangan'],
        'bahan.index' => ['nama', 'kategori_nama', 'gudang_nama', 'stok_onhand', 'stok_onpurchase', 'layer_quantity', 'average_cost', 'inventory_value', 'stock_status'],
        'faktur-pembelian.index' => ['no_invoice', 'tanggal', 'supplier_nama', 'tgl_deadline_pembayaran', 'grand_total', 'sisa_tagihan', 'status_pembayaran'],
        'jurnal.index' => ['no_jurnal', 'tanggal', 'sumber_transaksi', 'keterangan', 'total_debit', 'total_kredit'],
        'kategori-bahan.index' => ['katnama', 'tipe_pembebanan_nama', 'coa_persediaan_label', 'coa_beban_label'],
        'pemakaian-barang.index' => ['kode', 'kode_datapesanan', 'tanggal', 'barang.nama', 'jumlah', 'harga_satuan', 'total_nilai', 'status', 'operator'],
        'pembelian.index' => ['no_po', 'tanggal', 'nama', 'grand_total', 'status'],
        'penerimaan-barang.index' => ['id_lpb', 'jenis_lpb_label', 'tanggal', 'no_po', 'supplier_nama', 'gudang_nama', 'no_sj', 'user_nama'],
        'request.index' => ['no_request', 'requester_nama', 'status', 'created_at'],
        'retur-pembelian.index' => ['no_retur', 'tanggal', 'id_lpb', 'alasan', 'total_nilai', 'status_label', 'status_nota'],
        'stock-opname.index' => ['number', 'cutoff_at', 'warehouse_name', 'details_count', 'status'],
        'supplier.index' => ['nama', 'alamat', 'npwp', 'telp', 'up', 'pembayaran'],
        'tax-rate.index' => ['tax_type', 'rate', 'effective_from', 'effective_until', 'is_active', 'description'],
        'tipe-pembebanan.index' => ['nama_tipe', 'keterangan'],
        'user.index' => ['name', 'email', 'role_label', 'status_label', 'login_terakhir'],
        'user.login-audit' => ['created_at', 'event', 'email', 'ip_address', 'pengguna'],
    ];

    public function test_every_table_survives_search_and_sort_on_every_column(): void
    {
        $this->beli();
        $admin = $this->superAdmin();

        foreach (self::TABEL as $rute => $kolom) {
            foreach (array_keys($kolom) as $urut) {
                $jawaban = $this->actingAs($admin)->get($this->alamat($rute, $kolom, 'a1', $urut), ['X-Requested-With' => 'XMLHttpRequest']);
                $jawaban->assertOk();
                $this->assertNull($jawaban->json('error'), "{$rute} {$kolom[$urut]}: {$jawaban->json('error')}");
            }
        }
    }

    public function test_all_nineteen_lists_keep_inserted_column_names_out_of_the_query(): void
    {
        $this->beli();
        $admin = $this->superAdmin();
        $semua = self::TABEL + [
            'supplier.dataTable' => ['nama', 'alamat', 'npwp', 'telp', 'up', 'pembayaran'],
            'requestdetail.index' => ['id', 'nama_barang', 'jumlah_acc', 'realisasi'],
        ];
        $sql = [];
        \Illuminate\Support\Facades\DB::listen(function ($kueri) use (&$sql) {
            $sql[] = strtolower($kueri->sql);
        });

        $this->assertCount(19, $semua);
        foreach ($semua as $rute => $kolom) {
            foreach (['kolom_sisipan', 'password', 'id`) or sleep(1)#'] as $sisipan) {
                $sql = [];
                $daftar = array_merge($kolom, [$sisipan]);
                $jawaban = $this->actingAs($admin)->get($this->alamat($rute, $daftar, 'a1', count($kolom)), ['X-Requested-With' => 'XMLHttpRequest']);

                $jawaban->assertOk();
                $galat = (string) $jawaban->json('error');
                $this->assertTrue($galat === '' || str_contains($galat, 'Invalid column name'), "{$rute} {$sisipan}: {$galat}");
                foreach (['kolom_sisipan', 'password` like', 'by `password', 'sleep(1)'] as $jejak) {
                    $this->assertStringNotContainsString($jejak, implode(' ', $sql), "{$rute} {$sisipan}");
                }
            }
        }
    }

    public function test_search_still_finds_rows_by_status_label_and_supplier(): void
    {
        [, $faktur] = $this->beli();
        $admin = $this->superAdmin();

        foreach (['Belum Dibayar', $faktur->supplier->nama, $faktur->no_invoice] as $cari) {
            $hasil = $this->actingAs($admin)->get($this->alamat('faktur-pembelian.index', self::TABEL['faktur-pembelian.index'], $cari, 0), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
            $this->assertGreaterThan(0, $hasil->json('recordsFiltered'), $cari);
        }
    }

    public function test_warehouse_cannot_probe_return_values_through_search_or_sort(): void
    {
        [$lpb] = $this->beli();
        $retur = $this->retur($lpb, 4);
        $gudang = $this->petugasDi(\App\Models\Gudang::findOrFail($lpb->gudang_id));
        $nilai = (string) (int) ReturPembelian::findOrFail($retur->id)->total_nilai;

        foreach (['total_nilai', 'TOTAL_NILAI', 'wms_retur_pembelian.total_nilai', 'Dpp', 'wms_retur_pembelian.dpp'] as $nama) {
            $hasil = $this->actingAs($gudang)->get($this->alamat('retur-pembelian.index', ['no_retur', $nama], $nilai, 1), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
            $this->assertSame(0, $hasil->json('recordsFiltered'), $nama);
            $this->assertStringNotContainsString(strtolower(last(explode('.', $nama))), strtolower((string) json_encode($hasil->json('queries'))));
        }
    }

    private function beli(): array
    {
        $lpb = $this->terima($this->gudangBaru(), 10, 100000);
        $faktur = $this->setujuiFaktur($this->fakturkan($lpb, ['is_ppn' => 1])->assertCreated()->json('data.id'));

        return [$lpb->fresh('details'), $faktur];
    }

    private function retur(PenerimaanBarang $lpb, float $jumlah): ReturPembelian
    {
        $id = $this->actingAs($this->superAdmin())->postJson(route('retur-pembelian.store'), [
            'lpb_id' => $lpb->id,
            'tanggal' => today()->toDateString(),
            'alasan' => 'Barang tidak sesuai pesanan',
            'details' => [['lpb_detail_id' => $lpb->details->first()->id, 'jumlah_retur' => $jumlah]],
        ])->assertCreated()->json('data.id');

        return ReturPembelian::findOrFail($id);
    }

    private function alamat(string $rute, array $kolom, string $cari, int $urut): string
    {
        $kueri = ['draw' => 1, 'start' => 0, 'length' => 10, 'search' => ['value' => $cari, 'regex' => 'false'], 'order' => [['column' => $urut, 'dir' => 'asc']], 'columns' => []];
        foreach ($kolom as $nama) {
            $kueri['columns'][] = ['data' => $nama, 'name' => $nama, 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']];
        }

        return route($rute) . '?' . http_build_query($kueri);
    }
}
