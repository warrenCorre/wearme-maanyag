<?php

namespace Tests\Feature;

use App\Models\Embedding;
use App\Services\Assistant\AssistantEmbeddingRetrievalService;
use App\Services\GeminiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class AssistantEmbeddingRetrievalServiceTest extends TestCase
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
            'assistant.rag_min_score' => 0.55,
        ]);
    }

    public function test_it_returns_a_stored_record_that_still_matches_fresh_content(): void
    {
        $record = $this->record();
        $this->storeEmbedding($record, [1.0, 0.0]);

        $client = Mockery::mock(GeminiClient::class);
        $client->shouldReceive('embedContent')->once()->with('Synthetic monthly sales question', 'RETRIEVAL_QUERY')->andReturn([1.0, 0.0]);
        $this->app->instance(GeminiClient::class, $client);

        $results = app(AssistantEmbeddingRetrievalService::class)->retrieve('Synthetic monthly sales question', [$record]);

        $this->assertSame([$record], $results);
    }

    public function test_it_rejects_stale_content_model_dimension_and_score_mismatches(): void
    {
        $client = Mockery::mock(GeminiClient::class);
        $client->shouldReceive('embedContent')->andReturn([1.0, 0.0]);
        $this->app->instance(GeminiClient::class, $client);

        $retrieval = app(AssistantEmbeddingRetrievalService::class);

        $stale = $this->record();
        $this->storeEmbedding($stale, [1.0, 0.0], content: 'Old aggregate summary.');

        $modelMismatch = $this->record('sales_summary:monthly:2026-10-01');
        $this->storeEmbedding($modelMismatch, [1.0, 0.0], model: 'another-embedding-model');

        $dimensionMismatch = $this->record('sales_summary:monthly:2026-09-01');
        $this->storeEmbedding($dimensionMismatch, [1.0, 0.0, 0.0], dimensions: 3);

        $this->assertSame([], $retrieval->retrieve('Synthetic monthly sales question', [$stale]));
        $this->assertSame([], $retrieval->retrieve('Synthetic monthly sales question', [$modelMismatch]));
        $this->assertSame([], $retrieval->retrieve('Synthetic monthly sales question', [$dimensionMismatch]));
    }

    public function test_it_rejects_an_unrelated_query_and_a_score_below_the_threshold(): void
    {
        $record = $this->record();
        $this->storeEmbedding($record, [0.5, 0.8660254037844386]);

        $client = Mockery::mock(GeminiClient::class);
        $client->shouldReceive('embedContent')->andReturn([1.0, 0.0]);
        $this->app->instance(GeminiClient::class, $client);

        config(['assistant.rag_min_score' => 0.6]);

        $this->assertSame([], app(AssistantEmbeddingRetrievalService::class)->retrieve('Synthetic unrelated question', [$record]));
    }

    public function test_it_rejects_a_record_that_is_not_part_of_the_fresh_set(): void
    {
        $stored = $this->record('sales_summary:monthly:2026-10-01');
        $this->storeEmbedding($stored, [1.0, 0.0]);

        $fresh = $this->record('sales_summary:monthly:2026-11-01');

        $client = Mockery::mock(GeminiClient::class);
        $client->shouldReceive('embedContent')->once()->andReturn([1.0, 0.0]);
        $this->app->instance(GeminiClient::class, $client);

        $this->assertSame([], app(AssistantEmbeddingRetrievalService::class)->retrieve('Synthetic monthly sales question', [$fresh]));
    }

    public function test_it_returns_nothing_without_a_query_or_when_any_gate_is_off(): void
    {
        $record = $this->record();
        $this->storeEmbedding($record, [1.0, 0.0]);

        $client = Mockery::mock(GeminiClient::class);
        $client->shouldNotReceive('embedContent');
        $this->app->instance(GeminiClient::class, $client);

        $retrieval = app(AssistantEmbeddingRetrievalService::class);

        $this->assertSame([], $retrieval->retrieve('', [$record]));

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

            $this->assertSame([], $retrieval->retrieve('Synthetic monthly sales question', [$record]), "Gate {$gate} should disable retrieval.");
        }
    }

    public function test_it_swallows_provider_failures(): void
    {
        $record = $this->record();
        $this->storeEmbedding($record, [1.0, 0.0]);

        $client = Mockery::mock(GeminiClient::class);
        $client->shouldReceive('embedContent')->once()->andThrow(new RuntimeException('Synthetic provider failure'));
        $this->app->instance(GeminiClient::class, $client);

        $this->assertSame([], app(AssistantEmbeddingRetrievalService::class)->retrieve('Synthetic monthly sales question', [$record]));
    }

    /**
     * @return array{source_type: string, source_key: string, reference_date: string, content_text: string}
     */
    private function record(string $sourceKey = 'sales_summary:monthly:2026-11-01'): array
    {
        return [
            'source_type' => 'sales_summary',
            'source_key' => $sourceKey,
            'reference_date' => '2026-12-07',
            'content_text' => 'Synthetic monthly aggregate for November.',
        ];
    }

    /**
     * @param  array{source_type: string, source_key: string, reference_date: string, content_text: string}  $record
     * @param  array<int, int|float>  $vector
     */
    private function storeEmbedding(
        array $record,
        array $vector,
        ?string $content = null,
        ?string $model = null,
        ?int $dimensions = null,
    ): void {
        $content = $content ?? $record['content_text'];
        $dimensions = $dimensions ?? count($vector);

        Embedding::query()->create([
            'source_type' => $record['source_type'],
            'source_id' => null,
            'source_key' => $record['source_key'],
            'reference_date' => $record['reference_date'],
            'content_text' => $content,
            'embedding_vector' => $vector,
            'content_hash' => hash('sha256', $content),
            'embedding_model' => $model ?? 'gemini-embedding-001#task-v2',
            'embedding_dimensions' => $dimensions,
        ]);
    }
}
