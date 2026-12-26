<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class TampilanIsianAngkaTest extends TestCase
{
    public function test_isian_angka_selain_bilangan_bulat_selalu_berformat(): void
    {
        $bulat = ['useful_life_months', 'tahun_pajak', 'reff_id', 'termin_hari', 'extraParams.tahun', 'tambahan_umur_bulan', '[urutan]', 'target_lead_time'];
        $pelanggar = [];
        foreach (File::allFiles(resource_path('views')) as $berkas) {
            preg_match_all('/<input\b(?:"[^"]*"|\'[^\']*\'|[^>"\'])*>/', $berkas->getContents(), $cocok);
            foreach ($cocok[0] as $isian) {
                if (str_contains($isian, 'type="number"') && !str_contains($isian, 'data-money-input') && !\Illuminate\Support\Str::contains($isian, $bulat)) {
                    $pelanggar[] = $berkas->getRelativePathname() . ': ' . $isian;
                }
            }
        }

        $this->assertSame([], $pelanggar);
    }
}
