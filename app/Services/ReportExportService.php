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

    public function salesReport(CarbonInterface $date, string $format): Response
    {
        $reports = [];
        foreach (['daily', 'weekly', 'monthly', 'yearly'] as $period) {
            $reports[$period] = $this->reportService->salesReport($period, $date);
        }

        $filename = 'sales-report-all-periods-'.$date->toDateString();

        if ($format === 'pdf') {
            $chartImages = [];
            foreach ($reports as $period => $report) {
                $chartImages[$period] = $this->chartImage->verticalBars($report['chart']['labels'], $report['chart']['totals'], 'PHP');
            }

            return Pdf::loadView('reports.exports.sales', [
                'reports' => $reports,
                'date' => $date->toDateString(),
                'chartImages' => $chartImages,
            ])->download($filename.'.pdf');
        }

        return Excel::download(new SalesReportExport($reports, $date->toDateString()), $filename.'.xlsx');
    }

    public function salesPeriodPdf(string $period, CarbonInterface $date): Response
    {
        $report = $this->reportService->salesReport($period, $date);

        return Pdf::loadView('reports.exports.sales', [
            'reports' => [$period => $report],
            'date' => $date->toDateString(),
            'chartImages' => [$period => $this->chartImage->verticalBars(
                $report['chart']['labels'], $report['chart']['totals'], 'PHP',
            )],
        ])->stream('sales-report-'.$period.'-'.$date->toDateString().'.pdf');
    }

    public function storeOverviewPdf(CarbonInterface $date): Response
    {
        $context = $this->assistantContextService->build('daily', $date);

        return Pdf::loadView('reports.exports.store-overview', [
            'date' => $date->toDateString(),
            'context' => $context,
            'activity' => $this->currentActivityService->answer($date),
        ])->stream('store-overview-'.$date->toDateString().'.pdf');
    }

    public function inventoryReport(string $format): Response
    {
        $products = $this->reportService->inventoryProducts();
        $lowStockProducts = $products->filter(fn (Product $product): bool => $product->quantity <= $product->low_stock_threshold)->values();
        $stats = $this->reportService->inventoryStats();
        $filename = 'inventory-report-'.now('Asia/Manila')->toDateString();

        if ($format === 'pdf') {
            $topStockProducts = ReportChartImage::topStockProducts($products);

            return Pdf::loadView('reports.exports.inventory', [
                'products' => $products,
                'lowStockProducts' => $lowStockProducts,
                'adjustments' => $this->reportService->inventoryAdjustments(),
                'stats' => $stats,
                'lowStockCount' => $lowStockProducts->count(),
                'stockChartImage' => $this->chartImage->stockBars($topStockProducts),
            ])->download($filename.'.pdf');
        }

        return Excel::download(new InventoryReportExport($products, $this->reportService->lazyInventoryAdjustments(), $stats), $filename.'.xlsx');
    }
}
