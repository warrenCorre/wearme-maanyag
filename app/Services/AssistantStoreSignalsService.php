<?php

namespace App\Services;

use Carbon\CarbonInterface;

class AssistantStoreSignalsService
{
    public function __construct(
        private AssistantSalesComparisonService $salesComparisonService,
        private DashboardService $dashboardService,
    ) {}

    public function answer(CarbonInterface $referenceDate): string
    {
        return implode(' ', $this->reportLines($referenceDate));
    }

    /** @return list<string> */
    public function reportLines(CarbonInterface $referenceDate): array
    {
        $comparison = $this->salesComparisonService->compare($referenceDate);
        $inventory = $this->dashboardService->inventoryStats();
        $lowStockCount = $this->dashboardService->lowStockCount();

        return [
            sprintf(
                'Recorded sales dated %s: %d transactions totaling PHP %s. For %s: %d transactions totaling PHP %s.',
                $comparison['current']['label'],
                $comparison['current']['transactions'],
                number_format($comparison['current']['amount'], 2),
                $comparison['previous']['label'],
                $comparison['previous']['transactions'],
                number_format($comparison['previous']['amount'], 2),
            ),
            $this->comparisonText($comparison['amount_difference']),
            sprintf('Current stock has %d active products, with %d at or below their reorder level.', $inventory['product_count'], $lowStockCount),
            'Sales totals include unpaid and partially paid sales. These figures do not establish whether sales meet your target or why they changed; stock counts are not a proven cause.',
        ];
    }

    private function comparisonText(?float $difference): string
    {
        if ($difference === null) {
            return 'The windows have different numbers of days, so their totals are not directly comparable.';
        }

        if ($difference === 0.0) {
            return 'Both windows cover the same number of Philippine calendar days and show the same recorded amount.';
        }

        return sprintf(
            'Both windows cover the same number of Philippine calendar days. The current recorded amount is PHP %s %s than the previous window.',
            number_format(abs($difference), 2),
            $difference > 0 ? 'higher' : 'lower',
        );
    }
}
