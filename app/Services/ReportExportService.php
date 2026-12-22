<?php

namespace App\Services;

use App\Exports\InventoryReportExport;
use App\Exports\SalesReportExport;
use App\Models\Product;
use Barryvdh\DomPDF\Facade\Pdf;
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

            return $this->pdf('reports.exports.sales', [
                'reports' => $reports,
                'date' => $date->toDateString(),
                'chartImages' => $chartImages,
                'trendNote' => $period === 'daily' ? 'Graph shows the 7 days ending on the reference date; the breakdown below covers the selected day by hour.' : null,
            ])->download($filename.'.pdf');
        }

        return Excel::download(new SalesReportExport($reports, $date->toDateString()), $filename.'.xlsx');
    }

    public function salesPeriodPdf(string $period, CarbonInterface $date): Response
    {
        $report = $this->reportService->salesReport($period, $date);

        return $this->pdf('reports.exports.sales', [
            'reports' => [$period => $report],
            'date' => $date->toDateString(),
            'chartImages' => [$period => $this->chartImage->brandBars($report['chart']['labels'], $report['chart']['totals'])],
        ])->stream('sales-report-'.$period.'-'.$date->toDateString().'.pdf');
    }

    public function storeOverviewPdf(CarbonInterface $date): Response
    {
        $context = $this->assistantContextService->build('daily', $date);

        return $this->pdf('reports.exports.store-overview', [
            'date' => $date->toDateString(),
            'context' => $context,
            'activity' => $this->currentActivityService->answer($date),
        ])->stream('store-overview-'.$date->toDateString().'.pdf');
    }

    public function inventoryReport(string $format, ?string $period = null, ?CarbonInterface $date = null): Response
    {
        $products = $this->reportService->inventoryProducts();
        $soldQuantities = $period !== null && $date !== null ? $this->reportService->soldQuantities($period, $date) : null;
        $soldLabel = $soldQuantities !== null ? ucfirst($period).' ('.$date->toDateString().')' : null;
        $lowStockProducts = $products->filter(fn (Product $product): bool => $product->quantity <= $product->low_stock_threshold)->values();
        $stats = $this->reportService->inventoryStats();
        $filename = 'inventory-report-'.($period !== null ? $period.'-'.$date->toDateString() : now('Asia/Manila')->toDateString());

        if ($format === 'pdf') {
            $topStockProducts = ReportChartImage::topStockProducts($products);

            return $this->pdf('reports.exports.inventory', [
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

        return Excel::download(new InventoryReportExport($products, $this->reportService->lazyInventoryAdjustments(), $stats, $soldQuantities, $soldLabel), $filename.'.xlsx');
    }

    /**
     * Only the letters that a file uses are stored in it, which keeps it small.
     *
     * @param  array<string, mixed>  $data
     */
    private function pdf(string $view, array $data): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView($view, $data)->setOption('isFontSubsettingEnabled', true);
    }
}
