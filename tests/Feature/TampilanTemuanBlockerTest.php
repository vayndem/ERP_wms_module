<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class TampilanTemuanBlockerTest extends TestCase
{
    public function test_rincian_total_menampilkan_baris_yang_berjumlah_total(): void
    {
        $html = Blade::render("@include('partials.rincian-total', ['baris' => \$baris])", ['baris' => [
            ['label' => 'Subtotal', 'nilai' => 200000, 'tetap' => true],
            ['label' => 'PPN', 'nilai' => 22000],
            ['label' => 'Diskon', 'nilai' => 5000, 'kurang' => true],
            ['label' => 'Ongkir', 'nilai' => 0],
            ['label' => 'Grand Total', 'nilai' => 217000, 'jumlah' => true, 'tetap' => true],
        ]]);

        preg_match_all('/<dd[^>]*>(- )?Rp&nbsp;([\d.]+)/', $html, $cocok, PREG_SET_ORDER);
        $nilai = array_map(fn ($m) => ($m[1] ? -1 : 1) * (int) str_replace('.', '', $m[2]), $cocok);

        $this->assertCount(4, $nilai);
        $this->assertSame(array_pop($nilai), array_sum($nilai));
        $this->assertStringNotContainsString('Ongkir', $html);
    }

    public function test_kode_mentah_diganti_kalimat(): void
    {
        $this->assertStringContainsString('Diposting', Blade::render('<x-kode nilai="POSTED" />'));
        $this->assertStringContainsString('Identitas pajak belum diisi', Blade::render('<x-kode nilai="IDENTITAS_KOSONG" />'));
        $this->assertStringContainsString('Kode baru', Blade::render('<x-kode nilai="KODE_BARU" />'));
    }

    public function test_tabel_punya_permukaan_dan_garis_sendiri(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString('.table thead :where(tr, th, td)', $css);
        $this->assertStringContainsString('border: 1px solid oklch(var(--bc) / 0.2);', $css);
    }

    public function test_nota_disetujui_bisa_dibatalkan_dengan_alasan_dan_tanda_memuat(): void
    {
        $halaman = file_get_contents(resource_path('views/faktur_pembelian/index.blade.php'));

        $this->assertStringContainsString("'tampil' => 'nota.bisa_dibalik'", $halaman);
        $this->assertStringContainsString('showLoaderOnConfirm: true', $halaman);
        $this->assertStringContainsString('/balik`', $halaman);
    }

    public function test_nilai_retur_pembelian_dijaga_hak_lihat_nilai(): void
    {
        foreach (['index', 'create'] as $nama) {
            $this->assertStringContainsString("@can('lihatNilai'", file_get_contents(resource_path("views/retur_pembelian/{$nama}.blade.php")));
        }
    }

    public function test_daftar_po_membaca_saringan_dari_tautan_dashboard(): void
    {
        $halaman = file_get_contents(resource_path('views/pembelian/index.blade.php'));

        $this->assertStringContainsString("request()->query('status_po')", $halaman);
        $this->assertStringContainsString("request()->boolean('menunggu_tagihan')", $halaman);
        $this->assertStringContainsString('x-model="extraParams.menunggu_tagihan"', $halaman);
    }

    public function test_po_penuh_disembunyikan_dari_daftar_penerimaan_tetapi_bisa_dicari(): void
    {
        $this->assertStringContainsString('data-cadangan="1"', file_get_contents(resource_path('views/penerimaan_barang/create.blade.php')));
        $this->assertStringContainsString('!option.dataset.cadangan || option.selected', file_get_contents(resource_path('js/smart-picker.js')));
    }

    public function test_pembalikan_yang_menunggu_tidak_menawarkan_formulir_lagi(): void
    {
        $kendali = file_get_contents(resource_path('views/wms_control/index.blade.php'));

        $this->assertSame(2, substr_count($kendali, '@if ($d->menunggu_pembalikan)'));
        $this->assertStringContainsString('row.menunggu_pembalikan', file_get_contents(resource_path('views/retur_pembelian/index.blade.php')));
    }

    public function test_keputusan_persetujuan_meminta_konfirmasi_dan_po_terkunci_tanpa_tombol_ubah(): void
    {
        $antrean = file_get_contents(resource_path('views/permintaan_persetujuan/index.blade.php'));

        $this->assertSame(2, substr_count($antrean, '@submit.prevent="putuskan($el)"'));
        $this->assertStringContainsString('Memproses keputusan', $antrean);
        $this->assertStringContainsString("'row.can_update && row.kunci == 0'", file_get_contents(resource_path('views/pembelian/index.blade.php')));
    }

    public function test_saringan_awal_bahan_semua_dan_lpb_dibalik_ditandai(): void
    {
        $this->assertStringContainsString("extraParams: { kategori_id: '', gudang_id: '', bawah_planning:", file_get_contents(resource_path('views/bahan/index.blade.php')));
        $this->assertStringContainsString('>Dibalik</span>', file_get_contents(resource_path('views/lacak_pembelian/index.blade.php')));
        $this->assertStringContainsString("'belum_bisa_dikreditkan_setelah_retur', 0)", file_get_contents(resource_path('views/laporan_pajak_djp/index.blade.php')));
    }

    public function test_daftar_retur_surat_jalan_tanpa_nilai_untuk_yang_tidak_berhak(): void
    {
        $halaman = file_get_contents(resource_path('views/surat_jalan/show.blade.php'));

        $this->assertStringContainsString('@if (! ($lihatNilaiRetur ?? false))', $halaman);
        $this->assertStringContainsString('@foreach (($lihatNilaiRetur ?? false) ? $daftarRetur : [] as $retur)', $halaman);
    }

    public function test_nilai_penjualan_menampilkan_sen_bila_ada(): void
    {
        $this->assertSame('Rp&nbsp;12.505,50', trim(\Illuminate\Support\Facades\Blade::render('<x-angka :n="12505.5" />')));
        $this->assertSame('Rp&nbsp;33.333', trim(\Illuminate\Support\Facades\Blade::render('<x-angka :n="33333" />')));
        $this->assertSame('78.642,56', trim(\Illuminate\Support\Facades\Blade::render('<x-angka :n="78642.56" :rp="false" />')));
    }
}
