<?php

namespace App\Services\Assistant;

use DateTimeImmutable;

class AssistantKnowledgeRecordBuilder
{
    /**
     * Build numeric-only records; product names and other free text require separate privacy review.
     * Reference dates describe the underlying context, not embedding freshness.
     *
     * @param  array<string, mixed>  $context
     * @return array<int, array{source_type: string, source_key: string, reference_date: string, content_text: string}>
     */
    public function build(array $context): array
    {
        $records = [];
        $sales = $context['sales'] ?? null;
        $referenceDates = is_array($context['as_of'] ?? null) ? $context['as_of'] : [];

        if (is_array($sales) && is_array($sales['summary'] ?? null)) {
            $summary = $sales['summary'];

            if (in_array($sales['period'] ?? null, ['daily', 'weekly', 'monthly', 'yearly'], true)
                && $this->validDate($sales['date'] ?? null)
                && $this->validDate($referenceDates['sales'] ?? null)
                && $referenceDates['sales'] >= $sales['date']
                && $this->validCount($summary['transaction_count'] ?? null)
                && $this->validAmount($summary['total_sales'] ?? null)
                && $this->validAmount($summary['average_sale'] ?? null)
            ) {
                $records[] = [
                    'source_type' => 'sales_summary',
                    'source_key' => $this->salesSourceKey($sales['period'], $sales['date']),
                    'reference_date' => $referenceDates['sales'],
                    'content_text' => sprintf(
                        'Sales summary; period: %s; reference date: %s; as of: %s; transactions: %d; total sales: PHP %s; average sale: PHP %s.',
                        $sales['period'],
                        $sales['date'],
                        $referenceDates['sales'],
                        $summary['transaction_count'],
                        $this->formatAmount($summary['total_sales']),
                        $this->formatAmount($summary['average_sale']),
                    ),
                ];
            }
        }

        $stats = $context['inventory']['stats'] ?? null;

        if (is_array($stats)
            && $this->validDate($referenceDates['inventory'] ?? null)
            && $this->validCount($stats['product_count'] ?? null)
            && $this->validCount($stats['total_units'] ?? null)
            && $this->validAmount($stats['stock_value'] ?? null)
        ) {
            $records[] = [
                'source_type' => 'inventory_summary',
                'source_key' => 'inventory_summary',
                'reference_date' => $referenceDates['inventory'],
                'content_text' => sprintf(
                    'Inventory summary; active products: %d; units in stock: %d; stock value: PHP %s.',
                    $stats['product_count'],
                    $stats['total_units'],
                    $this->formatAmount($stats['stock_value']),
                ),
            ];
        }

        $unpaid = $context['unpaid_summary'] ?? null;

        if (is_array($unpaid)
            && $this->validDate($referenceDates['unpaid_summary'] ?? null)
            && $this->validCount($unpaid['pending_transaction_count'] ?? null)
            && $this->validAmount($unpaid['outstanding_balance'] ?? null)
        ) {
            $records[] = [
                'source_type' => 'unpaid_summary',
                'source_key' => 'unpaid_summary',
                'reference_date' => $referenceDates['unpaid_summary'],
                'content_text' => sprintf(
                    'Unpaid summary; pending sales: %d; outstanding balance: PHP %s.',
                    $unpaid['pending_transaction_count'],
                    $this->formatAmount($unpaid['outstanding_balance']),
                ),
            ];
        }

        $historicalInventory = $context['historical_inventory_summary'] ?? null;

        if (is_array($historicalInventory)
            && $this->validDate($historicalInventory['date'] ?? null)
            && ($historicalInventory['accuracy'] ?? null) === 'reconstructed'
            && $this->validCount($historicalInventory['product_count'] ?? null)
            && $this->validCount($historicalInventory['total_units'] ?? null)
            && $this->validAmount($historicalInventory['stock_value'] ?? null)
        ) {
            $date = $historicalInventory['date'];
            $records[] = [
                'source_type' => 'historical_inventory_summary',
                'source_key' => 'historical_inventory_summary:'.$date,
                'reference_date' => $date,
                'content_text' => sprintf(
                    'Historical inventory snapshot; date: %s; active products: %d; units in stock: %d; stock value: PHP %s; accuracy: reconstructed end-of-day snapshot.',
                    $date,
                    $historicalInventory['product_count'],
                    $historicalInventory['total_units'],
                    $this->formatAmount($historicalInventory['stock_value']),
                ),
            ];
        }

        $historicalUnpaid = $context['historical_unpaid_summary'] ?? null;

        if (is_array($historicalUnpaid)
            && $this->validDate($historicalUnpaid['date'] ?? null)
            && in_array($historicalUnpaid['accuracy'] ?? null, ['exact', 'observed'], true)
            && $this->validCount($historicalUnpaid['pending_count'] ?? null)
            && $this->validAmount($historicalUnpaid['outstanding_balance'] ?? null)
        ) {
            $date = $historicalUnpaid['date'];
            $observedAt = $historicalUnpaid['observed_at_manila'] ?? null;
            $observed = $historicalUnpaid['accuracy'] === 'observed';

            if ($observed && (! is_string($observedAt)
                || preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}\z/D', $observedAt) !== 1)) {
                return $records;
            }

            $records[] = [
                'source_type' => 'historical_unpaid_summary',
                'source_key' => 'historical_unpaid_summary:'.$date,
                'reference_date' => $date,
                'content_text' => $observed
                    ? sprintf(
                        'Historical unpaid observation; date: %s; pending sales: %d; outstanding balance: PHP %s; observed at: %s Manila time; accuracy: post-midnight observation, not an exact closing balance.',
                        $date,
                        $historicalUnpaid['pending_count'],
                        $this->formatAmount($historicalUnpaid['outstanding_balance']),
                        $observedAt,
                    )
                    : sprintf(
                        'Historical unpaid snapshot; date: %s; pending sales: %d; outstanding balance: PHP %s; accuracy: exact closing balance.',
                        $date,
                        $historicalUnpaid['pending_count'],
                        $this->formatAmount($historicalUnpaid['outstanding_balance']),
                    ),
            ];
        }

        return $records;
    }

    /**
     * Build aggregate records for skills whose results must remain local-only.
     * These records are never embedded or sent to a provider. Event types,
     * reasons, product names, customer details, and times are intentionally excluded.
     *
     * @param  array<string, mixed>  $context
     * @return array<int, array{source_type: string, source_key: string, reference_date: string, content_text: string}>
     */
    public function buildLocalOnly(array $context): array
    {
        $records = [];
        $referenceDates = is_array($context['as_of'] ?? null) ? $context['as_of'] : [];

        $activity = $context['current_activity'] ?? null;

        if (is_array($activity)
            && $this->validDate($activity['date'] ?? null)
            && $this->validDate($referenceDates['current_activity'] ?? null)
            && $referenceDates['current_activity'] >= $activity['date']
            && $this->validCount($activity['sales_count'] ?? null)
            && $this->validAmount($activity['sales_value'] ?? null)
            && $this->validCount($activity['stock_adjustments'] ?? null)
            && $this->validCount($activity['products_added'] ?? null)
            && $this->validCount($activity['settled_unpaid_sales'] ?? null)
            && $this->validCount($activity['collection_dates'] ?? null)
        ) {
            $records[] = [
                'source_type' => 'current_activity',
                'source_key' => 'current_activity:'.$activity['date'],
                'reference_date' => $referenceDates['current_activity'],
                'content_text' => sprintf(
                    'Current activity summary; date: %s; sales recorded: %d; recorded sales value: PHP %s; non-sales stock adjustments: %d; products added: %d; previously unpaid sales settled: %d; scheduled collection dates: %d.',
                    $activity['date'],
                    $activity['sales_count'],
                    $this->formatAmount($activity['sales_value']),
                    $activity['stock_adjustments'],
                    $activity['products_added'],
                    $activity['settled_unpaid_sales'],
                    $activity['collection_dates'],
                ),
            ];
        }

        foreach (['stock_adjustments', 'damaged_adjustments'] as $sourceType) {
            $totals = $context[$sourceType] ?? null;

            if (! is_array($totals)
                || ! $this->validDate($referenceDates[$sourceType] ?? null)
                || ! in_array($totals['period'] ?? null, ['all_time', 'daily', 'weekly', 'monthly', 'yearly'], true)
            ) {
                continue;
            }

            $period = $totals['period'];
            $periodStart = $totals['period_start'] ?? null;

            if ($period === 'all_time') {
                if ($periodStart !== null) {
                    continue;
                }
            } elseif (! $this->validDate($periodStart) || $referenceDates[$sourceType] < $periodStart) {
                continue;
            }

            $valid = $sourceType === 'stock_adjustments'
                ? $this->validCount($totals['increase_count'] ?? null)
                    && $this->validCount($totals['units_added'] ?? null)
                    && $this->validCount($totals['decrease_count'] ?? null)
                    && $this->validCount($totals['units_removed'] ?? null)
                : $this->validCount($totals['adjustment_count'] ?? null)
                    && $this->validCount($totals['removed_units'] ?? null);

            if (! $valid) {
                continue;
            }

            $sourceKey = $sourceType.':'.$period;
            $scope = 'period: '.$period;

            if ($period !== 'all_time') {
                $sourceKey .= ':'.$periodStart;
                $scope .= '; period start: '.$periodStart;
            }

            $records[] = [
                'source_type' => $sourceType,
                'source_key' => $sourceKey,
                'reference_date' => $referenceDates[$sourceType],
                'content_text' => $sourceType === 'stock_adjustments'
                    ? sprintf(
                        'Stock adjustment totals; %s; increases: %d; units added: %d; decreases: %d; units removed: %d.',
                        $scope,
                        $totals['increase_count'],
                        $totals['units_added'],
                        $totals['decrease_count'],
                        $totals['units_removed'],
                    )
                    : sprintf(
                        'Damaged adjustment totals; %s; decreases: %d; units removed: %d.',
                        $scope,
                        $totals['adjustment_count'],
                        $totals['removed_units'],
                    ),
            ];
        }

        $signals = $context['store_signals'] ?? null;

        if (is_array($signals)
            && $this->validDate($referenceDates['store_signals'] ?? null)
            && $this->validCount($signals['current_days'] ?? null)
            && $this->validCount($signals['current_transactions'] ?? null)
            && $this->validAmount($signals['current_amount'] ?? null)
            && $this->validCount($signals['previous_days'] ?? null)
            && $this->validCount($signals['previous_transactions'] ?? null)
            && $this->validAmount($signals['previous_amount'] ?? null)
            && $this->validCount($signals['active_products'] ?? null)
            && $this->validCount($signals['low_stock_products'] ?? null)
        ) {
            $records[] = [
                'source_type' => 'store_signals',
                'source_key' => 'store_signals:'.$referenceDates['store_signals'],
                'reference_date' => $referenceDates['store_signals'],
                'content_text' => sprintf(
                    'Store signals; reference date: %s; current window days: %d; current transactions: %d; current recorded sales: PHP %s; previous window days: %d; previous transactions: %d; previous recorded sales: PHP %s; active products: %d; low-stock products: %d.',
                    $referenceDates['store_signals'],
                    $signals['current_days'],
                    $signals['current_transactions'],
                    $this->formatAmount($signals['current_amount']),
                    $signals['previous_days'],
                    $signals['previous_transactions'],
                    $this->formatAmount($signals['previous_amount']),
                    $signals['active_products'],
                    $signals['low_stock_products'],
                ),
            ];
        }

        return $records;
    }

    private function salesSourceKey(string $period, string $date): string
    {
        $referenceDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $periodStart = match ($period) {
            'daily' => $date,
            'weekly' => $referenceDate->modify('-'.($referenceDate->format('N') - 1).' days')->format('Y-m-d'),
            'monthly' => $referenceDate->format('Y-m-01'),
            'yearly' => $referenceDate->format('Y-01-01'),
        };

        return "sales_summary:{$period}:{$periodStart}";
    }

    private function validDate(mixed $date): bool
    {
        if (! is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) !== 1) {
            return false;
        }

        $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsedDate !== false && $parsedDate->format('Y-m-d') === $date;
    }

    private function validCount(mixed $count): bool
    {
        return is_int($count) && $count >= 0;
    }

    private function validAmount(mixed $amount): bool
    {
        return (is_int($amount) || is_float($amount)) && is_finite((float) $amount) && $amount >= 0;
    }

    private function formatAmount(int|float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }
}
