<?php

namespace App\Exports;

use App\Exports\Concerns\TeksBukanRumus;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use App\Exports\Concerns\HasStandardHeaderStyle;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class GenericTableExport extends DefaultValueBinder implements FromCollection, WithHeadings, WithMapping, WithStyles, ShouldAutoSize, WithCustomValueBinder, WithStrictNullComparison
{
    use HasStandardHeaderStyle, TeksBukanRumus;

    public function __construct(private array $columns, private Collection $rows) {}

    public function collection(): Collection
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return array_map(fn ($column) => $column['label'], $this->columns);
    }

    public function map($row): array
    {
        return array_map(fn ($column) => data_get($row, $column['key']), $this->columns);
    }

    public function styles(Worksheet $sheet): array
    {
        $this->formatAngka($sheet);

        return $this->applyHeaderStyle($sheet);
    }

    private function formatAngka(Worksheet $sheet): void
    {
        foreach ($this->columns as $posisi => $column) {
            if (!isset($column['desimal'])) {
                continue;
            }

            $huruf = Coordinate::stringFromColumnIndex($posisi + 1);

            for ($baris = 2; $baris <= $sheet->getHighestRow(); $baris++) {
                $nilai = $sheet->getCell($huruf . $baris)->getValue();

                if (!is_int($nilai) && !is_float($nilai)) {
                    continue;
                }

                $pecahan = rtrim((string) substr(strrchr(number_format($nilai, $column['desimal'], '.', ''), '.') ?: '', 1), '0');
                $panjang = $column['desimal'] === 2 && $pecahan !== '' ? 2 : strlen($pecahan);

                $sheet->getStyle($huruf . $baris)->getNumberFormat()
                    ->setFormatCode('#,##0' . ($panjang ? '.' . str_repeat('0', $panjang) : ''));
            }
        }
    }
}
