<?php

namespace App\Services;

use Carbon\CarbonInterface;

class AssistantStoreSignalsService
{
    public function __construct(
        private AssistantSalesComparisonService $salesComparisonService,
        private DashboardService $dashboardService,
    ) {}

    /**
     * @return array{message: string, facts: array{current_label: string, current_days: int, current_transactions: int, current_amount: float, previous_label: string, previous_days: int, previous_transactions: int, previous_amount: float, amount_difference: float|null, active_products: int, low_stock_products: int}}
     */
    public function report(CarbonInterface $referenceDate): array
    {
        $facts = $this->facts($referenceDate);

        return [
            'message' => implode(' ', $this->lines($facts)),
            'facts' => $facts,
        ];
    }

    public function answer(CarbonInterface $referenceDate): string
    {
        return $this->report($referenceDate)['message'];
    }

    /** @return list<string> */
    public function reportLines(CarbonInterface $referenceDate): array
    {
        return $this->lines($this->facts($referenceDate));
    }

    /**
     * @return array{current_label: string, current_days: int, current_transactions: int, current_amount: float, previous_label: string, previous_days: int, previous_transactions: int, previous_amount: float, amount_difference: float|null, active_products: int, low_stock_products: int}
     */
    public function facts(CarbonInterface $referenceDate): array
    {
        $comparison = $this->salesComparisonService->compare($referenceDate);
        $inventory = $this->dashboardService->inventoryStats();
        $lowStockCount = $this->dashboardService->lowStockCount();

        return [
            'current_label' => $comparison['current']['label'],
            'current_days' => $comparison['current']['days'],
            'current_transactions' => $comparison['current']['transactions'],
            'current_amount' => $comparison['current']['amount'],
            'previous_label' => $comparison['previous']['label'],
            'previous_days' => $comparison['previous']['days'],
            'previous_transactions' => $comparison['previous']['transactions'],
            'previous_amount' => $comparison['previous']['amount'],
            'amount_difference' => $comparison['amount_difference'],
            'active_products' => $inventory['product_count'],
            'low_stock_products' => $lowStockCount,
        ];
    }

    /**
     * @param  array{current_label: string, current_days: int, current_transactions: int, current_amount: float, previous_label: string, previous_days: int, previous_transactions: int, previous_amount: float, amount_difference: float|null, active_products: int, low_stock_products: int}  $facts
     * @return list<string>
     */
    private function lines(array $facts): array
    {
        return [
            sprintf(
                'Recorded sales dated %s: %d transactions totaling PHP %s. For %s: %d transactions totaling PHP %s.',
                $facts['current_label'],
                $facts['current_transactions'],
                number_format($facts['current_amount'], 2),
                $facts['previous_label'],
                $facts['previous_transactions'],
                number_format($facts['previous_amount'], 2),
            ),
            $this->comparisonText($facts['amount_difference']),
            sprintf('Current stock has %d active products, with %d at or below their reorder level.', $facts['active_products'], $facts['low_stock_products']),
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
