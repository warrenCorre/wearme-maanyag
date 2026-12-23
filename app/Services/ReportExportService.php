<?php

namespace App\Services;

use App\Exports\ReportWorkbook;
use App\Models\Product;
use App\Services\Assistant\AssistantContextService;
use App\Services\Assistant\AssistantCurrentActivityService;
use Carbon\CarbonInterface;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class ReportExportService
{
    public function __construct(
        private ReportService $reportService,
        private ReportChartImage $chartImage,
        private AssistantContextService $assistantContextService,
        private AssistantCurrentActivityService $currentActivityService,
        private ReportPdf $pdf,
        private StandardReportContent $content,
        private ReportDocument $document,
    ) {}

    public function salesReport(CarbonInterface $date, string $format, ?string $period = null): Response
    {
        $reports = [];
        foreach ($period === null ? ['daily', 'weekly', 'monthly', 'yearly'] : [$period] as $reportPeriod) {
            $reports[$reportPeriod] = $this->reportService->salesReport($reportPeriod, $date);
        }

        $filename = ($period === null ? 'sales-report-all-periods-' : 'sales-report-'.$period.'-').$date->toDateString();

        if ($format === 'pdf') {
            $chartImages = [];
            foreach ($reports as $reportPeriod => $report) {
                $series = $reportPeriod === 'daily' && $period !== null
                    ? $this->reportService->trailingDaysSeries($date)
                    : $report['chart'];
                $chartImages[$reportPeriod] = $this->chartImage->brandBars($series['labels'], $series['totals']);
            }

            return $this->pdf->make('reports.exports.sales', [
                'reports' => $reports,
                'date' => $date->toDateString(),
                'chartImages' => $chartImages,
                'trendNote' => $period === 'daily' ? 'Graph shows the 7 days ending on the reference date; the breakdown below covers the selected day by hour.' : null,
            ])->download($filename.'.pdf');
        }

        return $this->editable($this->content->sales($reports), $format, $filename);
    }

    public function salesPeriodPdf(string $period, CarbonInterface $date): Response
    {
        $report = $this->reportService->salesReport($period, $date);

        return $this->pdf->make('reports.exports.sales', [
            'reports' => [$period => $report],
            'date' => $date->toDateString(),
            'chartImages' => [$period => $this->chartImage->brandBars($report['chart']['labels'], $report['chart']['totals'])],
        ])->stream('sales-report-'.$period.'-'.$date->toDateString().'.pdf');
    }

    public function storeOverviewPdf(CarbonInterface $date): Response
    {
        $context = $this->assistantContextService->build('daily', $date);

        return $this->pdf->make('reports.exports.store-overview', [
            'date' => $date->toDateString(),
            'context' => $context,
            'activity' => $this->currentActivityService->answer($date),
        ])->stream('store-overview-'.$date->toDateString().'.pdf');
    }

    public function inventoryReport(string $format, ?string $period = null, ?CarbonInterface $date = null): Response
    {
        $products = $this->reportService->inventoryProducts();
        $soldQuantities = $period !== null && $date !== null ? $this->reportService->soldQuantities($period, $date) : null;
        $soldLabel = $soldQuantities !== null ? $this->content->soldLabel($period, $date) : null;
        $lowStockProducts = $products->filter(fn (Product $product): bool => $product->quantity <= $product->low_stock_threshold)->values();
        $stats = $this->reportService->inventoryStats();
        $filename = 'inventory-report-'.($period !== null ? $period.'-'.$date->toDateString() : now('Asia/Manila')->toDateString());

        if ($format === 'pdf') {
            $topStockProducts = ReportChartImage::topStockProducts($products);

            return $this->pdf->make('reports.exports.inventory', [
                'products' => $products,
                'lowStockProducts' => $lowStockProducts,
                'adjustments' => $this->reportService->inventoryAdjustments(),
                'stats' => $stats,
                'lowStockCount' => $lowStockProducts->count(),
                'soldQuantities' => $soldQuantities,
                'soldLabel' => $soldLabel,
                'stockChartImage' => $this->chartImage->stockBars($topStockProducts),
            ])->download($filename.'.pdf');
        }

        return $this->editable($this->content->stock($products, $this->reportService->lazyInventoryAdjustments(), $stats, $soldQuantities, $soldLabel), $format, $filename);
    }

    /**
     * The report as an Excel or a Word file.
     *
     * @param  array<string, mixed>  $report
     */
    public function editable(array $report, string $format, string $filename): Response
    {
        return $format === 'word' ? $this->document->download($report, $filename.'.docx') : Excel::download(new ReportWorkbook($report), $filename.'.xlsx');
    }
}
