<?php

namespace App\Services;

/** How a report writes its figures as text, the same in every PDF and Word file. */
class ReportValue
{
    public const LEFT_ALIGNED = ['text', 'date', 'datetime', 'status'];

    /** @var array<string, array{string, string}> The ink and the fill of each stock status. */
    public const STATUS_COLOURS = ['Out of stock' => ['B91C1C', 'FEE2E2'], 'Low stock' => ['92400E', 'FEF3C7'], 'Available' => ['065F46', 'D1FAE5']];

    public static function show(mixed $value, string $format): string
    {
        return match ($format) {
            'money' => '₱'.number_format((float) $value, 2),
            'count' => number_format((int) $value),
            'percent' => $value.'%',
            'money_change' => ($value > 0 ? '+' : ($value < 0 ? '-' : '')).'₱'.number_format(abs((float) $value), 2),
            'count_change' => ($value > 0 ? '+' : '').number_format((int) $value),
            'percent_change' => ($value > 0 ? '+' : '').$value.'%',
            default => (string) $value,
        };
    }
}
