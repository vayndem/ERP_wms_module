<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class TampilanGelombang1Test extends TestCase
{
    use DatabaseTransactions;

    private function akar(string $jalur = ''): string
    {
        $akar = getenv('TAMPILAN_AKAR') ?: resource_path();

        return $jalur === '' ? $akar : $akar . '/' . $jalur;
    }

    private function isiBlade(): array
    {
        $hasil = [];
        $berkas = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->akar('views')));

        foreach ($berkas as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
                $hasil[str_replace('\\', '/', substr($file->getPathname(), strlen($this->akar('views')) + 1))] = file_get_contents($file->getPathname());
            }
        }

        return $hasil;
    }

    private function pelanggar(string $pola, array $kecuali = []): array
    {
        return array_keys(array_filter(
            $this->isiBlade(),
            fn(string $isi, string $nama) => !in_array($nama, $kecuali, true) && preg_match($pola, $isi) === 1,
            ARRAY_FILTER_USE_BOTH
        ));
    }

    public function test_tautan_berisi_skrip_tidak_masuk_ke_javascript(): void
    {
        $finance = User::factory()->create(['type' => User::ROLE_FINANCE]);
        $muatan = "');alert(document.cookie)//";

        $isi = $this->actingAs($finance)->get(route('faktur-pembelian.index', ['invoice' => $muatan]))->assertOk()->getContent();

        $this->assertStringNotContainsString("focusId: '');alert", $isi);
        $this->assertStringNotContainsString("focusId: '&#039;);alert", $isi);
    }

    public function test_masukan_dari_permintaan_tidak_ditempel_di_dalam_tanda_kutip_javascript(): void
    {
        $this->assertSame([], $this->pelanggar('/[\w\]]\s*[:=(]\s*\'\{\{\s*(request\(|old\(|\$request|session\()/'));
    }

    public function test_setiap_daftar_punya_keadaan_memuat_gagal_dan_kosong(): void
    {
        $tanpa = array_keys(array_filter(
            $this->isiBlade(),
            fn(string $isi) => str_contains($isi, 'wmsDataTable(') && !str_contains($isi, "partials.tabel-status")
        ));

        $this->assertSame([], $tanpa);
    }

    public function test_daftar_tidak_disalin_dengan_spread_supaya_halaman_dua_terbuka(): void
    {
        $this->assertSame([], $this->pelanggar('/\.\.\.\s*(base\b|(window\.)?wmsDataTable\()/'));
    }

    public function test_tanggal_bawaan_tidak_memakai_utc(): void
    {
        $this->assertSame([], $this->pelanggar('/new Date\(\)\.toISOString\(\)/'));
    }

    public function test_tanggal_tidak_ditampilkan_mentah(): void
    {
        $this->assertSame([], $this->pelanggar('/x-text="[\w?.]*\.(tanggal\w*|tgl_\w+|cutoff_at|period_start|period_end|effective_from|effective_until)( \|\| \'-\')?"/'));
    }

    public function test_atribut_alpine_tidak_terpotong_oleh_kutip_ganda(): void
    {
        $this->assertSame([], $this->pelanggar('/x-data="\{(?:(?!\n\s*\}[^"\n]*">).)*?\[name="/s'));
    }

    public function test_tidak_ada_pemanggilan_reload_yang_tidak_ada(): void
    {
        $this->assertSame([], $this->pelanggar('/this\.reload\(\)/'));
    }

    public function test_tombol_posting_penjualan_meminta_konfirmasi(): void
    {
        $blade = $this->isiBlade();

        foreach (['surat_jalan/show.blade.php' => 'surat-jalan.post', 'faktur_penjualan/show.blade.php' => 'faktur-penjualan.post'] as $nama => $route) {
            $this->assertMatchesRegularExpression('/route\(\'' . preg_quote($route, '/') . '\'.{0,200}?@submit\.prevent="AppAlert\.confirm\(/s', $blade[$nama], $nama);
        }
    }

    public function test_pembayaran_tidak_mengirim_nomor_dan_memakai_komponen_angka(): void
    {
        $isi = $this->isiBlade()['faktur_pembelian/index.blade.php'];

        $this->assertStringNotContainsString('payment_number:', $isi);
        $this->assertStringNotContainsString('paymentNumber', $isi);
        preg_match_all('/<input type="number"[^>]*x-model\.number="payment\.\w+"[^>]*>/', $isi, $kolom);
        $this->assertCount(5, $kolom[0]);

        foreach ($kolom[0] as $input) {
            $this->assertStringContainsString('data-money-input', $input);
        }
    }

    public function test_tombol_aksi_jurnal_dibuat_dengan_komponen_berlabel(): void
    {
        $isi = $this->isiBlade()['jurnal/index.blade.php'];

        $this->assertStringContainsString('<x-aksi-baris', $isi);

        foreach (['Posting', 'Setujui & posting', 'Kembalikan ke draft', 'Lihat', 'Ubah', 'Hapus draft', 'Balik jurnal'] as $label) {
            $this->assertStringContainsString("'label' => '{$label}'", $isi);
        }
    }

    public function test_halaman_dengan_komponen_aksi_dapat_dirender(): void
    {
        $admin = User::factory()->create(['type' => User::ROLE_SUPER_ADMIN]);

        foreach (['jurnal.index', 'pembelian.index', 'faktur-pembelian.index'] as $route) {
            $this->actingAs($admin)->get(route($route))->assertOk()
                ->assertSee('Lainnya')->assertDontSee('<x-aksi-baris', false);
        }
    }

    public function test_rincian_rekonsiliasi_piutang_transit_dan_wip_punya_kolomnya_sendiri(): void
    {
        $admin = User::factory()->create(['type' => User::ROLE_SUPER_ADMIN]);

        foreach (['ar' => 'Sisa tagihan', 'transit' => 'Nilai dalam perjalanan', 'wip' => 'Saldo WIP'] as $check => $judul) {
            $this->actingAs($admin)->get(route('reconciliation.show', $check))->assertOk()
                ->assertSee($judul)->assertDontSee('<th>Invoice</th>', false);
        }
    }

    public function test_tombol_po_mengikuti_izin_per_baris(): void
    {
        $isi = $this->isiBlade()['pembelian/index.blade.php'];

        $this->assertStringContainsString("'tampil' => 'row.can_update && row.kunci == 0'", $isi);
        $this->assertStringContainsString("'tampil' => 'row.can_delete'", $isi);
    }

    public function test_pilihan_segmented_memakai_satu_komponen(): void
    {
        $this->assertSame([], $this->pelanggar('/tabs-boxed/'));
        $this->assertSame([], $this->pelanggar('/(?:x-[a-z]+|\s:[a-z-]+|@[a-z.]+)="wms-/'));
    }

    public function test_aksi_opname_mengikuti_izin_per_baris(): void
    {
        $isi = $this->isiBlade()['stock_opname/index.blade.php'];

        $this->assertStringContainsString('<x-aksi-baris', $isi);

        foreach (['can_submit', 'can_approve', 'can_post', 'can_update', 'can_reject', 'can_delete'] as $izin) {
            $this->assertStringContainsString("'tampil' => 'row.{$izin}'", $isi);
        }
    }

    public function test_tombol_di_tabel_tidak_dipaksa_tinggi(): void
    {
        $this->assertStringNotContainsString('h-11', $this->isiBlade()['partials/tombol-aksi.blade.php']);
    }

    public function test_tombol_di_dalam_tabel_memakai_ikon_berlabel(): void
    {
        $pelanggar = [];

        foreach ($this->isiBlade() as $nama => $isi) {
            if (str_starts_with($nama, 'reports/') || str_contains($nama, 'pdf')) {
                continue;
            }

            preg_match_all('/<td\b.*?<\/td>/s', $isi, $sel);

            foreach ($sel[0] as $td) {
                preg_match_all('/<(a|button)\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>(.*?)<\/\1>/s', $td, $tombol, PREG_SET_ORDER);

                foreach ($tombol as $t) {
                    if (preg_match('/class="[^"]*\bbtn\b/', $t[2]) !== 1 || str_contains($t[3], 'Coba lagi')) {
                        continue;
                    }

                    if (!str_contains($t[2], 'wms-ikon') || !str_contains($t[2], 'data-tip=') || !str_contains($t[2], 'aria-label=')) {
                        $pelanggar[] = $nama;
                    }
                }
            }
        }

        $this->assertSame([], array_values(array_unique($pelanggar)));
    }

    public function test_unduhan_pdf_dan_excel_selalu_berkelompok(): void
    {
        $pelanggar = array_keys(array_filter(
            $this->isiBlade(),
            fn(string $isi, string $nama) => !str_starts_with($nama, 'reports/')
                && str_contains($isi, 'fa-file-pdf') && str_contains($isi, 'fa-file-excel')
                && !str_contains($isi, 'class="wms-ekspor"'),
            ARRAY_FILTER_USE_BOTH
        ));

        $this->assertSame([], $pelanggar);
    }

    public function test_form_gate_pass_hanya_untuk_petugas_gudang(): void
    {
        foreach ([User::ROLE_PURCHASING, User::ROLE_ACCOUNTING] as $peran) {
            $this->actingAs(User::factory()->create(['type' => $peran]))->get(route('pengeluaran-barang.index'))->assertOk()
                ->assertDontSee('action="' . route('pengeluaran-barang.store') . '"', false)
                ->assertDontSee('action="' . route('barang-titipan.store') . '"', false);
        }

        $this->actingAs(User::factory()->create(['type' => User::ROLE_WAREHOUSE]))->get(route('pengeluaran-barang.index'))->assertOk()
            ->assertSee('action="' . route('pengeluaran-barang.store') . '"', false);
    }

    public function test_tombol_posting_dan_hapus_hanya_untuk_draft_juga_bagi_super_admin(): void
    {
        $admin = User::factory()->create(['type' => User::ROLE_SUPER_ADMIN]);
        $surat = \App\Models\SuratJalan::where('status', 'POSTED')->first();
        $faktur = \App\Models\FakturPenjualan::where('status', '!=', 'DRAFT')->first();

        $this->assertNotNull($surat);
        $this->assertNotNull($faktur);

        $this->actingAs($admin)->get(route('surat-jalan.show', $surat))->assertOk()->assertDontSee('Posting Surat Jalan');
        $this->actingAs($admin)->get(route('faktur-penjualan.show', $faktur))->assertOk()
            ->assertDontSee('Posting Faktur')->assertDontSee('Hapus Draft');
    }

    public function test_animasi_modal_mati_saat_gerak_dikurangi(): void
    {
        $css = file_get_contents($this->akar('css/app.css'));

        $this->assertMatchesRegularExpression('/prefers-reduced-motion: no-preference\)\s*\{\s*dialog\.modal\[open\]/', $css);
        $this->assertMatchesRegularExpression('/prefers-reduced-motion: reduce\)\s*\{\s*\.modal,\s*\.modal::backdrop/', $css);
    }

    public function test_setiap_tabel_bersumber_server_punya_tombol_halaman(): void
    {
        $tanpa = [];
        foreach (\Illuminate\Support\Facades\File::allFiles($this->akar('views')) as $berkas) {
            $isi = file_get_contents($berkas->getPathname());
            if (str_contains($isi, 'wmsDataTable(') && !str_contains($isi, 'goToPage(currentPage + 1)')) {
                $tanpa[] = $berkas->getRelativePathname();
            }
        }

        $this->assertSame([], $tanpa);
    }
}
