<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** One sheet per part of the report Maanyag prepared. */
class AssistantReportExport implements Export, WithMultipleSheets
{
    /** @param array{title: string, period: string|null, compared_with: string|null, filter: string|null, sections: list<array<string, mixed>>} $report */
    public function __construct(private array $report) {}

    /** @return list<AssistantReportSheet> */
    public function sheets(): array
    {
        return array_map(fn (array $section): AssistantReportSheet => new AssistantReportSheet($this->report, $section), $this->report['sections']);
    }
}
