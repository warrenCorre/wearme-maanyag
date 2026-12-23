<?php

namespace App\Services\Assistant;

use App\Services\ReportPdf;
use Symfony\Component\HttpFoundation\Response;

class AssistantReportPdfRenderer
{
    public function __construct(private ReportPdf $pdf) {}

    /** @param array{date: string, sections: list<array<string, mixed>>} $report */
    public function render(AssistantReportSpec $spec, array $report): Response
    {
        $sections = [];

        foreach ($report['sections'] as $section) {
            if ($section['type'] === 'metrics') {
                $section['metrics'] = array_map(fn (array $metric): array => [
                    'label' => $metric['label'],
                    'value' => $this->display($metric['value'], $metric['format']),
                ], $section['metrics']);
            } elseif ($section['type'] === 'table') {
                $section['rows'] = array_map(fn (array $row): array => array_map(
                    fn (mixed $value, int $index): string => $this->display($value, $section['columns'][$index]['format']),
                    $row, array_keys($row),
                ), $section['rows']);
            }

            $sections[] = $section;
        }

        return $this->pdf->make('reports.exports.assistant-report', [
            'date' => $report['date'], 'sections' => $sections, 'generatedAt' => now('Asia/Manila'),
        ])->stream('maanyag-report-'.$report['date'].'.'.$spec->format);
    }

    private function display(mixed $value, string $format): string
    {
        return match ($format) {
            'count' => number_format((int) $value),
            'currency' => '₱'.number_format((float) $value, 2),
            'date' => $value === null ? 'Not recorded' : (string) $value,
            default => (string) $value,
        };
    }
}
