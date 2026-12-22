<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** One sheet per part of the report Maanyag prepared, after a first sheet with the main points of a longer report. */
class AssistantReportExport implements Export, WithMultipleSheets
{
    /** @param array{title: string, period: string|null, compared_with: string|null, filter: string|null, points: list<string>, notes?: array{items: list<string>, written: string}|null, sections: list<array<string, mixed>>} $report */
    public function __construct(private array $report) {}

    /** @return list<AssistantReportSheet> */
    public function sheets(): array
    {
        $sheets = array_map(fn (array $section): AssistantReportSheet => new AssistantReportSheet($this->report['title'], $section), $this->report['sections']);
        $notes = $this->report['notes'] ?? null;

        if ($notes !== null) {
            array_unshift($sheets, $this->textSheet('Notes by Maanyag', 'Written by AI from the figures in this file on '.$notes['written'].'. Use your own judgement before acting on them.', $notes['items']));
        }

        if (count($this->report['sections']) > 1 && $this->report['points'] !== []) {
            array_unshift($sheets, $this->textSheet('Main points', 'Read from the other sheets of this file.', $this->report['points']));
        }

        return $sheets;
    }

    /** @param list<string> $lines */
    private function textSheet(string $title, string $scope, array $lines): AssistantReportSheet
    {
        return new AssistantReportSheet($this->report['title'], [
            'title' => $title, 'scope' => $scope, 'columns' => [$title], 'rows' => array_map(fn (string $line): array => [[$line, 'text']], $lines), 'empty' => '',
        ]);
    }
}
