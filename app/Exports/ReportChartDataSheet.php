<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** The numbers behind the charts, two columns for each. The sheet is hidden, because the other sheets already show them. */
class ReportChartDataSheet extends DefaultValueBinder implements FromArray, WithCustomValueBinder, WithStrictNullComparison, WithStyles, WithTitle
{
    use BrandedSheet;

    public const TITLE = 'Chart data';

    /** @param list<array{title: string, labels: list<string>, values: list<float|int>, money: bool}> $charts */
    public function __construct(private array $charts) {}

    /** @return array{labels: string, values: string, heading: string} Where one chart finds its numbers. */
    public static function range(int $chart, int $count): array
    {
        [$label, $value] = [Coordinate::stringFromColumnIndex($chart * 2 + 1), Coordinate::stringFromColumnIndex($chart * 2 + 2)];
        $sheet = "'".self::TITLE."'!";
        $last = $count + 1;

        return ['labels' => "{$sheet}\${$label}\$2:\${$label}\${$last}", 'values' => "{$sheet}\${$value}\$2:\${$value}\${$last}", 'heading' => "{$sheet}\${$value}\$1"];
    }

    /** @return list<list<mixed>> */
    public function array(): array
    {
        $rows = [[]];

        foreach ($this->charts as $chart) {
            array_push($rows[0], $chart['title'], $chart['money'] ? 'Sales' : 'Pieces');
        }

        for ($index = 0; $index < max(array_map(fn (array $chart): int => count($chart['labels']), $this->charts)); $index++) {
            $rows[] = array_merge(...array_map(fn (array $chart): array => [$chart['labels'][$index] ?? null, $chart['values'][$index] ?? null], $this->charts));
        }

        return $rows;
    }

    public function title(): string
    {
        return self::TITLE;
    }

    /** @return array<int, array<string, mixed>> */
    public function styles(Worksheet $sheet): array
    {
        $sheet->setSheetState(Worksheet::SHEETSTATE_HIDDEN);

        return [1 => ['font' => ['bold' => true]]];
    }
}
