<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** One sheet per part of the report Maanyag prepared, after a first sheet with the main points of a longer report. */
class AssistantReportExport implements Export, WithMultipleSheets
{
    /** @param array{title: string, period: string|null, compared_with: string|null, filter: string|null, points: list<string>, sections: list<array<string, mixed>>} $report */
    public function __construct(private array $report) {}

    /** @return list<AssistantReportSheet> */
    public function sheets(): array
    {
        $sheets = array_map(fn (array $section): AssistantReportSheet => new AssistantReportSheet($this->report['title'], $section), $this->report['sections']);

        if (count($sheets) < 2 || $this->report['points'] === []) {
            return $sheets;
        }

        return [new AssistantReportSheet($this->report['title'], [
            'title' => 'Main points', 'scope' => 'Read from the other sheets of this file.', 'columns' => ['Main points'],
            'rows' => array_map(fn (string $point): array => [[$point, 'text']], $this->report['points']), 'empty' => '',
        ]), ...$sheets];
    }
}
