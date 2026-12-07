<?php

namespace App\Services;

class AssistantStructuredRetrievalService
{
    private const SOURCE_TYPES = [
        'sales_summary' => 'sales_summary',
        'inventory_summary' => 'inventory_summary',
        'unpaid_aggregate' => 'unpaid_summary',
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

        if ($sourceType === null) {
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
}
