<?php

namespace App\Http\Controllers;

use App\Exports\AssistantReportExport;
use App\Services\AssistantReportBuilder;
use App\Services\AssistantReportPdfRenderer;
use App\Services\AssistantReportService;
use App\Services\AssistantReportSpec;
use App\Services\AssistantSalesCalendarDate;
use App\Services\ReportChartImage;
use App\Services\ReportExportService;
use App\Services\ReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function index(Request $request, ReportService $reportService): View
    {
        $validated = $request->validate([
            'period' => ['nullable', Rule::in(['daily', 'weekly', 'monthly', 'yearly'])],
            'date' => ['nullable', 'date'],
            'adjustments_page' => ['nullable', 'integer', 'min:1'],
        ]);

        $period = $validated['period'] ?? $request->user()->preference('report_period');
        $date = CarbonImmutable::parse(
            $validated['date'] ?? CarbonImmutable::today('Asia/Manila')->toDateString(),
            'Asia/Manila',
        );

        $products = $reportService->inventoryProducts();
        $soldQuantities = $reportService->soldQuantities($period, $date);
        $topProducts = $products->sortByDesc('quantity')->take(8)->values();

        $report = $reportService->salesReport($period, $date);
        $trend = $period === 'daily' ? $reportService->trailingDaysSeries($date) : $report['chart'];

        return view('reports.index', [
            'trend' => $trend,
            'stockChart' => [
                'labels' => $topProducts->pluck('product_name')->all(),
                'stock' => $topProducts->pluck('quantity')->map(fn ($quantity) => (int) $quantity)->all(),
                'sold' => $topProducts->map(fn ($product) => $soldQuantities[$product->id] ?? 0)->all(),
            ],
            'period' => $period,
            'date' => $date->toDateString(),
            'report' => $report,
            'products' => $products,
            'soldQuantities' => $soldQuantities,
            'topSold' => $products->filter(fn ($product) => ($soldQuantities[$product->id] ?? 0) > 0)->sortByDesc(fn ($product) => $soldQuantities[$product->id])->take(5)->values(),
            'adjustments' => $reportService->paginatedInventoryAdjustments()
                ->appends(['period' => $period, 'date' => $date->toDateString()])
                ->fragment('inventory-report-panel'),
            'inventoryStats' => $reportService->inventoryStats(),
            'lowStockCount' => $reportService->lowStockCount(),
        ]);
    }

    public function exportSales(Request $request, ReportExportService $exportService): Response
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date'],
            'period' => ['nullable', Rule::in(['daily', 'weekly', 'monthly', 'yearly'])],
            'format' => ['required', Rule::in(['pdf', 'excel'])],
        ]);

        $date = CarbonImmutable::parse(
            $validated['date'] ?? CarbonImmutable::today('Asia/Manila')->toDateString(),
            'Asia/Manila',
        );

        return $exportService->salesReport($date, $validated['format'], $validated['period'] ?? null);
    }

    public function exportInventory(Request $request, ReportExportService $exportService): Response
    {
        $validated = $request->validate([
            'format' => ['required', Rule::in(['pdf', 'excel'])],
            'period' => ['nullable', Rule::in(['daily', 'weekly', 'monthly', 'yearly'])],
            'date' => ['nullable', 'date'],
        ]);

        $period = $validated['period'] ?? null;
        $date = $period === null ? null : CarbonImmutable::parse(
            $validated['date'] ?? CarbonImmutable::today('Asia/Manila')->toDateString(),
            'Asia/Manila',
        );

        return $exportService->inventoryReport($validated['format'], $period, $date);
    }

    public function assistantSalesPdf(Request $request, ReportExportService $exportService, AssistantSalesCalendarDate $salesCalendarDate): Response
    {
        $validated = $request->validate([
            'period' => ['required', Rule::in(['today', 'yesterday', 'this_week', 'last_week', 'this_month', 'last_month', 'this_year', 'last_year', 'specific_date'])],
            'date' => ['required', 'date_format:Y-m-d'],
            'owner' => ['required', 'integer'],
        ]);

        abort_unless((int) $validated['owner'] === $request->user()->id, 403);
        if ($validated['period'] === 'specific_date') {
            abort_unless($salesCalendarDate->validDate($validated['date'], now('Asia/Manila')), 422);
        }

        $reportPeriod = match ($validated['period']) {
            'today', 'yesterday', 'specific_date' => 'daily',
            'this_week', 'last_week' => 'weekly',
            'this_month', 'last_month' => 'monthly',
            'this_year', 'last_year' => 'yearly',
        };

        $response = $exportService->salesPeriodPdf(
            $reportPeriod, CarbonImmutable::parse($validated['date'], 'Asia/Manila'),
        );

        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function assistantStorePdf(Request $request, ReportExportService $exportService): Response
    {
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'owner' => ['required', 'integer'],
        ]);

        abort_unless((int) $validated['owner'] === $request->user()->id, 403);

        $response = $exportService->storeOverviewPdf(CarbonImmutable::parse($validated['date'], 'Asia/Manila'));
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function assistantReport(Request $request, AssistantReportService $reportService, AssistantReportPdfRenderer $renderer): Response
    {
        $validated = $request->validate([
            'format' => ['required', Rule::in(['pdf'])],
            'sections' => ['required', 'string', 'max:180'],
            'as_of' => ['sometimes', 'date_format:Y-m-d'],
            'date' => ['required', 'date_format:Y-m-d'],
            'owner' => ['required', 'integer'],
        ]);

        abort_unless((int) $validated['owner'] === $request->user()->id, 403);

        try {
            $spec = AssistantReportSpec::fromEncoded($validated['format'], $validated['sections'], $validated['as_of'] ?? null);
        } catch (InvalidArgumentException) {
            abort(422, 'Unsupported report specification.');
        }

        try {
            $report = $reportService->build($spec, CarbonImmutable::parse($validated['date'], 'Asia/Manila'));
        } catch (InvalidArgumentException) {
            abort(422, 'A complete inventory snapshot is not available for that date.');
        }
        $response = $renderer->render($spec, $report);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    /** The report the Owner described to Maanyag. The signed link holds only the chosen options. */
    public function assistantCustomReport(Request $request, AssistantReportBuilder $builder, ReportChartImage $chartImage): Response
    {
        $validated = $request->validate([
            'format' => ['required', Rule::in(['pdf', 'excel'])],
            'sections' => ['required', 'string', 'max:250'],
            'period' => ['nullable', 'string', 'max:30'],
            'compare_with' => ['nullable', 'string', 'max:30'],
            'words' => ['nullable', 'string', 'max:200'],
            'channel' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:6000'],
            'owner' => ['required', 'integer'],
        ]);

        abort_unless((int) $validated['owner'] === $request->user()->id, 403);
        $now = CarbonImmutable::now('Asia/Manila');

        try {
            $report = $builder->build($builder->specFromQuery($validated, $now), $now);
            $report['notes'] = $builder->openNotes($validated['notes'] ?? null);
        } catch (InvalidArgumentException $exception) {
            abort(422, $exception->getMessage());
        }

        $filename = Str::slug($report['title']);

        if ($validated['format'] === 'excel') {
            $response = Excel::download(new AssistantReportExport($report), $filename.'.xlsx');
        } else {
            $charts = [];

            foreach ($report['sections'] as $section) {
                if (isset($section['chart']) && count($section['chart']['labels']) > 1) {
                    $charts[$section['name']] = $chartImage->brandBars($section['chart']['labels'], $section['chart']['values']);
                }
            }

            $response = Pdf::loadView('reports.exports.custom-report', [
                'report' => $report, 'charts' => $charts, 'generatedAt' => $now,
            ])->setOption('isFontSubsettingEnabled', true)->stream($filename.'.pdf');
        }

        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
