<?php

namespace App\Services\Assistant;

use App\Models\Embedding;
use App\Services\GeminiClient;
use Illuminate\Support\Facades\Log;
use Throwable;

class AssistantEmbeddingIndexService
{
    /**
     * Only reviewed aggregate summaries may ever reach the embedding provider.
     * Local-only activity, adjustment, signal, and individual-sale records are excluded.
     *
     * @var list<string>
     */
    private const EMBEDDABLE_SOURCE_TYPES = [
        'sales_summary',
        'inventory_summary',
        'unpaid_summary',
        'historical_inventory_summary',
        'historical_unpaid_summary',
    ];

    public function __construct(private GeminiClient $geminiClient) {}

    /**
     * Store canonical numeric summaries as embeddings for later reviewed retrieval.
     * This is best effort: a provider or storage failure never blocks a store answer.
     *
     * @param  list<array{source_type: string, source_key: string, reference_date: string, content_text: string}>  $records
     */
    public function index(array $records): void
    {
        if (! $this->enabled()) {
            return;
        }

        $embeddingModel = GeminiClient::embeddingIdentity();

        foreach ($records as $record) {
            if (! in_array($record['source_type'], self::EMBEDDABLE_SOURCE_TYPES, true)) {
                continue;
            }

            try {
                $existing = Embedding::query()
                    ->where('source_type', $record['source_type'])
                    ->where('source_key', $record['source_key'])
                    ->first();

                if ($existing !== null && $existing->isFreshFor($record['content_text'], $embeddingModel)) {
                    continue;
                }

                $vector = $this->geminiClient->embedContent($record['content_text']);

                if (! $this->validVector($vector)) {
                    continue;
                }

                Embedding::query()->updateOrCreate(
                    [
                        'source_type' => $record['source_type'],
                        'source_key' => $record['source_key'],
                    ],
                    [
                        'source_id' => null,
                        'reference_date' => $record['reference_date'],
                        'content_text' => $record['content_text'],
                        'embedding_vector' => array_values($vector),
                        'content_hash' => hash('sha256', $record['content_text']),
                        'embedding_model' => $embeddingModel,
                        'embedding_dimensions' => count($vector),
                    ],
                );
            } catch (Throwable $exception) {
                Log::warning('Assistant embedding index failed', [
                    'stage' => 'embedding_index',
                    'exception' => $exception::class,
                ]);
            }
        }
    }

    private function enabled(): bool
    {
        return config('services.gemini.allow_conversation', false)
            && config('services.gemini.allow_store_data', false)
            && config('assistant.send_store_results_to_gemini', false)
            && config('assistant.store_sharing_reviewed', false)
            && config('assistant.rag_embeddings', false);
    }

    private function validVector(mixed $vector): bool
    {
        if (! is_array($vector) || $vector === [] || ! array_is_list($vector)) {
            return false;
        }

        foreach ($vector as $component) {
            if ((! is_int($component) && ! is_float($component)) || ! is_finite((float) $component)) {
                return false;
            }
        }

        return true;
    }
}
