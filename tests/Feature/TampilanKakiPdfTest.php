<?php

namespace Tests\Feature;

use Tests\TestCase;

class TampilanKakiPdfTest extends TestCase
{
    public function test_total_data_hanya_menghitung_baris_data(): void
    {
        $html = view('reports.table-pdf', [
            'title' => 'Uji',
            'columns' => [['key' => 'bahan', 'label' => 'Bahan']],
            'rows' => collect([
                ['bahan' => 'Kertas'],
                ['bahan' => 'Tinta'],
                ['bahan' => 'TOTAL', 'ringkasan' => true],
            ]),
            'search' => '',
            'filters' => collect(),
            'generatedAt' => now(),
        ])->render();

        $this->assertStringContainsString('Total data: 2', $html);
        $this->assertStringContainsString('TOTAL', $html);
        $this->assertStringNotContainsString('<td>3</td>', $html);
    }
}
