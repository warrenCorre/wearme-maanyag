<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Any report as an Excel file: a Summary first when there is something to sum up, then one sheet for each part.
 *
 * @phpstan-type Report array{title: string, period: string|null, compared_with: string|null, filter: string|null, points: list<string>, notice?: string|null, cards?: list<array{string, mixed, string}>, notes?: array{items: list<string>, written: string}|null, sections: list<array<string, mixed>>}
 */
class ReportWorkbook implements Export, WithMultipleSheets
{
    /** @param Report $report */
    public function __construct(private array $report) {}

    /** @return list<ReportSummarySheet|ReportSheet|ReportChartDataSheet> */
    public function sheets(): array
    {
        $charts = $this->charts();
        $cards = $this->report['cards'] ?? self::salesCards($this->report);
        $points = count($this->report['sections']) > 1 ? $this->report['points'] : [];
        $sheets = array_map(fn (array $section): ReportSheet => new ReportSheet($this->report['title'], $section), $this->report['sections']);

        if ($cards !== [] || $points !== [] || $charts !== [] || ($this->report['notes'] ?? null) !== null) {
            array_unshift($sheets, new ReportSummarySheet($this->report, $cards, $points, $charts));
        }

        return $charts === [] ? $sheets : [...$sheets, new ReportChartDataSheet($charts)];
    }

    /** @return list<array{title: string, labels: list<string>, values: list<float|int>, money: bool}> */
    private function charts(): array
    {
        $charts = [];

        foreach ($this->report['sections'] as $section) {
            if (isset($section['chart']) && count($section['chart']['labels']) > 1) {
                $isMoney = ($section['chart']['unit'] ?? 'money') === 'money';
                $labels = array_map(strval(...), $section['chart']['labels']);

                // Pieces are lying bars, which Excel draws from the bottom up.
                $charts[] = [
                    'title' => $section['chart']['title'] ?? $section['title'], 'money' => $isMoney,
                    'labels' => $isMoney ? $labels : array_reverse($labels), 'values' => $isMoney ? $section['chart']['values'] : array_reverse($section['chart']['values']),
                ];
            }
        }

        return $charts;
    }

    /**
     * @param  Report  $report
     * @return list<array{string, mixed, string}> The sales figures, unless they are a comparison, which needs its table.
     */
    public static function salesCards(array $report): array
    {
        $totals = array_values(array_filter($report['sections'], fn (array $section): bool => $section['name'] === 'sales_totals'))[0] ?? null;

        if ($totals === null || $report['compared_with'] !== null) {
            return [];
        }

        return array_map(fn (array $row): array => [$row[0][0], $row[1][0], $row[1][1]], $totals['rows']);
    }
}
