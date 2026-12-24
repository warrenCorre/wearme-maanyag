<?php

namespace Tests\Feature;

use App\Services\Assistant\AssistantKnowledgeRecordBuilder;
use Tests\TestCase;

class AssistantKnowledgeRecordBuilderTest extends TestCase
{
    public function test_it_builds_only_allowlisted_numeric_summary_records(): void
    {
        $context = [
            'sales' => [
                'period' => 'monthly',
                'date' => '2026-11-01',
                'summary' => [
                    'transaction_count' => 3,
                    'total_sales' => 250.5,
                    'average_sale' => 83.5,
                    'customer_name' => 'Synthetic Customer',
                ],
                'transaction_no' => 'SYNTHETIC-SECRET',
            ],
            'inventory' => [
                'stats' => [
                    'product_count' => 2,
                    'total_units' => 7,
                    'stock_value' => 120.0,
                    'customer_contact' => '0000000000',
                ],
                'low_stock_products' => [['product_name' => 'Synthetic Jacket', 'quantity' => 2]],
            ],
            'best_sellers' => [['product_name' => 'Synthetic Shirt', 'units_sold' => 5]],
            'unpaid_summary' => [
                'pending_transaction_count' => 1,
                'outstanding_balance' => 35.25,
                'customer_name' => 'Synthetic Customer',
                'customer_contact' => '0000000000',
            ],
            'as_of' => [
                'sales' => '2026-11-01',
                'inventory' => '2026-11-02',
                'unpaid_summary' => '2026-11-02',
                'customer_contact' => '0000000000',
            ],
            'unpaid_records' => [['customer_name' => 'Synthetic Customer']],
        ];

        $records = app(AssistantKnowledgeRecordBuilder::class)->build($context);

        $this->assertSame([
            [
                'source_type' => 'sales_summary',
                'source_key' => 'sales_summary:monthly:2026-11-01',
                'reference_date' => '2026-11-01',
                'content_text' => 'Sales summary; period: monthly; reference date: 2026-11-01; as of: 2026-11-01; transactions: 3; total sales: PHP 250.50; average sale: PHP 83.50.',
            ],
            [
                'source_type' => 'inventory_summary',
                'source_key' => 'inventory_summary',
                'reference_date' => '2026-11-02',
                'content_text' => 'Inventory summary; active products: 2; units in stock: 7; stock value: PHP 120.00.',
            ],
            [
                'source_type' => 'unpaid_summary',
                'source_key' => 'unpaid_summary',
                'reference_date' => '2026-11-02',
                'content_text' => 'Unpaid summary; pending sales: 1; outstanding balance: PHP 35.25.',
            ],
        ], $records);
        $this->assertStringNotContainsString('Synthetic Customer', json_encode($records, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('Synthetic Jacket', json_encode($records, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('SYNTHETIC-SECRET', json_encode($records, JSON_THROW_ON_ERROR));
    }

    public function test_it_omits_invalid_or_incomplete_summaries_instead_of_guessing_values(): void
    {
        $context = [
            'sales' => [
                'period' => 'monthly',
                'date' => '2026-02-30',
                'summary' => ['transaction_count' => 1, 'total_sales' => 10.0, 'average_sale' => 10.0],
            ],
            'inventory' => [
                'stats' => ['product_count' => '2', 'total_units' => 3, 'stock_value' => 20.0],
            ],
            'unpaid_summary' => ['pending_transaction_count' => 1, 'outstanding_balance' => INF],
            'as_of' => ['sales' => '2026-02-28', 'inventory' => '2026-11-02', 'unpaid_summary' => '2026-11-02'],
        ];

        $records = app(AssistantKnowledgeRecordBuilder::class)->build($context);

        $this->assertSame([], $records);
    }

    public function test_it_keeps_valid_zero_totals_without_inventing_missing_sections(): void
    {
        $context = [
            'sales' => [
                'period' => 'daily',
                'date' => '2026-11-01',
                'summary' => ['transaction_count' => 0, 'total_sales' => 0.0, 'average_sale' => 0.0],
            ],
            'inventory' => ['stats' => ['product_count' => 3]],
            'unpaid_summary' => ['pending_transaction_count' => 0, 'outstanding_balance' => 0.0],
            'as_of' => ['sales' => '2026-11-01', 'unpaid_summary' => '2026-11-02'],
        ];

        $records = app(AssistantKnowledgeRecordBuilder::class)->build($context);

        $this->assertSame([
            [
                'source_type' => 'sales_summary',
                'source_key' => 'sales_summary:daily:2026-11-01',
                'reference_date' => '2026-11-01',
                'content_text' => 'Sales summary; period: daily; reference date: 2026-11-01; as of: 2026-11-01; transactions: 0; total sales: PHP 0.00; average sale: PHP 0.00.',
            ],
            [
                'source_type' => 'unpaid_summary',
                'source_key' => 'unpaid_summary',
                'reference_date' => '2026-11-02',
                'content_text' => 'Unpaid summary; pending sales: 0; outstanding balance: PHP 0.00.',
            ],
        ], $records);
    }

    public function test_it_omits_unpaid_summary_with_negative_sale_count(): void
    {
        $records = app(AssistantKnowledgeRecordBuilder::class)->build([
            'unpaid_summary' => [
                'pending_transaction_count' => -1,
                'outstanding_balance' => 25.0,
            ],
            'as_of' => ['unpaid_summary' => '2026-11-02'],
        ]);

        $this->assertSame([], $records);
    }

    public function test_it_keeps_snapshot_identities_stable_when_values_and_reference_dates_change(): void
    {
        $builder = app(AssistantKnowledgeRecordBuilder::class);
        $first = $builder->build([
            'inventory' => ['stats' => ['product_count' => 2, 'total_units' => 7, 'stock_value' => 120.0]],
            'unpaid_summary' => ['pending_transaction_count' => 1, 'outstanding_balance' => 35.25],
            'as_of' => ['inventory' => '2026-11-02', 'unpaid_summary' => '2026-11-02'],
        ]);
        $second = $builder->build([
            'inventory' => ['stats' => ['product_count' => 3, 'total_units' => 8, 'stock_value' => 150.0]],
            'unpaid_summary' => ['pending_transaction_count' => 0, 'outstanding_balance' => 0.0],
            'as_of' => ['inventory' => '2026-11-03', 'unpaid_summary' => '2026-11-03'],
        ]);

        $this->assertSame(['inventory_summary', 'unpaid_summary'], array_column($first, 'source_key'));
        $this->assertSame(array_column($first, 'source_key'), array_column($second, 'source_key'));
        $this->assertSame(['2026-11-02', '2026-11-02'], array_column($first, 'reference_date'));
        $this->assertSame(['2026-11-03', '2026-11-03'], array_column($second, 'reference_date'));
    }

    public function test_it_distinguishes_sales_periods_and_reference_dates_without_using_totals_as_identity(): void
    {
        $builder = app(AssistantKnowledgeRecordBuilder::class);
        $summary = ['transaction_count' => 3, 'total_sales' => 250.5, 'average_sale' => 83.5];
        $daily = $builder->build([
            'sales' => ['period' => 'daily', 'date' => '2026-11-01', 'summary' => $summary],
            'as_of' => ['sales' => '2026-11-01'],
        ]);
        $monthly = $builder->build([
            'sales' => ['period' => 'monthly', 'date' => '2026-11-01', 'summary' => $summary],
            'as_of' => ['sales' => '2026-11-01'],
        ]);
        $laterThisMonth = $builder->build([
            'sales' => ['period' => 'monthly', 'date' => '2026-11-15', 'summary' => $summary],
            'as_of' => ['sales' => '2026-11-15'],
        ]);
        $nextMonth = $builder->build([
            'sales' => ['period' => 'monthly', 'date' => '2026-12-01', 'summary' => $summary],
            'as_of' => ['sales' => '2026-12-01'],
        ]);

        $this->assertSame('sales_summary:daily:2026-11-01', $daily[0]['source_key']);
        $this->assertSame('sales_summary:monthly:2026-11-01', $monthly[0]['source_key']);
        $this->assertSame($monthly[0]['source_key'], $laterThisMonth[0]['source_key']);
        $this->assertSame('2026-11-15', $laterThisMonth[0]['reference_date']);
        $this->assertSame('sales_summary:monthly:2026-12-01', $nextMonth[0]['source_key']);
    }

    public function test_it_uses_monday_and_january_first_for_weekly_and_yearly_sales_keys(): void
    {
        $builder = app(AssistantKnowledgeRecordBuilder::class);
        $summary = ['transaction_count' => 0, 'total_sales' => 0.0, 'average_sale' => 0.0];
        $weekly = $builder->build([
            'sales' => ['period' => 'weekly', 'date' => '2027-01-01', 'summary' => $summary],
            'as_of' => ['sales' => '2027-01-01'],
        ]);
        $yearly = $builder->build([
            'sales' => ['period' => 'yearly', 'date' => '2026-11-15', 'summary' => $summary],
            'as_of' => ['sales' => '2026-11-15'],
        ]);

        $this->assertSame('sales_summary:weekly:2026-12-28', $weekly[0]['source_key']);
        $this->assertSame('sales_summary:yearly:2026-01-01', $yearly[0]['source_key']);
    }

    public function test_it_keeps_a_historical_sales_period_distinct_from_the_current_read_date(): void
    {
        $records = app(AssistantKnowledgeRecordBuilder::class)->build([
            'sales' => [
                'period' => 'monthly',
                'date' => '2026-11-15',
                'summary' => ['transaction_count' => 3, 'total_sales' => 250.5, 'average_sale' => 83.5],
            ],
            'as_of' => ['sales' => '2026-12-07'],
        ]);

        $this->assertCount(1, $records);
        $this->assertSame('sales_summary:monthly:2026-11-01', $records[0]['source_key']);
        $this->assertSame('2026-12-07', $records[0]['reference_date']);
        $this->assertStringContainsString('reference date: 2026-11-15; as of: 2026-12-07', $records[0]['content_text']);
    }

    public function test_it_omits_summaries_with_missing_invalid_or_conflicting_reference_dates(): void
    {
        $builder = app(AssistantKnowledgeRecordBuilder::class);
        $summary = ['transaction_count' => 3, 'total_sales' => 250.5, 'average_sale' => 83.5];
        $context = [
            'sales' => ['period' => 'monthly', 'date' => '2026-11-01', 'summary' => $summary],
            'inventory' => ['stats' => ['product_count' => 2, 'total_units' => 7, 'stock_value' => 120.0]],
            'unpaid_summary' => ['pending_transaction_count' => 1, 'outstanding_balance' => 35.25],
        ];

        $this->assertSame([], $builder->build($context));
        $this->assertSame([], $builder->build($context + ['as_of' => '2026-11-02']));

        $records = $builder->build($context + [
            'as_of' => ['sales' => '2026-10-31', 'inventory' => '2026-02-30', 'unpaid_summary' => '2026-11-02'],
        ]);

        $this->assertSame(['unpaid_summary'], array_column($records, 'source_key'));
    }

    public function test_it_builds_aggregate_local_only_records_without_event_labels_reasons_names_or_times(): void
    {
        $context = [
            'current_activity' => [
                'date' => '2026-12-07',
                'sales_count' => 2,
                'sales_value' => 350.5,
                'stock_adjustments' => 1,
                'products_added' => 3,
                'settled_unpaid_sales' => 1,
                'collection_dates' => 4,
                'recent_actions' => 'Product added (10:00 AM)',
                'event_type' => 'payment_partial',
            ],
            'stock_adjustments' => [
                'period' => 'monthly',
                'period_start' => '2026-12-01',
                'increase_count' => 2,
                'units_added' => 5,
                'decrease_count' => 1,
                'units_removed' => 3,
                'reason' => 'Synthetic torn fabric',
                'product_name' => 'Synthetic Jacket',
            ],
            'damaged_adjustments' => [
                'period' => 'all_time',
                'period_start' => null,
                'adjustment_count' => 1,
                'removed_units' => 2,
                'product_name' => 'Synthetic Shirt',
            ],
            'store_signals' => [
                'current_label' => 'December 1-7, 2026',
                'current_days' => 7,
                'current_transactions' => 2,
                'current_amount' => 350.5,
                'previous_label' => 'November 1-7, 2026',
                'previous_days' => 7,
                'previous_transactions' => 1,
                'previous_amount' => 100.0,
                'amount_difference' => 250.5,
                'active_products' => 10,
                'low_stock_products' => 2,
                'customer_name' => 'Synthetic Customer',
            ],
            'as_of' => [
                'current_activity' => '2026-12-07',
                'stock_adjustments' => '2026-12-07',
                'damaged_adjustments' => '2026-12-07',
                'store_signals' => '2026-12-07',
            ],
        ];

        $records = app(AssistantKnowledgeRecordBuilder::class)->buildLocalOnly($context);

        $this->assertSame([
            [
                'source_type' => 'current_activity',
                'source_key' => 'current_activity:2026-12-07',
                'reference_date' => '2026-12-07',
                'content_text' => 'Current activity summary; date: 2026-12-07; sales recorded: 2; recorded sales value: PHP 350.50; non-sales stock adjustments: 1; products added: 3; previously unpaid sales settled: 1; scheduled collection dates: 4.',
            ],
            [
                'source_type' => 'stock_adjustments',
                'source_key' => 'stock_adjustments:monthly:2026-12-01',
                'reference_date' => '2026-12-07',
                'content_text' => 'Stock adjustment totals; period: monthly; period start: 2026-12-01; increases: 2; units added: 5; decreases: 1; units removed: 3.',
            ],
            [
                'source_type' => 'damaged_adjustments',
                'source_key' => 'damaged_adjustments:all_time',
                'reference_date' => '2026-12-07',
                'content_text' => 'Damaged adjustment totals; period: all_time; decreases: 1; units removed: 2.',
            ],
            [
                'source_type' => 'store_signals',
                'source_key' => 'store_signals:2026-12-07',
                'reference_date' => '2026-12-07',
                'content_text' => 'Store signals; reference date: 2026-12-07; current window days: 7; current transactions: 2; current recorded sales: PHP 350.50; previous window days: 7; previous transactions: 1; previous recorded sales: PHP 100.00; active products: 10; low-stock products: 2.',
            ],
        ], $records);

        $encoded = json_encode($records, JSON_THROW_ON_ERROR);
        foreach (['Synthetic Customer', 'Synthetic Jacket', 'Synthetic Shirt', 'Synthetic torn fabric', 'payment_partial', '10:00 AM', 'Product added'] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $encoded);
        }
    }

    public function test_it_omits_local_only_records_with_missing_invalid_stale_or_malformed_facts(): void
    {
        $builder = app(AssistantKnowledgeRecordBuilder::class);
        $valid = [
            'current_activity' => [
                'date' => '2026-12-07', 'sales_count' => 2, 'sales_value' => 350.5,
                'stock_adjustments' => 1, 'products_added' => 3, 'settled_unpaid_sales' => 1,
                'collection_dates' => 4,
            ],
            'stock_adjustments' => [
                'period' => 'monthly', 'period_start' => '2026-12-01',
                'increase_count' => 2, 'units_added' => 5, 'decrease_count' => 1, 'units_removed' => 3,
            ],
            'damaged_adjustments' => [
                'period' => 'all_time', 'period_start' => null, 'adjustment_count' => 1, 'removed_units' => 2,
            ],
            'store_signals' => [
                'current_days' => 7, 'current_transactions' => 2, 'current_amount' => 350.5,
                'previous_days' => 7, 'previous_transactions' => 1, 'previous_amount' => 100.0,
                'active_products' => 10, 'low_stock_products' => 2,
            ],
            'as_of' => [
                'current_activity' => '2026-12-07', 'stock_adjustments' => '2026-12-07',
                'damaged_adjustments' => '2026-12-07', 'store_signals' => '2026-12-07',
            ],
        ];

        $this->assertCount(4, $builder->buildLocalOnly($valid));
        $this->assertSame([], $builder->buildLocalOnly(array_replace($valid, ['as_of' => '2026-12-07'])));

        $stale = $valid;
        $stale['current_activity']['date'] = '2026-12-08';
        $stale['stock_adjustments']['period_start'] = '2026-12-08';
        $stale['damaged_adjustments']['adjustment_count'] = -1;
        unset($stale['store_signals']['previous_amount']);
        $this->assertSame([], $builder->buildLocalOnly($stale));

        $invalid = $valid;
        $invalid['current_activity']['date'] = '2026-02-30';
        $invalid['stock_adjustments']['period'] = 'someday';
        $invalid['damaged_adjustments']['removed_units'] = INF;
        $invalid['store_signals']['active_products'] = '10';
        $this->assertSame([], $builder->buildLocalOnly($invalid));
    }

    public function test_it_keeps_local_only_source_identity_stable_across_value_changes_and_distinct_across_periods(): void
    {
        $builder = app(AssistantKnowledgeRecordBuilder::class);
        $first = $builder->buildLocalOnly([
            'stock_adjustments' => [
                'period' => 'monthly', 'period_start' => '2026-12-01',
                'increase_count' => 2, 'units_added' => 5, 'decrease_count' => 1, 'units_removed' => 3,
            ],
            'damaged_adjustments' => [
                'period' => 'all_time', 'period_start' => null, 'adjustment_count' => 1, 'removed_units' => 2,
            ],
            'as_of' => ['stock_adjustments' => '2026-12-07', 'damaged_adjustments' => '2026-12-07'],
        ]);
        $second = $builder->buildLocalOnly([
            'stock_adjustments' => [
                'period' => 'monthly', 'period_start' => '2026-12-01',
                'increase_count' => 4, 'units_added' => 9, 'decrease_count' => 0, 'units_removed' => 0,
            ],
            'damaged_adjustments' => [
                'period' => 'all_time', 'period_start' => null, 'adjustment_count' => 3, 'removed_units' => 6,
            ],
            'as_of' => ['stock_adjustments' => '2026-12-08', 'damaged_adjustments' => '2026-12-08'],
        ]);
        $nextMonth = $builder->buildLocalOnly([
            'stock_adjustments' => [
                'period' => 'monthly', 'period_start' => '2027-01-01',
                'increase_count' => 1, 'units_added' => 1, 'decrease_count' => 0, 'units_removed' => 0,
            ],
            'as_of' => ['stock_adjustments' => '2027-01-05'],
        ]);

        $this->assertSame(['stock_adjustments:monthly:2026-12-01', 'damaged_adjustments:all_time'], array_column($first, 'source_key'));
        $this->assertSame(array_column($first, 'source_key'), array_column($second, 'source_key'));
        $this->assertSame(['2026-12-07', '2026-12-07'], array_column($first, 'reference_date'));
        $this->assertSame(['2026-12-08', '2026-12-08'], array_column($second, 'reference_date'));
        $this->assertSame('stock_adjustments:monthly:2027-01-01', $nextMonth[0]['source_key']);
    }
}
