<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** One part of a report as a table that can be sorted and filtered. */
class ReportSheet extends DefaultValueBinder implements FromArray, WithColumnWidths, WithCustomValueBinder, WithStrictNullComparison, WithStyles, WithTitle
{
    use BrandedSheet;

    private const HEADING_ROW = 5;

    /** The title and the note need this much room even when the table is narrow. */
    private const MIN_COLUMNS = 6;

    private const STATUS_COLOURS = ['Out of stock' => ['B91C1C', 'FEE2E2'], 'Low stock' => ['92400E', 'FEF3C7'], 'Available' => ['065F46', 'D1FAE5']];

    /** @param array<string, mixed> $section */
    public function __construct(private string $reportTitle, private array $section) {}

    /** @return list<list<mixed>> */
    public function array(): array
    {
        return [
            [$this->section['title']], ['Wear Me Maanyag  ·  '.$this->reportTitle], [$this->section['scope']], [''], $this->section['columns'],
            ...($this->section['rows'] === [] ? [[$this->section['empty']]] : array_map(
                fn (array $row): array => array_map(fn (array $cell): mixed => $this->cellValue(...$cell), $row), $this->rows(),
            )),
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
            $widths[Coordinate::stringFromColumnIndex($column)] = isset($this->section['widths']) && $column <= count($this->section['widths']) ? $this->section['widths'][$column - 1] + 4 : match (true) {
                $column === 1 => 32,
                ($this->section['columns'][$column - 1] ?? null) === 'Category' => 22,
                default => 17,
            };
        }

        return $widths;
    }

    /** @return array<int, array<string, mixed>> */
    public function styles(Worksheet $sheet): array
    {
        $this->brandPage($sheet);
        $end = Coordinate::stringFromColumnIndex($this->lastColumn());
        $tableEnd = Coordinate::stringFromColumnIndex(count($this->section['columns']));
        $rows = $this->rows();
        $first = self::HEADING_ROW + 1;
        $lastRow = self::HEADING_ROW + max(1, count($rows));
        $hasTotal = $rows !== [] && isset($this->section['total']);
        $table = 'A'.self::HEADING_ROW.':'.$tableEnd;

        $this->band($sheet, $end);

        foreach ([1, 2, 3, ...($rows === [] ? [$first] : [])] as $row) {
            $sheet->mergeCells('A'.$row.':'.$end.$row);
        }

        $sheet->getStyle('A3')->applyFromArray(['font' => ['size' => 9, 'color' => ['rgb' => '7B6674']], 'alignment' => ['wrapText' => true, 'vertical' => 'center', 'indent' => 1]]);
        $sheet->getRowDimension(3)->setRowHeight(32);
        $sheet->getRowDimension(4)->setRowHeight(6);
        $sheet->getRowDimension(self::HEADING_ROW)->setRowHeight(26);

        $line = ['borderStyle' => 'thin', 'color' => ['rgb' => 'F6E2EA']];
        $sheet->getStyle($table.$lastRow)->applyFromArray(['alignment' => ['vertical' => 'center', 'indent' => 1], 'borders' => ['horizontal' => $line, 'bottom' => $line]]);
        $sheet->getStyle($table.self::HEADING_ROW)->applyFromArray(['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'CC2A64']]]);
        $this->formatCells($sheet, $rows, $first, $lastRow);

        if ($rows === []) {
            $sheet->getStyle('A'.$first)->getFont()->getColor()->setRGB('7B6674');
        }

        // A section that sets its own widths has long texts, such as addresses, that continue on a second line.
        if ($rows !== [] && isset($this->section['widths'])) {
            $sheet->getStyle('A'.$first.':'.$tableEnd.$lastRow)->getAlignment()->setWrapText(true);
        }

        $this->setRowHeights($sheet, $rows, $first);

        $lastData = $hasTotal ? $lastRow - 1 : $lastRow;

        if ($rows !== [] && $lastData >= $first) {
            // A rule instead of painted rows, so the stripes stay even after sorting.
            $stripe = (new Conditional)->setConditionType(Conditional::CONDITION_EXPRESSION)->addCondition('MOD(ROW(),2)=1');
            $stripe->getStyle()->getFill()->setFillType('solid')->getEndColor()->setRGB('FFF6F9');
            $hasStatus = end($rows[0])[1] === 'status';
            $sheet->getStyle('A'.$first.':'.($hasStatus ? Coordinate::stringFromColumnIndex(count($this->section['columns']) - 1) : $tableEnd).$lastData)->setConditionalStyles([$stripe]);
            $sheet->setAutoFilter($table.$lastData);
        }

        if ($hasTotal) {
            $sheet->getStyle('A'.$lastRow.':'.$tableEnd.$lastRow)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'A81F52']], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'FFE7EF']],
                'borders' => ['top' => ['borderStyle' => 'medium', 'color' => ['rgb' => 'CC2A64']]],
            ]);
        }

        $sheet->freezePane('A'.$first);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(self::HEADING_ROW, self::HEADING_ROW);

        return [];
    }

    /** @param list<list<array{mixed, string}>> $rows */
    private function formatCells(Worksheet $sheet, array $rows, int $first, int $lastRow): void
    {
        foreach ($rows[0] ?? [] as $column => [, $usual]) {
            $letter = Coordinate::stringFromColumnIndex($column + 1);
            $isNumber = ! in_array($usual, ['text', 'status', 'date', 'datetime'], true) || str_ends_with($this->section['columns'][$column], '%');

            // The whole column at once; only cells that differ get their own style, which keeps long lists quick.
            if (isset(self::NUMBER_FORMATS[$usual])) {
                $sheet->getStyle($letter.$first.':'.$letter.$lastRow)->getNumberFormat()->setFormatCode(self::NUMBER_FORMATS[$usual]);
            }

            $sheet->getStyle($letter.$first.':'.$letter.$lastRow)->getAlignment()->setHorizontal($isNumber ? 'right' : 'left');
            $sheet->getStyle($letter.self::HEADING_ROW)->getAlignment()->setHorizontal($isNumber ? 'right' : 'left')->setIndent($isNumber ? 2 : 1)->setWrapText(true);

            foreach ($rows as $index => $row) {
                [$value, $format] = $row[$column];
                $cell = $letter.($first + $index);

                if ($format !== $usual && isset(self::NUMBER_FORMATS[$format])) {
                    $sheet->getStyle($cell)->getNumberFormat()->setFormatCode(self::NUMBER_FORMATS[$format]);
                }

                if (str_ends_with($format, '_change') && $value != 0) {
                    $sheet->getStyle($cell)->getFont()->getColor()->setRGB($value > 0 ? '047857' : 'B91C1C');
                } elseif ($format === 'status' && isset(self::STATUS_COLOURS[$value])) {
                    [$ink, $fill] = self::STATUS_COLOURS[$value];
                    $sheet->getStyle($cell)->applyFromArray(['font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => $ink]], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => $fill]], 'alignment' => ['horizontal' => 'center', 'indent' => 0]]);
                }
            }
        }
    }

    /** @param list<list<array{mixed, string}>> $rows */
    private function setRowHeights(Worksheet $sheet, array $rows, int $first): void
    {
        foreach ($rows as $index => $row) {
            $lines = 1;

            foreach ($row as $column => [$value]) {
                $lines = max($lines, is_string($value) && isset($this->section['widths']) ? (int) ceil(mb_strlen($value) / ($this->section['widths'][$column] + 3)) : 1);
            }

            $sheet->getRowDimension($first + $index)->setRowHeight(6 + 15 * $lines);
        }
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
