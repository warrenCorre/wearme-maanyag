<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AssistantReportSheet extends DefaultValueBinder implements FromArray, ShouldAutoSize, WithCustomValueBinder, WithStrictNullComparison, WithStyles, WithTitle
{
    private const NUMBER_FORMATS = [
        'money' => '#,##0.00', 'count' => '#,##0', 'percent' => '0"%"',
        'money_change' => '+#,##0.00;-#,##0.00;0.00', 'count_change' => '+#,##0;-#,##0;0', 'percent_change' => '+0"%";-0"%";0"%"',
    ];

    private const HEADING_ROW = 5;

    /**
     * @param  array<string, mixed>  $report
     * @param  array<string, mixed>  $section
     */
    public function __construct(private array $report, private array $section) {}

    /** @return list<list<mixed>> */
    public function array(): array
    {
        $values = fn (array $row): array => array_column($row, 0);

        return [
            ['Wear Me Maanyag'], [$this->report['title']], [$this->section['scope'].' Amounts are in PHP.'], [''], $this->section['columns'],
            ...($this->section['rows'] === [] ? [[$this->section['empty']]] : array_map($values, $this->section['rows'])),
            ...($this->section['rows'] !== [] && isset($this->section['total']) ? [$values($this->section['total'])] : []),
        ];
    }

    public function title(): string
    {
        return $this->section['title'];
    }

    /** Text stays text: a product called "=1+1" must never run as a formula. */
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    /** @return array<int, array<string, mixed>> */
    public function styles(Worksheet $sheet): array
    {
        $rows = [...$this->section['rows'], ...($this->section['rows'] !== [] && isset($this->section['total']) ? [$this->section['total']] : [])];

        foreach ($rows as $index => $row) {
            foreach ($row as $column => [, $format]) {
                if (isset(self::NUMBER_FORMATS[$format])) {
                    $sheet->getStyle(Coordinate::stringFromColumnIndex($column + 1).(self::HEADING_ROW + 1 + $index))->getNumberFormat()->setFormatCode(self::NUMBER_FORMATS[$format]);
                }
            }
        }

        // The long title and note may spill over the next columns instead of widening the first one.
        foreach ([1, 2, 3] as $row) {
            $sheet->mergeCells('A'.$row.':'.Coordinate::stringFromColumnIndex(max(6, count($this->section['columns']))).$row);
        }

        $sheet->getStyle('A3')->getAlignment()->setWrapText(true);
        $sheet->getRowDimension(3)->setRowHeight(32);
        $sheet->freezePane('A'.(self::HEADING_ROW + 1));
        $bold = ['font' => ['bold' => true, 'color' => ['rgb' => '0F172A']], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'FFE4E6']]];

        return [
            1 => ['font' => ['bold' => true, 'size' => 16, 'color' => ['rgb' => 'E11D48']]],
            2 => ['font' => ['bold' => true, 'size' => 12]],
            self::HEADING_ROW => $bold,
        ] + ($this->section['rows'] !== [] && isset($this->section['total']) ? [self::HEADING_ROW + count($rows) => $bold] : []);
    }
}
