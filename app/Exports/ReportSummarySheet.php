<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCharts;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Chart\Axis;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\ChartColor;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\GridLines;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** The first sheet: the main figures, the main points, Maanyag's notes, the charts and links to the other sheets. */
class ReportSummarySheet extends DefaultValueBinder implements FromArray, WithCharts, WithColumnWidths, WithCustomValueBinder, WithStrictNullComparison, WithStyles, WithTitle
{
    use BrandedSheet;

    private const LAST_COLUMN = 'H';

    private const CHART_ROWS = 14;

    /** How much fits on one printed page of this width, in points. */
    private const PAGE_HEIGHT = 930;

    /** @var list<array{kind: string, text: string, sheet?: string}> What stands in each row, from the first row down. */
    private array $lines = [];

    /** @var array<int, int> The first row of each chart. */
    private array $chartRows = [];

    /**
     * @param  array<string, mixed>  $report
     * @param  list<array{string, mixed, string}>  $cards
     * @param  list<string>  $points
     * @param  list<array{title: string, labels: list<string>, values: list<float|int>, money: bool}>  $charts
     */
    public function __construct(private array $report, private array $cards, array $points, private array $charts)
    {
        $this->add('band', $report['title']);
        $this->add('band', 'Wear Me Maanyag  ·  Made on '.now('Asia/Manila')->format('M j, Y g:i A'));
        $this->add('space');

        if ($cards !== []) {
            $this->add('card-label');
            $this->add('card-value');
            $this->add('space');
        }

        if (($report['notice'] ?? null) !== null) {
            $this->add('small', $report['notice']);
            $this->add('space');
        }

        $this->list('Main points', $points, '•  ');
        $notes = $report['notes'] ?? null;

        if ($notes !== null) {
            $this->list("Maanyag's notes", $notes['items'], null, 'Written by AI from the figures in this file on '.$notes['written'].'. Use your own judgement before acting on them.');
        }

        foreach ($charts as $index => $chart) {
            $this->add('heading', $chart['title']);
            $this->chartRows[$index] = count($this->lines) + 1;

            for ($row = 0; $row < self::CHART_ROWS; $row++) {
                $this->add('chart');
            }

            $this->add('space');
        }

        $this->add('heading', 'In this file');

        foreach ($report['sections'] as $section) {
            $this->add('link', $section['title'], $section['title']);
        }
    }

    /** @return list<list<mixed>> */
    public function array(): array
    {
        return array_map(fn (array $line): array => match ($line['kind']) {
            'card-label' => $this->cardRow(0),
            'card-value' => $this->cardRow(1),
            default => [$line['text']],
        }, $this->lines);
    }

    public function title(): string
    {
        return 'Summary';
    }

    /** @return array<string, int> */
    public function columnWidths(): array
    {
        return array_fill_keys(range('A', self::LAST_COLUMN), 16);
    }

    /** @return array<int, array<string, mixed>> */
    public function styles(Worksheet $sheet): array
    {
        $this->brandPage($sheet);
        $this->band($sheet, self::LAST_COLUMN);
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_PORTRAIT);
        $used = 60;

        foreach ($this->lines as $index => ['kind' => $kind, 'text' => $text]) {
            $row = $index + 1;
            $range = 'A'.$row.':'.self::LAST_COLUMN.$row;
            $style = $sheet->getStyle($range);
            $height = null;

            if (str_starts_with($kind, 'card-')) {
                $this->styleCards($sheet, $row, $kind === 'card-value');
                $used += 28;

                continue;
            }

            if ($kind !== 'chart') {
                $sheet->mergeCells($range);
            }

            switch ($kind) {
                case 'space':
                    $height = 10;
                    break;
                case 'heading':
                    $style->applyFromArray(['font' => ['bold' => true, 'size' => 12, 'color' => ['rgb' => 'A81F52']], 'alignment' => ['vertical' => 'center', 'indent' => 1], 'borders' => ['bottom' => ['borderStyle' => 'thin', 'color' => ['rgb' => 'FCCFDF']]]]);
                    $height = 24;
                    break;
                case 'point':
                case 'note':
                    $style->applyFromArray(['alignment' => ['wrapText' => true, 'vertical' => 'center', 'indent' => 1], ...($kind === 'note' ? ['fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'FFF6F9']]] : [])]);
                    $height = 4 + 16 * max(1, (int) ceil(mb_strlen($text) / 118));
                    break;
                case 'small':
                    $style->applyFromArray(['font' => ['size' => 9, 'italic' => true, 'color' => ['rgb' => '7B6674']], 'alignment' => ['wrapText' => true, 'vertical' => 'center', 'indent' => 1]]);
                    $height = 4 + 14 * max(1, (int) ceil(mb_strlen($text) / 135));
                    break;
                case 'chart':
                    $height = 18;
                    break;
                case 'link':
                    $sheet->getCell('A'.$row)->getHyperlink()->setUrl("sheet://'".str_replace("'", "''", $this->lines[$index]['sheet'])."'!A1");
                    $style->applyFromArray(['font' => ['underline' => true, 'color' => ['rgb' => 'CC2A64']], 'alignment' => ['vertical' => 'center', 'indent' => 1]]);
                    $height = 19;
                    break;
            }

            if ($height !== null && $row > 2) {
                $sheet->getRowDimension($row)->setRowHeight($height);
            }

            // On paper a chart moves to the next page as a whole.
            if ($kind === 'heading' && ($this->lines[$index + 1]['kind'] ?? null) === 'chart' && $used + 24 + self::CHART_ROWS * 18 > self::PAGE_HEIGHT) {
                $sheet->setBreak('A'.($row - 1), Worksheet::BREAK_ROW);
                $used = 0;
            }

            $used += $height ?? 0;
        }

        return [];
    }

    /** @return list<Chart> */
    public function charts(): array
    {
        return array_map(function (array $chart, int $index): Chart {
            $count = count($chart['labels']);
            $range = ReportChartDataSheet::range($index, $count);
            $format = $chart['money'] ? '"₱"#,##0' : '#,##0';
            $highest = max($chart['values']);
            $values = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, $range['values'], $format, $count, $chart['values']);
            $values->setFillColor(array_map(fn (float|int $value): string => $value == $highest || ! $chart['money'] ? 'CC2A64' : 'F08AAC', $chart['values']));

            $series = new DataSeries(
                DataSeries::TYPE_BARCHART, DataSeries::GROUPING_CLUSTERED, [0],
                [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $range['heading'], null, 1)],
                [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $range['labels'], null, $count, $chart['labels'])],
                [$values],
                $chart['money'] ? DataSeries::DIRECTION_COL : DataSeries::DIRECTION_BAR,
            );

            $grid = new GridLines;
            $grid->setLineColorProperties('F6E2EA', null, ChartColor::EXCEL_COLOR_TYPE_RGB);
            $amounts = new Axis;
            $amounts->setAxisNumberProperties($format);
            $amounts->setMajorGridlines($grid);
            $drawn = new Chart('chart-'.($index + 1), null, null, new PlotArea(null, [$series]), yAxis: $amounts);
            $drawn->setNoBorder(true)->setRoundedCorners(false)->setAutoTitleDeleted(true)->setPlotVisibleOnly(false);
            $drawn->setTopLeftPosition('A'.$this->chartRows[$index], 6, 4);
            $drawn->setBottomRightPosition('I'.($this->chartRows[$index] + self::CHART_ROWS), -6, -2);

            return $drawn;
        }, $this->charts, array_keys($this->charts));
    }

    private function add(string $kind, string $text = '', ?string $sheet = null): void
    {
        $this->lines[] = ['kind' => $kind, 'text' => $text, ...($sheet === null ? [] : ['sheet' => $sheet])];
    }

    /** @param list<string> $items */
    private function list(string $heading, array $items, ?string $mark, ?string $below = null): void
    {
        if ($items === []) {
            return;
        }

        $this->add('heading', $heading);

        foreach ($items as $index => $item) {
            $this->add($mark === null ? 'note' : 'point', ($mark ?? ($index + 1).'.  ').$item);
        }

        if ($below !== null) {
            $this->add('small', $below);
        }

        $this->add('space');
    }

    /** @return list<mixed> Each card is two columns wide. */
    private function cardRow(int $part): array
    {
        return array_merge(...array_map(fn (array $card): array => [$card[$part], null], $this->cards));
    }

    private function styleCards(Worksheet $sheet, int $row, bool $isValue): void
    {
        $white = ['borderStyle' => 'thick', 'color' => ['rgb' => 'FFFFFF']];
        $sheet->getRowDimension($row)->setRowHeight($isValue ? 32 : 24);

        foreach ($this->cards as $index => [, , $format]) {
            $first = Coordinate::stringFromColumnIndex($index * 2 + 1).$row;
            $last = Coordinate::stringFromColumnIndex($index * 2 + 2).$row;
            $sheet->mergeCells($first.':'.$last);
            $sheet->getStyle($first.':'.$last)->applyFromArray([
                'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'FFF6F9']],
                'alignment' => ['horizontal' => 'left', 'vertical' => $isValue ? 'top' : 'bottom', 'indent' => 1],
                'font' => $isValue ? ['bold' => true, 'size' => 16, 'color' => ['rgb' => 'A81F52']] : ['bold' => true, 'size' => 9, 'color' => ['rgb' => '7B6674']],
                'borders' => ['left' => $white, 'right' => $white, ...($isValue ? [] : ['top' => ['borderStyle' => 'medium', 'color' => ['rgb' => 'CC2A64']]])],
            ]);

            if ($isValue && isset(self::NUMBER_FORMATS[$format])) {
                $sheet->getStyle($first)->getNumberFormat()->setFormatCode(self::NUMBER_FORMATS[$format]);
            }
        }
    }
}
