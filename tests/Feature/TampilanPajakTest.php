<?php

namespace Tests\Feature;

use Tests\TestCase;

class TampilanPajakTest extends TestCase
{
    public function test_nomor_faktur_pajak_pembelian_tidak_lagi_wajib_di_layar(): void
    {
        foreach (['create', 'edit'] as $nama) {
            $form = file_get_contents(resource_path("views/faktur_pembelian/{$nama}.blade.php"));

            $this->assertStringNotContainsString(':required="form.is_ppn"', $form);
            $this->assertStringNotContainsString(':required="isPpn"', $form);
            $this->assertStringNotContainsString('wajib diisi dengan format', $form);
        }
    }

    public function test_tanda_nomor_pajak_membedakan_menunggu_dan_terlambat(): void
    {
        $tanda = view('partials.status-nomor-pajak', ['status' => 'TERLAMBAT'])->render();

        $this->assertStringContainsString('Terlambat isi nomor pajak', $tanda);
        $this->assertStringContainsString('badge-error', $tanda);
        $this->assertSame('', trim(view('partials.status-nomor-pajak', ['status' => 'TIDAK_PERLU'])->render()));
        $this->assertSame('', trim(view('partials.status-nomor-pajak', ['status' => null])->render()));
    }

    public function test_aksi_isi_nomor_pajak_hanya_muncul_bila_rute_tersedia(): void
    {
        foreach (['faktur_penjualan/show' => 'faktur-penjualan.nomor-pajak', 'faktur_pembelian/index' => 'faktur-pembelian.nomor-pajak'] as $halaman => $rute) {
            $this->assertStringContainsString("Route::has('{$rute}')", file_get_contents(resource_path("views/{$halaman}.blade.php")));
        }
    }

    public function test_form_faktur_pembelian_mengirim_diskon_di_faktur_dan_ppn_faktur(): void
    {
        foreach (['create', 'edit'] as $nama) {
            $form = file_get_contents(resource_path("views/faktur_pembelian/{$nama}.blade.php"));

            $this->assertStringContainsString('Diskon tercantum di Faktur Pajak', $form);
            $this->assertStringContainsString('PPN menurut Faktur Pajak', $form);
            $this->assertStringContainsString('data.peringatan', $form);
        }
    }

    public function test_beda_ppn_ditampilkan_sebelum_persetujuan(): void
    {
        $daftar = file_get_contents(resource_path('views/faktur_pembelian/index.blade.php'));

        $this->assertStringContainsString('teksPeringatanPpn(invoice.peringatan_ppn)', $daftar);
        $this->assertStringContainsString('window.teksPeringatanPpn(beda)', $daftar);
    }

    public function test_jenis_pph_tidak_lagi_bawaan_pph_23(): void
    {
        $buat = file_get_contents(resource_path('views/faktur_pembelian/create.blade.php'));

        $this->assertStringNotContainsString("jenis_pph: 'PPH23'", $buat);
        $this->assertStringContainsString("item.id_bahan === null) ? 'PPH23' : ''", $buat);
        $this->assertStringContainsString('sesuaikanPph($event.target)', file_get_contents(resource_path('views/faktur_pembelian/edit.blade.php')));
    }

    public function test_nota_retur_bisa_diisi_dari_surat_jalan_dan_daftar_retur_pembelian(): void
    {
        $penjualan = file_get_contents(resource_path('views/surat_jalan/show.blade.php'));
        $pembelian = file_get_contents(resource_path('views/retur_pembelian/index.blade.php'));

        $this->assertStringContainsString("route('retur-penjualan.nota-retur', \$retur)", $penjualan);
        $this->assertStringContainsString('/nota-retur`', $pembelian);
        foreach ([$penjualan, $pembelian] as $halaman) {
            $this->assertStringContainsString('name="alasan_tolak_nota"', str_replace('x-model="nota.alasan_tolak_nota"', 'name="alasan_tolak_nota"', $halaman));
            $this->assertStringContainsString('data-tip="Isi nota retur"', $halaman);
        }
    }

    public function test_laporan_pajak_menampilkan_selisih_sebagai_baris_sendiri(): void
    {
        $laporan = file_get_contents(resource_path('views/laporan_pajak_djp/index.blade.php'));

        $this->assertStringContainsString("'Selisih' => \$rekonsiliasiPpnKeluaran['selisih']", $laporan);
        $this->assertStringContainsString('Retur Belum Bisa Dilaporkan', $laporan);
    }

    public function test_saldo_pelanggan_menyebut_asalnya(): void
    {
        $halaman = file_get_contents(resource_path('views/faktur_penjualan/show.blade.php'));

        $this->assertStringContainsString('Pakai Saldo Pelanggan', $halaman);
        $this->assertStringContainsString("\$um->asal === 'RETUR' ? 'Dari retur' : 'Kelebihan bayar'", $halaman);
        $this->assertStringContainsString('jadi_saldo', file_get_contents(resource_path('views/surat_jalan/show.blade.php')));
    }

    public function test_diskon_susulan_bisa_dibuat_disetujui_dan_dibatalkan_dari_detail_faktur(): void
    {
        $halaman = file_get_contents(resource_path('views/faktur_pembelian/index.blade.php'));

        foreach (['TANPA_FP', 'FP_PENGGANTI', 'POTONG_PPH', '/nota-diskon`', "url('nota-diskon-pembelian')", 'bukti potong perlu dibetulkan'] as $isi) {
            $this->assertStringContainsString($isi, $halaman);
        }
        $this->assertStringContainsString("'saldo_pelanggan' => 'Sisa saldo'", file_get_contents(resource_path('views/accounting_reconciliation/show.blade.php')));
    }
}
