<?php

namespace Tests\Feature;

use App\Models\AssistantDailySnapshot;
use App\Models\Embedding;
use App\Services\Assistant\AssistantEmbeddingRetrievalService;
use App\Services\Assistant\AssistantRetrievalService;
use App\Services\Assistant\AssistantStructuredRetrievalService;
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
            'assistant.store_sharing_reviewed' => true,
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

        config(['assistant.store_sharing_reviewed' => false]);
        $this->assertSame('inventory_summary', $retrieval->retrieve('inventory_summary', $facts)[0]['source_type']);

        config(['assistant.store_sharing_reviewed' => true, 'assistant.send_store_results_to_gemini' => false]);
        $this->assertSame('inventory_summary', $retrieval->retrieve('inventory_summary', $facts)[0]['source_type']);
    }

    public function test_it_never_calls_the_provider_or_writes_rows_when_the_reviewed_gates_are_off(): void
    {
        config([
            'services.gemini.allow_conversation' => true,
            'services.gemini.allow_store_data' => false,
            'assistant.send_store_results_to_gemini' => false,
            'assistant.store_sharing_reviewed' => false,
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

    public function test_local_only_skills_build_local_evidence_without_touching_embeddings_or_the_provider(): void
    {
        config(['assistant.rag_embeddings' => true]);

        $client = Mockery::mock(GeminiClient::class);
        $client->shouldNotReceive('embedContent');
        $this->app->instance(GeminiClient::class, $client);

        $retrieval = app(AssistantStructuredRetrievalService::class);
        $activityFacts = [
            'current_activity' => [
                'date' => '2026-12-07', 'sales_count' => 2, 'sales_value' => 350.5,
                'stock_adjustments' => 1, 'products_added' => 3, 'settled_unpaid_sales' => 1,
                'collection_dates' => 4,
            ],
            'as_of' => ['current_activity' => '2026-12-07'],
        ];
        $stockFacts = [
            'stock_adjustments' => [
                'period' => 'monthly', 'period_start' => '2026-12-01',
                'increase_count' => 2, 'units_added' => 5, 'decrease_count' => 1, 'units_removed' => 3,
            ],
            'as_of' => ['stock_adjustments' => '2026-12-07'],
        ];
        $damagedFacts = [
            'damaged_adjustments' => [
                'period' => 'all_time', 'period_start' => null, 'adjustment_count' => 1, 'removed_units' => 2,
            ],
            'as_of' => ['damaged_adjustments' => '2026-12-07'],
        ];
        $signalFacts = [
            'store_signals' => [
                'current_days' => 7, 'current_transactions' => 2, 'current_amount' => 350.5,
                'previous_days' => 7, 'previous_transactions' => 1, 'previous_amount' => 100.0,
                'active_products' => 10, 'low_stock_products' => 2,
            ],
            'as_of' => ['store_signals' => '2026-12-07'],
        ];

        $this->assertTrue($retrieval->isLocalEvidenceOnly('recent_activity'));
        $this->assertTrue($retrieval->isLocalEvidenceOnly('adjustment_totals'));
        $this->assertTrue($retrieval->isLocalEvidenceOnly('store_signals'));
        $this->assertFalse($retrieval->isLocalEvidenceOnly('sales_summary'));

        foreach ([
            ['recent_activity', $activityFacts, 'current_activity'],
            ['adjustment_totals', $stockFacts, 'stock_adjustments'],
            ['adjustment_totals', $damagedFacts, 'damaged_adjustments'],
            ['store_signals', $signalFacts, 'store_signals'],
        ] as [$tool, $facts, $sourceType]) {
            $this->assertSame([], $retrieval->retrieve($tool, $facts, 'Synthetic local question'));
            $local = $retrieval->retrieveLocalOnly($tool, $facts);

            $this->assertCount(1, $local);
            $this->assertSame($sourceType, $local[0]['source_type']);
            $this->assertSame('2026-12-07', $local[0]['reference_date']);
        }

        $this->assertSame([], $retrieval->retrieveLocalOnly('latest_unpaid_sale', []));
        $this->assertSame([], $retrieval->retrieveLocalOnly('sales_summary', $stockFacts));
        $this->assertDatabaseCount('tbl_ai_embeddings', 0);
    }

    public function test_local_evidence_failures_return_no_record_without_falling_back_to_embeddings(): void
    {
        config(['assistant.rag_embeddings' => true]);

        $client = Mockery::mock(GeminiClient::class);
        $client->shouldNotReceive('embedContent');
        $this->app->instance(GeminiClient::class, $client);

        $retrieval = app(AssistantStructuredRetrievalService::class);
        $staleActivity = [
            'current_activity' => [
                'date' => '2026-12-07', 'sales_count' => 2, 'sales_value' => 350.5,
                'stock_adjustments' => 1, 'products_added' => 3, 'settled_unpaid_sales' => 1,
                'collection_dates' => 4,
            ],
            'as_of' => ['current_activity' => '2026-12-06'],
        ];
        $staleAdjustment = [
            'stock_adjustments' => [
                'period' => 'monthly', 'period_start' => '2026-12-08',
                'increase_count' => 2, 'units_added' => 5, 'decrease_count' => 1, 'units_removed' => 3,
            ],
            'as_of' => ['stock_adjustments' => '2026-12-07'],
        ];

        $this->assertSame([], $retrieval->retrieve('recent_activity', $staleActivity, 'Synthetic question'));
        $this->assertSame([], $retrieval->retrieveLocalOnly('recent_activity', $staleActivity));
        $this->assertSame([], $retrieval->retrieveLocalOnly('adjustment_totals', $staleAdjustment));
        $this->assertSame([], $retrieval->retrieveLocalOnly('store_signals', ['store_signals' => ['active_products' => 1]]));
        $this->assertSame([], $retrieval->retrieveLocalOnly('recent_activity', []));
        $this->assertDatabaseCount('tbl_ai_embeddings', 0);
    }

    public function test_historical_snapshot_facts_build_canonical_records_without_an_embedding_call(): void
    {
        $client = Mockery::mock(GeminiClient::class);
        $client->shouldNotReceive('embedContent');
        $this->app->instance(GeminiClient::class, $client);
        $retrieval = app(AssistantStructuredRetrievalService::class);
        config(['assistant.rag_embeddings' => false, 'assistant.send_store_results_to_gemini' => false]);

        $inventory = $retrieval->retrieve('historical_inventory_summary', [
            'historical_inventory_summary' => [
                'date' => '2026-12-07', 'product_count' => 4, 'total_units' => 14,
                'stock_value' => 5750.0, 'accuracy' => 'reconstructed',
            ],
            'as_of' => ['historical_inventory_summary' => '2026-12-07'],
        ]);

        $this->assertCount(1, $inventory);
        $this->assertSame('historical_inventory_summary:2026-12-07', $inventory[0]['source_key']);
        $this->assertSame('2026-12-07', $inventory[0]['reference_date']);
        $this->assertStringContainsString('active products: 4; units in stock: 14; stock value: PHP 5750.00', $inventory[0]['content_text']);

        $unpaid = $retrieval->retrieve('historical_unpaid_summary', [
            'historical_unpaid_summary' => [
                'date' => '2026-12-07', 'pending_count' => 2, 'outstanding_balance' => 1180.0,
                'accuracy' => 'observed', 'observed_at_manila' => '2026-12-08 00:05',
            ],
            'as_of' => ['historical_unpaid_summary' => '2026-12-07'],
        ]);

        $this->assertCount(1, $unpaid);
        $this->assertStringContainsString('post-midnight observation, not an exact closing balance', $unpaid[0]['content_text']);
        $this->assertStringContainsString('observed at: 2026-12-08 00:05 Manila time', $unpaid[0]['content_text']);
        $this->assertDatabaseCount('tbl_ai_embeddings', 0);
    }

    public function test_historical_embedding_is_not_ranked_after_its_snapshot_becomes_stale(): void
    {
        config(['assistant.rag_embeddings' => true]);
        AssistantDailySnapshot::factory()->create(['snapshot_date' => '2026-12-07', 'status' => 'stale']);
        $fresh = $this->historicalInventoryRecord();

        $client = Mockery::mock(GeminiClient::class);
        $client->shouldReceive('embedContent')->once()->andReturn([1.0, 0.0]);
        $this->app->instance(GeminiClient::class, $client);

        $retriever = Mockery::mock(AssistantRetrievalService::class);
        $retriever->shouldReceive('retrieve')->once()
            ->withArgs(fn (array $vector, array $candidates, int $limit): bool => $candidates === [])
            ->andReturn([]);
        $this->app->instance(AssistantRetrievalService::class, $retriever);

        $result = app(AssistantEmbeddingRetrievalService::class)->retrieve('Synthetic historical question', [$fresh]);

        $this->assertSame([], $result);
        $this->assertDatabaseHas('tbl_ai_embeddings', ['source_key' => 'historical_inventory_summary:2026-12-07']);
    }

    public function test_historical_embedding_is_ranked_for_a_final_snapshot(): void
    {
        config(['assistant.rag_embeddings' => true]);
        AssistantDailySnapshot::factory()->create(['snapshot_date' => '2026-12-07', 'status' => 'final']);
        $fresh = $this->historicalInventoryRecord();

        $client = Mockery::mock(GeminiClient::class);
        $client->shouldReceive('embedContent')->once()->andReturn([1.0, 0.0]);
        $this->app->instance(GeminiClient::class, $client);

        $retriever = Mockery::mock(AssistantRetrievalService::class);
        $retriever->shouldReceive('retrieve')->once()->andReturn([[
            'source_type' => 'historical_inventory_summary',
            'source_key' => 'historical_inventory_summary:2026-12-07',
            'content_text' => $fresh['content_text'],
            'score' => 0.92,
        ]]);
        $this->app->instance(AssistantRetrievalService::class, $retriever);

        $result = app(AssistantEmbeddingRetrievalService::class)->retrieve('Synthetic historical question', [$fresh]);

        $this->assertCount(1, $result);
        $this->assertSame('historical_inventory_summary:2026-12-07', $result[0]['source_key']);
        $this->assertSame('2026-12-07', $result[0]['reference_date']);
    }

    /** @return array{source_type: string, source_key: string, reference_date: string, content_text: string} */
    private function historicalInventoryRecord(): array
    {
        $content = 'Historical inventory snapshot; date: 2026-12-07; active products: 4; units in stock: 14; stock value: PHP 5750.00; accuracy: reconstructed end-of-day snapshot.';

        Embedding::query()->create([
            'source_type' => 'historical_inventory_summary',
            'source_id' => null,
            'source_key' => 'historical_inventory_summary:2026-12-07',
            'reference_date' => '2026-12-07',
            'content_text' => $content,
            'embedding_vector' => [1.0, 0.0],
            'content_hash' => hash('sha256', $content),
            'embedding_model' => GeminiClient::embeddingIdentity(),
            'embedding_dimensions' => 2,
        ]);

        return [
            'source_type' => 'historical_inventory_summary',
            'source_key' => 'historical_inventory_summary:2026-12-07',
            'reference_date' => '2026-12-07',
            'content_text' => $content,
        ];
    }
}
