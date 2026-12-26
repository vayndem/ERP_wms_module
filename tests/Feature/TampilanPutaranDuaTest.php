<?php

namespace Tests\Feature;

use Tests\TestCase;

class TampilanPutaranDuaTest extends TestCase
{
    private function sumber(string $berkas): string
    {
        return str_replace("\r\n", "\n", file_get_contents(resource_path($berkas)));
    }

    public function test_tabel_detail_menumpuk_di_layar_sempit(): void
    {
        foreach (['views/faktur_penjualan/show.blade.php', 'views/surat_jalan/show.blade.php', 'views/retur_pembelian/create.blade.php', 'views/stock_opname/index.blade.php'] as $berkas) {
            $this->assertStringContainsString('tabel-tumpuk', $this->sumber($berkas), $berkas);
        }
        $this->assertStringContainsString('.table.kartu > * > tr > [data-label]::before', $this->sumber('css/app.css'));
    }

    public function test_isian_uang_penjualan_berformat(): void
    {
        $this->assertSame(2, substr_count($this->sumber('views/faktur_penjualan/show.blade.php'), 'data-money-input'));
        $this->assertStringNotContainsString('name="ppnbm"', $this->sumber('views/surat_jalan/show.blade.php'));
    }

    public function test_dialog_mengikuti_tema_dan_jumlah_transfer_diringkas(): void
    {
        $this->assertStringContainsString('window.Swal = swalDefaults;', $this->sumber('js/alert.js'));
        $this->assertStringNotContainsString('{{ $d->jumlah }}', $this->sumber('views/transfer_gudangs/show.blade.php'));
        $this->assertStringNotContainsString('sebelum penerimaan barang ditagih', $this->sumber('views/retur_pembelian/index.blade.php'));
    }

    public function test_pesan_tampil_di_dalam_modal_yang_terbuka(): void
    {
        $sumber = $this->sumber('js/alert.js');
        $this->assertStringContainsString("querySelectorAll('dialog:modal')", $sumber);
        $this->assertStringContainsString('window.Swal = swalDefaults;', $sumber);
        $this->assertStringContainsString('document.body.append(wadah);', $sumber);
    }
}
