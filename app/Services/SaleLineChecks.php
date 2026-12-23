<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

/**
 * Checks that a paid sale and an unpaid sale share before they are saved.
 */
class SaleLineChecks
{
    /** The most a money column holds: ₱99,999,999.99. */
    private const MAX_TOTAL_CENTS = 9_999_999_999;

    public static function rejectTooLargeTotal(int $totalCents, string $field): void
    {
        if ($totalCents > self::MAX_TOTAL_CENTS) {
            throw ValidationException::withMessages([
                $field => 'The total is too large to record. One sale can be up to ₱99,999,999.99. Lower the quantity.',
            ]);
        }
    }
}
