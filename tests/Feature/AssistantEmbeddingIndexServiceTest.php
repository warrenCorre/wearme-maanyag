<?php

namespace Tests\Feature;

use App\Models\Embedding;
use App\Services\Assistant\AssistantEmbeddingIndexService;
use App\Services\GeminiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class AssistantEmbeddingIndexServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gemini.allow_conversation' => true,
            'services.gemini.allow_store_data' => true,
            'services.gemini.embedding_model' => 'gemini-embedding-001',
            'assistant.send_store_results_to_gemini' => true,
            'assistant.store_sharing_reviewed' => true,
            'assistant.rag_embeddings' => true,
        ]);
    }

    public function test_it_indexes_a_fresh_canonical_record_only_after_every_gate_is_enabled(): void
    {
        $record = $this->record();
        $client = Mockery::mock(GeminiClient::class);
        $client->shouldReceive('embedContent')->once()->with($record['content_text'])->andReturn([0.25, 0.75]);
        $this->app->instance(GeminiClient::class, $client);

        app(AssistantEmbeddingIndexService::class)->index([$record]);

        $stored = Embedding::query()->sole();

        $this->assertSame('sales_summary', $stored->source_type);
        $this->assertSame('sales_summary:monthly:2026-11-01', $stored->source_key);
        $this->assertNull($stored->source_id);
        $this->assertSame('2026-12-07', $stored->reference_date->toDateString());
        $this->assertSame($record['content_text'], $stored->content_text);
        $this->assertSame([0.25, 0.75], $stored->embedding_vector);
        $this->assertSame(hash('sha256', $record['content_text']), $stored->content_hash);
        $this->assertSame('gemini-embedding-001#task-v2', $stored->embedding_model);
        $this->assertSame(2, $stored->embedding_dimensions);
    }

    public function test_it_skips_an_unchanged_record_without_calling_the_provider(): void
    {
        $record = $this->record();

        Embedding::query()->create([
            'source_type' => $record['source_type'],
            'source_id' => null,
            'source_key' => $record['source_key'],
            'reference_date' => $record['reference_date'],
            'content_text' => $record['content_text'],
            'embedding_vector' => [1.0, 0.0],
            'content_hash' => hash('sha256', $record['content_text']),
            'embedding_model' => 'gemini-embedding-001#task-v2',
            'embedding_dimensions' => 2,
        ]);

        $client = Mockery::mock(GeminiClient::class);
        $client->shouldNotReceive('embedContent');
        $this->app->instance(GeminiClient::class, $client);

        app(AssistantEmbeddingIndexService::class)->index([$record]);

        $this->assertDatabaseCount('tbl_ai_embeddings', 1);
    }

    public function test_it_refreshes_a_changed_record_in_place(): void
    {
        $record = $this->record();

        Embedding::query()->create([
            'source_type' => $record['source_type'],
            'source_id' => null,
            'source_key' => $record['source_key'],
            'reference_date' => '2026-12-06',
            'content_text' => 'Old aggregate summary.',
            'embedding_vector' => [0.0, 1.0],
            'content_hash' => hash('sha256', 'Old aggregate summary.'),
            'embedding_model' => 'gemini-embedding-001#task-v2',
            'embedding_dimensions' => 2,
        ]);

        $client = Mockery::mock(GeminiClient::class);
        $client->shouldReceive('embedContent')->once()->with($record['content_text'])->andReturn([0.6, 0.8]);
        $this->app->instance(GeminiClient::class, $client);

        app(AssistantEmbeddingIndexService::class)->index([$record]);

        $stored = Embedding::query()->sole();

        $this->assertSame($record['content_text'], $stored->content_text);
        $this->assertSame([0.6, 0.8], $stored->embedding_vector);
        $this->assertSame(hash('sha256', $record['content_text']), $stored->content_hash);
        $this->assertSame('2026-12-07', $stored->reference_date->toDateString());
        $this->assertTrue($stored->isFreshFor($record['content_text'], 'gemini-embedding-001#task-v2'));
    }

    public function test_vectors_from_the_old_request_shape_are_re_embedded(): void
    {
        $record = $this->record();

        Embedding::query()->create([
            'source_type' => $record['source_type'],
            'source_id' => null,
            'source_key' => $record['source_key'],
            'reference_date' => '2026-12-07',
            'content_text' => $record['content_text'],
            'embedding_vector' => [1.0, 0.0],
            'content_hash' => hash('sha256', $record['content_text']),
            'embedding_model' => 'gemini-embedding-001',
            'embedding_dimensions' => 2,
        ]);

        $client = Mockery::mock(GeminiClient::class);
        $client->shouldReceive('embedContent')->once()->with($record['content_text'])->andReturn([0.6, 0.8]);
        $this->app->instance(GeminiClient::class, $client);

        app(AssistantEmbeddingIndexService::class)->index([$record]);

        $stored = Embedding::query()->sole();
        $this->assertSame([0.6, 0.8], $stored->embedding_vector);
        $this->assertSame('gemini-embedding-001#task-v2', $stored->embedding_model);
    }

    public function test_it_writes_nothing_when_any_reviewed_gate_is_off(): void
    {
        $gates = [
            'services.gemini.allow_conversation',
            'services.gemini.allow_store_data',
            'assistant.send_store_results_to_gemini',
            'assistant.store_sharing_reviewed',
            'assistant.rag_embeddings',
        ];

        foreach ($gates as $gate) {
            config([
                'services.gemini.allow_conversation' => true,
                'services.gemini.allow_store_data' => true,
                'assistant.send_store_results_to_gemini' => true,
                'assistant.store_sharing_reviewed' => true,
                'assistant.rag_embeddings' => true,
                $gate => false,
            ]);

            $client = Mockery::mock(GeminiClient::class);
            $client->shouldNotReceive('embedContent');
            $this->app->instance(GeminiClient::class, $client);

            app(AssistantEmbeddingIndexService::class)->index([$this->record()]);

            $this->assertSame(0, Embedding::query()->count(), "Gate {$gate} should disable indexing.");
        }
    }

    public function test_it_skips_invalid_vectors_and_provider_failures_without_throwing(): void
    {
        $client = Mockery::mock(GeminiClient::class);
        $client->shouldReceive('embedContent')->once()->andReturn([]);
        $client->shouldReceive('embedContent')->once()->andThrow(new RuntimeException('Synthetic provider failure'));
        $this->app->instance(GeminiClient::class, $client);

        app(AssistantEmbeddingIndexService::class)->index([
            $this->record(),
            $this->record('sales_summary:monthly:2026-10-01', 'Synthetic monthly aggregate for October.'),
        ]);

        $this->assertDatabaseCount('tbl_ai_embeddings', 0);
    }

    public function test_it_never_embeds_local_only_activity_adjustment_signal_or_individual_sale_records(): void
    {
        $sales = $this->record();
        $client = Mockery::mock(GeminiClient::class);
        $client->shouldReceive('embedContent')->once()->with($sales['content_text'])->andReturn([1.0, 0.0]);
        $this->app->instance(GeminiClient::class, $client);

        app(AssistantEmbeddingIndexService::class)->index([
            [
                'source_type' => 'current_activity',
                'source_key' => 'current_activity:2026-12-07',
                'reference_date' => '2026-12-07',
                'content_text' => 'Current activity summary; synthetic local aggregate.',
            ],
            [
                'source_type' => 'stock_adjustments',
                'source_key' => 'stock_adjustments:all_time',
                'reference_date' => '2026-12-07',
                'content_text' => 'Stock adjustment totals; synthetic local aggregate.',
            ],
            [
                'source_type' => 'damaged_adjustments',
                'source_key' => 'damaged_adjustments:all_time',
                'reference_date' => '2026-12-07',
                'content_text' => 'Damaged adjustment totals; synthetic local aggregate.',
            ],
            [
                'source_type' => 'store_signals',
                'source_key' => 'store_signals:2026-12-07',
                'reference_date' => '2026-12-07',
                'content_text' => 'Store signals; synthetic local aggregate.',
            ],
            [
                'source_type' => 'latest_unpaid_sale',
                'source_key' => 'latest_unpaid_sale:1',
                'reference_date' => '2026-12-07',
                'content_text' => 'Synthetic individual unpaid sale detail.',
            ],
            $sales,
        ]);

        $stored = Embedding::query()->sole();

        $this->assertSame('sales_summary', $stored->source_type);
        $this->assertDatabaseCount('tbl_ai_embeddings', 1);
    }

    /**
     * @return array{source_type: string, source_key: string, reference_date: string, content_text: string}
     */
    private function record(string $sourceKey = 'sales_summary:monthly:2026-11-01', string $content = 'Synthetic monthly aggregate for November.'): array
    {
        return [
            'source_type' => 'sales_summary',
            'source_key' => $sourceKey,
            'reference_date' => '2026-12-07',
            'content_text' => $content,
        ];
    }
}
