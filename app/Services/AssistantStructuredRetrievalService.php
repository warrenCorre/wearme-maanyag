<?php

namespace App\Services;

class AssistantStructuredRetrievalService
{
    private const SOURCE_TYPES = [
        'sales_summary' => 'sales_summary',
        'inventory_summary' => 'inventory_summary',
        'unpaid_aggregate' => 'unpaid_summary',
    ];

    public function __construct(private AssistantKnowledgeRecordBuilder $recordBuilder) {}

    /**
     * Retrieve only the canonical numeric record for a validated, freshly executed tool.
     *
     * @param  array<string, mixed>  $facts
     * @return list<array{source_type: string, source_key: string, reference_date: string, content_text: string}>
     */
    public function retrieve(string $toolName, array $facts): array
    {
        $sourceType = self::SOURCE_TYPES[$toolName] ?? null;

        if ($sourceType === null
            || ! config('services.gemini.allow_conversation', false)
            || ! config('services.gemini.allow_store_data', false)
            || ! config('assistant.send_store_results_to_gemini', false)
            || ! config('assistant.paid_tier_reviewed', false)) {
            return [];
        }

        foreach ($this->recordBuilder->build($facts) as $record) {
            if ($record['source_type'] === $sourceType) {
                return [$record];
            }
        }

        return [];
    }
}
