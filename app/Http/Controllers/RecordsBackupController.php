<?php

namespace App\Http\Controllers;

use App\Exports\AssistantReportExport;
use App\Services\RecordsBackupService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

/** Gives the Owner one month of records as an Excel or PDF file. */
class RecordsBackupController extends Controller
{
    /** A longer PDF takes too much time and memory for one request, while Excel stays light. */
    private const MAX_PDF_ROWS = 1000;

    public function __invoke(Request $request, RecordsBackupService $backups): Response
    {
        $validated = $request->validate([
            'month' => ['required', 'string', Rule::in(array_keys($backups->months()))],
            'format' => ['required', Rule::in(['excel', 'pdf'])],
        ]);

        $month = CarbonImmutable::createFromFormat('!Y-m', $validated['month'], 'Asia/Manila');
        $report = $backups->report($month);
        $filename = 'records-backup-'.$validated['month'];

        if ($validated['format'] === 'excel') {
            $response = Excel::download(new AssistantReportExport($report), $filename.'.xlsx');
        } else {
            if (array_sum(array_map(fn (array $section): int => count($section['rows']), $report['sections'])) > self::MAX_PDF_ROWS) {
                throw ValidationException::withMessages(['month' => $report['period'].' has too many records for a PDF. Use Excel for this month.']);
            }

            // About 1,000 rows need more than PHP's usual 128 MB and up to half a minute on a slow server.
            $memoryLimit = ini_parse_quantity((string) ini_get('memory_limit'));

            if ($memoryLimit > 0 && $memoryLimit < ini_parse_quantity('384M')) {
                ini_set('memory_limit', '384M');
            }

            set_time_limit(90);

            $response = Pdf::loadView('reports.exports.custom-report', ['report' => $report, 'charts' => [], 'generatedAt' => CarbonImmutable::now('Asia/Manila')])
                ->setOption('isFontSubsettingEnabled', true)
                ->download($filename.'.pdf');
        }

        $backups->recordDownload($month, $request->user());
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
