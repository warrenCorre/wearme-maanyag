<?php

namespace Tests\Feature;

use App\Services\AssistantStructuredRetrievalService;
use Tests\TestCase;

class AssistantStructuredRetrievalServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gemini.allow_conversation' => true,
            'services.gemini.allow_store_data' => true,
            'assistant.send_store_results_to_gemini' => true,
            'assistant.paid_tier_reviewed' => true,
        ]);
    }

    public function test_it_retrieves_only_the_matching_verified_sales_record(): void
    {
        $records = app(AssistantStructuredRetrievalService::class)->retrieve('sales_summary', [
            'sales' => [
                'period' => 'monthly', 'date' => '2026-11-15',
                'summary' => [
                    'transaction_count' => 3, 'total_sales' => 250.5, 'average_sale' => 83.5,
                    'customer_name' => 'Synthetic Customer',
                ],
            ],
            'as_of' => ['sales' => '2026-12-07'],
        ]);

        $this->assertCount(1, $records);
        $this->assertSame('sales_summary:monthly:2026-11-01', $records[0]['source_key']);
        $this->assertSame('2026-12-07', $records[0]['reference_date']);
        $this->assertStringContainsString('total sales: PHP 250.50', $records[0]['content_text']);
        $this->assertStringNotContainsString('Synthetic Customer', json_encode($records, JSON_THROW_ON_ERROR));
    }

    public function test_it_omits_unapproved_tools_incomplete_facts_and_unreviewed_sharing(): void
    {
        $retrieval = app(AssistantStructuredRetrievalService::class);
        $facts = [
            'inventory' => ['stats' => ['product_count' => 2, 'total_units' => 7, 'stock_value' => 120.0]],
            'as_of' => ['inventory' => '2026-12-07'],
        ];

        $this->assertSame('inventory_summary', $retrieval->retrieve('inventory_summary', $facts)[0]['source_type']);
        $this->assertSame([], $retrieval->retrieve('low_stock', $facts));
        $this->assertSame([], $retrieval->retrieve('sales_summary', $facts));
        $this->assertSame([], $retrieval->retrieve('inventory_summary', ['inventory' => $facts['inventory']]));

        config(['assistant.paid_tier_reviewed' => false]);
        $this->assertSame([], $retrieval->retrieve('inventory_summary', $facts));

        config(['assistant.paid_tier_reviewed' => true, 'assistant.send_store_results_to_gemini' => false]);
        $this->assertSame([], $retrieval->retrieve('inventory_summary', $facts));
    }

    public function test_it_retrieves_only_aggregate_unpaid_without_individual_records(): void
    {
        $records = app(AssistantStructuredRetrievalService::class)->retrieve('unpaid_aggregate', [
            'unpaid_summary' => [
                'pending_transaction_count' => 2, 'outstanding_balance' => 550.0,
                'customer_name' => 'Synthetic Customer',
            ],
            'unpaid_records' => [['customer_name' => 'Synthetic Customer']],
            'as_of' => ['unpaid_summary' => '2026-12-07'],
        ]);

        $this->assertCount(1, $records);
        $this->assertSame('unpaid_summary', $records[0]['source_type']);
        $this->assertStringNotContainsString('Synthetic Customer', json_encode($records, JSON_THROW_ON_ERROR));
    }
}
