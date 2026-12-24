<?php

namespace App\Services\Assistant;

class AssistantStructuredRetrievalService
{
    private const SOURCE_TYPES = [
        'sales_summary' => 'sales_summary',
        'inventory_summary' => 'inventory_summary',
        'unpaid_aggregate' => 'unpaid_summary',
        'historical_inventory_summary' => 'historical_inventory_summary',
        'historical_unpaid_summary' => 'historical_unpaid_summary',
    ];

    /**
     * Skills whose results must remain local-only per the SRS/SDD. Their
     * canonical records are built locally but are never embedded, ranked
     * against an embedding, or handed to Gemini for phrasing.
     */
    private const LOCAL_EVIDENCE_SOURCE_TYPES = [
        'recent_activity' => ['current_activity'],
        'adjustment_totals' => ['stock_adjustments', 'damaged_adjustments'],
        'store_signals' => ['store_signals'],
        'latest_unpaid_sale' => [],
    ];

    public function __construct(
        private AssistantKnowledgeRecordBuilder $recordBuilder,
        private AssistantEmbeddingIndexService $embeddingIndex,
        private AssistantEmbeddingRetrievalService $embeddingRetrieval,
    ) {}

    /**
     * Build the canonical numeric record for a validated, freshly executed tool.
     * Building is local and always available; vector indexing and ranking still
     * require every reviewed sharing gate before an embedding provider is called.
     *
     * @param  array<string, mixed>  $facts
     * @return list<array{source_type: string, source_key: string, reference_date: string, content_text: string}>
     */
    public function retrieve(string $toolName, array $facts, string $query = ''): array
    {
        $sourceType = self::SOURCE_TYPES[$toolName] ?? null;

        if ($sourceType === null || $this->isLocalEvidenceOnly($toolName)) {
            return [];
        }

        $fresh = [];

        foreach ($this->recordBuilder->build($facts) as $record) {
            if ($record['source_type'] === $sourceType) {
                $fresh = [$record];
                break;
            }
        }

        if ($fresh === []) {
            return [];
        }

        $this->embeddingIndex->index($fresh);

        if (trim($query) === '') {
            return $fresh;
        }

        $retrieved = $this->embeddingRetrieval->retrieve($query, $fresh);

        return $retrieved === [] ? $fresh : $retrieved;
    }

    public function isLocalEvidenceOnly(string $toolName): bool
    {
        return array_key_exists($toolName, self::LOCAL_EVIDENCE_SOURCE_TYPES);
    }

    /**
     * Build the aggregate evidence record for a local-only skill. This path
     * never calls the embedding index or retriever, regardless of gate state.
     *
     * @param  array<string, mixed>  $facts
     * @return list<array{source_type: string, source_key: string, reference_date: string, content_text: string}>
     */
    public function retrieveLocalOnly(string $toolName, array $facts): array
    {
        $sourceTypes = self::LOCAL_EVIDENCE_SOURCE_TYPES[$toolName] ?? [];

        if ($sourceTypes === []) {
            return [];
        }

        foreach ($this->recordBuilder->buildLocalOnly($facts) as $record) {
            if (in_array($record['source_type'], $sourceTypes, true)) {
                return [$record];
            }
        }

        return [];
    }
}
