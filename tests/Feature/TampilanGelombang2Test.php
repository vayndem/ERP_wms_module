<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class TampilanGelombang2Test extends TestCase
{
    public function test_rp_dan_angka_tidak_bisa_terpisah_baris(): void
    {
        $terpisah = [];
        foreach (File::allFiles(resource_path('views')) as $berkas) {
            if (str_contains(strtolower($berkas->getRelativePathname()), 'pdf') || str_contains($berkas->getRelativePathname(), 'export')) {
                continue;
            }
            if (preg_match('/Rp (?=\{\{|\'|\$\{)/', file_get_contents($berkas->getPathname()))) {
                $terpisah[] = $berkas->getRelativePathname();
            }
        }

        $this->assertSame([], $terpisah);
        $this->assertStringContainsString("'Rp\\u00a0'", file_get_contents(resource_path('js/format.js')));
    }

    public function test_baris_lama_dikosongkan_saat_tabel_memuat(): void
    {
        $this->assertMatchesRegularExpression(
            '/this\.loading = true;\s+this\.error = null;\s+this\.rows = \[\];/',
            file_get_contents(resource_path('js/data-table.js'))
        );
    }

    public function test_server_error_mentah_diganti_pesan_yang_bisa_dipahami(): void
    {
        $this->assertStringContainsString("message === 'Server Error'", file_get_contents(resource_path('js/alert.js')));
    }

    public function test_retur_pembelian_mengirim_sumber_stok_tiap_baris(): void
    {
        $form = file_get_contents(resource_path('views/retur_pembelian/create.blade.php'));

        $this->assertStringContainsString('layer_id: item.layer_id', $form);
        $this->assertStringContainsString("item.kondisi === 'DITOLAK_QC'", $form);
    }

    public function test_terima_transfer_mengirim_jumlah_diterima_tiap_baris(): void
    {
        $halaman = file_get_contents(resource_path('views/transfer_gudangs/show.blade.php'));

        $this->assertStringContainsString('name="received[{{ $d->id }}]"', $halaman);
        $this->assertStringContainsString('name="notes"', $halaman);
    }

    public function test_isian_form_biasa_dipulihkan_sesudah_ditolak(): void
    {
        $skrip = file_get_contents(resource_path('js/form-ui.js'));

        $this->assertStringContainsString('simpanIsian(event.target)', $skrip);
        $this->assertStringContainsString("'hidden', 'password', 'file'", $skrip);
    }

    public function test_rekonsiliasi_menampilkan_pemeriksaan_stok_gudang_dan_jurnal_tanpa_dokumen(): void
    {
        $halaman = file_get_contents(resource_path('views/accounting_reconciliation/show.blade.php'));

        $this->assertStringContainsString("['stock', 'stok_gudang']", $halaman);
        $this->assertStringContainsString("['journal', 'jurnal_dokumen']", $halaman);
        $this->assertStringContainsString("'jurnal_dokumen' => 'Jurnal tanpa dokumen sumber'", $halaman);
    }
}
