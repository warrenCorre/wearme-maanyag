<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AssistantReportSheet extends DefaultValueBinder implements FromArray, WithColumnWidths, WithCustomValueBinder, WithStrictNullComparison, WithStyles, WithTitle
{
    private const NUMBER_FORMATS = [
        'money' => '"₱"#,##0.00', 'count' => '#,##0', 'percent' => '0"%"',
        'money_change' => '+"₱"#,##0.00;-"₱"#,##0.00;"₱"0.00', 'count_change' => '+#,##0;-#,##0;0', 'percent_change' => '+0"%";-0"%";0"%"',
    ];

    private const HEADING_ROW = 5;

    /** The title and the note need this much room even when the table is narrow. */
    private const MIN_COLUMNS = 6;

    /** @param array<string, mixed> $section */
    public function __construct(private string $reportTitle, private array $section) {}

    /** @return list<list<mixed>> */
    public function array(): array
    {
        return [
            ['Wear Me Maanyag'], [$this->reportTitle], [$this->section['title'].': '.lcfirst($this->section['scope'])], [''], $this->section['columns'],
            ...($this->section['rows'] === [] ? [[$this->section['empty']]] : array_map(fn (array $row): array => array_column($row, 0), $this->rows())),
        ];
    }

    public function title(): string
    {
        return $this->section['title'];
    }

    /** @return array<string, int> */
    public function columnWidths(): array
    {
        $widths = [];

        for ($column = 1; $column <= $this->lastColumn(); $column++) {
            $widths[Coordinate::stringFromColumnIndex($column)] = match (true) {
                $column === 1 => 32,
                ($this->section['columns'][$column - 1] ?? null) === 'Category' => 22,
                default => 17,
            };
        }

        return $widths;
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
        $end = Coordinate::stringFromColumnIndex($this->lastColumn());
        $isText = count($this->section['columns']) === 1;
        $tableEnd = $isText ? $end : Coordinate::stringFromColumnIndex(count($this->section['columns']));
        $rows = $this->rows();
        $lastRow = self::HEADING_ROW + max(1, count($rows));
        $hasTotal = $rows !== [] && isset($this->section['total']);

        foreach ($rows as $index => $row) {
            foreach ($row as $column => [$value, $format]) {
                $style = $sheet->getStyle(Coordinate::stringFromColumnIndex($column + 1).(self::HEADING_ROW + 1 + $index));

                if (isset(self::NUMBER_FORMATS[$format])) {
                    $style->getNumberFormat()->setFormatCode(self::NUMBER_FORMATS[$format]);
                }

                if (str_ends_with($format, '_change') && $value != 0) {
                    $style->getFont()->getColor()->setRGB($value > 0 ? '047857' : 'B91C1C');
                }
            }
        }

        // Number headings sit over their numbers, on the right.
        foreach ($rows[0] ?? [] as $column => [, $format]) {
            if ($format !== 'text' || str_ends_with($this->section['columns'][$column], '%')) {
                $sheet->getStyle(Coordinate::stringFromColumnIndex($column + 1).self::HEADING_ROW.':'.Coordinate::stringFromColumnIndex($column + 1).$lastRow)->getAlignment()->setHorizontal('right');
            }
        }

        // Long texts run over the whole width instead of being cut off by the first column.
        foreach ([1, 2, 3, ...($isText || $rows === [] ? range(self::HEADING_ROW + 1, $lastRow) : [])] as $row) {
            $sheet->mergeCells('A'.$row.':'.$end.$row);
        }

        $sheet->getStyle('A3')->getAlignment()->setWrapText(true)->setVertical('top');
        $sheet->getRowDimension(3)->setRowHeight(32);
        $sheet->getRowDimension(self::HEADING_ROW)->setRowHeight(20);
        $sheet->getStyle('A'.self::HEADING_ROW.':'.$tableEnd.$lastRow)->applyFromArray([
            'borders' => ['horizontal' => ['borderStyle' => 'thin', 'color' => ['rgb' => 'F6E2EA']], 'bottom' => ['borderStyle' => 'thin', 'color' => ['rgb' => 'F6E2EA']]],
            'alignment' => ['vertical' => 'center'],
        ]);
        $sheet->getStyle('A'.self::HEADING_ROW.':'.$tableEnd.self::HEADING_ROW)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '6B1A3A']], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'FFE7EF']],
        ]);

        if ($hasTotal) {
            $sheet->getStyle('A'.$lastRow.':'.$tableEnd.$lastRow)->applyFromArray([
                'font' => ['bold' => true], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'FFF6F9']],
                'borders' => ['top' => ['borderStyle' => 'medium', 'color' => ['rgb' => 'CC2A64']]],
            ]);
        }

        $sheet->freezePane('A'.(self::HEADING_ROW + 1));
        $sheet->setShowGridlines(false);
        $sheet->getTabColor()->setRGB('CC2A64');
        $sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4)->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd(self::HEADING_ROW, self::HEADING_ROW);

        return [
            1 => ['font' => ['bold' => true, 'size' => 11, 'color' => ['rgb' => 'CC2A64']]],
            2 => ['font' => ['bold' => true, 'size' => 15, 'color' => ['rgb' => '24151D']]],
            3 => ['font' => ['size' => 10, 'color' => ['rgb' => '7B6674']]],
        ];
    }

    /** @return list<list<array{mixed, string}>> The rows and, when there is one, the total. */
    private function rows(): array
    {
        return [...$this->section['rows'], ...($this->section['rows'] !== [] && isset($this->section['total']) ? [$this->section['total']] : [])];
    }

    private function lastColumn(): int
    {
        return max(self::MIN_COLUMNS, count($this->section['columns']));
    }
}
