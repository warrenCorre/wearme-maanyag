<?php

namespace App\Services;

use App\Models\SalesTransaction;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class AssistantStoreSignalsService
{
    public function __construct(
        private ReportService $reportService,
        private DashboardService $dashboardService,
    ) {}

    public function answer(CarbonInterface $referenceDate): string
    {
        $today = CarbonImmutable::instance($referenceDate)->setTimezone('Asia/Manila');
        [$start, $end] = $this->reportService->salesRangeUtc('monthly', $today);
        $sales = SalesTransaction::query()
            ->where('transaction_date', '>=', $start)
            ->where('transaction_date', '<', $end)
            ->selectRaw('COUNT(*) as transaction_count')
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total_sales')
            ->first();
        $inventory = $this->dashboardService->inventoryStats();
        $lowStockCount = $this->dashboardService->lowStockCount();

        return sprintf(
            'I cannot tell why sales are low from these records, or confirm they are low without a target. Sales dated %s include %d recorded transactions totaling PHP %s (including unpaid and partially paid sales). Current stock has %d active products, with %d at or below their reorder level. These are figures to review, not a proven cause.',
            $today->format('F Y'),
            (int) $sales->transaction_count,
            number_format((float) $sales->total_sales, 2),
            $inventory['product_count'],
            $lowStockCount,
        );
    }
}
