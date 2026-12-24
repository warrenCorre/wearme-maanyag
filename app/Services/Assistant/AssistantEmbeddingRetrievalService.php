<?php

namespace App\Services\Assistant;

use App\Models\AssistantDailySnapshot;
use App\Models\Embedding;
use App\Services\GeminiClient;
use Illuminate\Support\Facades\Log;
use Throwable;

class AssistantEmbeddingRetrievalService
{
    public function __construct(
        private GeminiClient $geminiClient,
        private AssistantRetrievalService $retriever,
    ) {}

    /**
     * Rank stored embeddings against the current screened turn, but only accept
     * candidates whose indexed content still matches a freshly calculated record.
     *
     * @param  list<array{source_type: string, source_key: string, reference_date: string, content_text: string}>  $freshRecords
     * @return list<array{source_type: string, source_key: string, reference_date: string, content_text: string}>
     */
    public function retrieve(string $query, array $freshRecords): array
    {
        if (! $this->enabled() || trim($query) === '' || $freshRecords === []) {
            return [];
        }

        try {
            $queryVector = $this->geminiClient->embedContent($query, 'RETRIEVAL_QUERY');

            if (! $this->validVector($queryVector)) {
                return [];
            }

            $embeddingModel = GeminiClient::embeddingIdentity();
            $freshByKey = [];

            foreach ($freshRecords as $record) {
                $freshByKey[$this->compositeKey($record['source_type'], $record['source_key'])] = $record;
            }

            $stored = Embedding::query()
                ->whereIn('source_type', array_values(array_unique(array_column($freshRecords, 'source_type'))))
                ->whereIn('source_key', array_values(array_unique(array_column($freshRecords, 'source_key'))))
                ->get();

            $candidates = [];

            foreach ($stored as $embedding) {
                $key = $this->compositeKey($embedding->source_type, $embedding->source_key);

                if (! isset($freshByKey[$key])
                    || ! $this->historicalSourceIsUsable($embedding->source_type, $embedding->source_key)
                    || ! $embedding->isFreshFor($freshByKey[$key]['content_text'], $embeddingModel)
                    || ! is_array($embedding->embedding_vector)
                    || count($embedding->embedding_vector) !== count($queryVector)
                    || $embedding->embedding_dimensions !== count($embedding->embedding_vector)
                ) {
                    continue;
                }

                $candidates[] = [
                    'source_type' => $embedding->source_type,
                    'source_key' => $embedding->source_key,
                    'content_text' => $embedding->content_text,
                    'embedding_vector' => $embedding->embedding_vector,
                ];
            }

            $matches = $this->retriever->retrieve($queryVector, $candidates, 1);

            if ($matches === [] || $matches[0]['score'] < (float) config('assistant.rag_min_score', 0.55)) {
                return [];
            }

            $match = $matches[0];
            $fresh = $freshByKey[$this->compositeKey($match['source_type'], $match['source_key'])];

            return [[
                'source_type' => $match['source_type'],
                'source_key' => $match['source_key'],
                'reference_date' => $fresh['reference_date'],
                'content_text' => $match['content_text'],
            ]];
        } catch (Throwable $exception) {
            Log::warning('Assistant embedding retrieval failed', [
                'stage' => 'embedding_retrieval',
                'exception' => $exception::class,
            ]);

            return [];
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

    /**
     * Stale embedding deletion is best effort, so retrieval independently
     * rejects historical candidates unless the dated snapshot is still final.
     */
    private function historicalSourceIsUsable(string $sourceType, string $sourceKey): bool
    {
        if (! in_array($sourceType, ['historical_inventory_summary', 'historical_unpaid_summary'], true)) {
            return true;
        }

        $prefix = $sourceType.':';

        if (! str_starts_with($sourceKey, $prefix)) {
            return false;
        }

        $date = substr($sourceKey, strlen($prefix));

        if (preg_match('/\A\d{4}-\d{2}-\d{2}\z/D', $date) !== 1) {
            return false;
        }

        return AssistantDailySnapshot::query()->final()->forDate($date)->exists();
    }

    private function compositeKey(string $sourceType, string $sourceKey): string
    {
        return $sourceType."\0".$sourceKey;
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
