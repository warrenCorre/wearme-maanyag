<?php

namespace App\Services;

use InvalidArgumentException;

class AssistantReportSpec
{
    public const SECTIONS = [
        'inventory_totals', 'active_products', 'low_stock', 'collection_dates',
        'sales_today', 'unpaid_balances', 'best_sellers', 'activity_today',
    ];

    /** @param list<string> $sections */
    private function __construct(public readonly string $format, public readonly array $sections) {}

    /** @param array<string, mixed> $arguments */
    public static function fromArguments(array $arguments): self
    {
        if (count($arguments) !== 2 || ! array_key_exists('format', $arguments) || ! array_key_exists('sections', $arguments)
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

        return new self('pdf', array_values(array_intersect(self::SECTIONS, $arguments['sections'])));
    }

    public static function fromEncoded(string $format, string $sections): self
    {
        $spec = self::fromArguments(['format' => $format, 'sections' => explode(',', $sections)]);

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
