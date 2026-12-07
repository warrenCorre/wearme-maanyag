<?php

namespace Tests\Feature;

use App\Services\AssistantStructuredRetrievalService;
use App\Services\GeminiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class AssistantStructuredRetrievalServiceTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_it_omits_unapproved_tools_and_incomplete_facts_but_still_builds_local_evidence(): void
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
        $this->assertSame('inventory_summary', $retrieval->retrieve('inventory_summary', $facts)[0]['source_type']);

        config(['assistant.paid_tier_reviewed' => true, 'assistant.send_store_results_to_gemini' => false]);
        $this->assertSame('inventory_summary', $retrieval->retrieve('inventory_summary', $facts)[0]['source_type']);
    }

    public function test_it_never_calls_the_provider_or_writes_rows_when_the_reviewed_gates_are_off(): void
    {
        config([
            'services.gemini.allow_conversation' => true,
            'services.gemini.allow_store_data' => false,
            'assistant.send_store_results_to_gemini' => false,
            'assistant.paid_tier_reviewed' => false,
            'assistant.rag_embeddings' => false,
        ]);

        $client = Mockery::mock(GeminiClient::class);
        $client->shouldNotReceive('embedContent');
        $this->app->instance(GeminiClient::class, $client);

        $records = app(AssistantStructuredRetrievalService::class)->retrieve('inventory_summary', [
            'inventory' => ['stats' => ['product_count' => 2, 'total_units' => 7, 'stock_value' => 120.0]],
            'as_of' => ['inventory' => '2026-12-07'],
        ], 'Synthetic inventory question');

        $this->assertCount(1, $records);
        $this->assertSame('inventory_summary', $records[0]['source_type']);
        $this->assertDatabaseCount('tbl_ai_embeddings', 0);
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

    public function test_it_uses_a_freshness_checked_embedding_record_when_the_optional_path_is_enabled(): void
    {
        config(['assistant.rag_embeddings' => true]);

        $client = Mockery::mock(GeminiClient::class);
        $client->shouldReceive('embedContent')->twice()->andReturn([1.0, 0.0]);
        $this->app->instance(GeminiClient::class, $client);

        $records = app(AssistantStructuredRetrievalService::class)->retrieve('sales_summary', [
            'sales' => [
                'period' => 'monthly', 'date' => '2026-11-15',
                'summary' => [
                    'transaction_count' => 3, 'total_sales' => 250.5, 'average_sale' => 83.5,
                ],
            ],
            'as_of' => ['sales' => '2026-12-07'],
        ], 'Synthetic monthly sales question');

        $this->assertCount(1, $records);
        $this->assertSame('sales_summary:monthly:2026-11-01', $records[0]['source_key']);
        $this->assertSame('2026-12-07', $records[0]['reference_date']);
        $this->assertStringContainsString('total sales: PHP 250.50', $records[0]['content_text']);
        $this->assertDatabaseCount('tbl_ai_embeddings', 1);
    }

    public function test_it_returns_the_fresh_record_without_an_embedding_request_when_the_optional_path_is_off(): void
    {
        $client = Mockery::mock(GeminiClient::class);
        $client->shouldNotReceive('embedContent');
        $this->app->instance(GeminiClient::class, $client);

        $records = app(AssistantStructuredRetrievalService::class)->retrieve('inventory_summary', [
            'inventory' => ['stats' => ['product_count' => 2, 'total_units' => 7, 'stock_value' => 120.0]],
            'as_of' => ['inventory' => '2026-12-07'],
        ], 'Synthetic inventory question');

        $this->assertCount(1, $records);
        $this->assertSame('inventory_summary', $records[0]['source_type']);
        $this->assertDatabaseCount('tbl_ai_embeddings', 0);
    }
}
