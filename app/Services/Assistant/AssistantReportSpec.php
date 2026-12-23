<?php

namespace App\Services\Assistant;

use DateTimeImmutable;
use InvalidArgumentException;

class AssistantReportSpec
{
    public const SECTIONS = [
        'inventory_totals', 'active_products', 'low_stock', 'collection_dates',
        'sales_today', 'unpaid_balances', 'best_sellers', 'activity_today',
        'stock_adjustments', 'damaged_adjustments', 'store_signals',
    ];

    public const HISTORICAL_INVENTORY_SECTIONS = ['inventory_totals', 'active_products', 'low_stock', 'collection_dates'];

    /** @param list<string> $sections */
    private function __construct(public readonly string $format, public readonly array $sections, public readonly ?string $asOf) {}

    /** @param array<string, mixed> $arguments */
    public static function fromArguments(array $arguments): self
    {
        if (count($arguments) < 2 || count($arguments) > 3
            || array_diff(array_keys($arguments), ['format', 'sections', 'as_of']) !== []
            || ! array_key_exists('format', $arguments) || ! array_key_exists('sections', $arguments)
            || $arguments['format'] !== 'pdf'
            || ! is_array($arguments['sections'])
            || ! array_is_list($arguments['sections'])
            || $arguments['sections'] === []
            || count($arguments['sections']) > count(self::SECTIONS)
            || count(array_filter($arguments['sections'], 'is_string')) !== count($arguments['sections'])
            || count(array_unique($arguments['sections'])) !== count($arguments['sections'])
            || array_diff($arguments['sections'], self::SECTIONS) !== []) {
            throw new InvalidArgumentException('Unsupported report specification.');
        }

        $asOf = $arguments['as_of'] ?? null;
        if ($asOf !== null) {
            $date = is_string($asOf) ? DateTimeImmutable::createFromFormat('!Y-m-d', $asOf) : false;
            if ($date === false || $date->format('Y-m-d') !== $asOf
                || $asOf >= today('Asia/Manila')->toDateString()
                || array_diff($arguments['sections'], self::HISTORICAL_INVENTORY_SECTIONS) !== []) {
                throw new InvalidArgumentException('Unsupported historical report specification.');
            }
        }

        return new self('pdf', array_values(array_intersect(self::SECTIONS, $arguments['sections'])), $asOf);
    }

    public static function fromEncoded(string $format, string $sections, ?string $asOf = null): self
    {
        $arguments = ['format' => $format, 'sections' => explode(',', $sections)];
        if ($asOf !== null) {
            $arguments['as_of'] = $asOf;
        }
        $spec = self::fromArguments($arguments);

        if ($spec->encodedSections() !== $sections) {
            throw new InvalidArgumentException('Unsupported report specification.');
        }

        return $spec;
    }

    public function encodedSections(): string
    {
        return implode(',', $this->sections);
    }
}
