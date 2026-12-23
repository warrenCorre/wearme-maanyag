<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Validation\ValidationException;

/**
 * Checks that a paid sale and an unpaid sale share before they are saved.
 */
class SaleLineChecks
{
    /** The most a money column holds: ₱99,999,999.99. */
    private const MAX_TOTAL_CENTS = 9_999_999_999;

    /**
     * The person agreed on the price they saw. When it has changed since the form was opened, nothing is
     * saved: they are told, and the reloaded form shows the new price. A form without the price still works.
     *
     * @param  list<array{product: Product, expected_price: string|int|float|null}>  $lines  Products locked for this sale.
     */
    public static function rejectChangedPrices(array $lines, string $field): void
    {
        $messages = [];

        foreach ($lines as ['product' => $product, 'expected_price' => $expectedPrice]) {
            if ($expectedPrice !== null && round((float) $expectedPrice, 2) !== round((float) $product->price, 2)) {
                $messages[] = sprintf(
                    'The price of %s changed from ₱%s to ₱%s. Check the new total, then save again.',
                    $product->product_name, number_format((float) $expectedPrice, 2), number_format((float) $product->price, 2),
                );
            }
        }

        if ($messages !== []) {
            throw ValidationException::withMessages([$field => $messages]);
        }
    }

    public static function rejectTooLargeTotal(int $totalCents, string $field): void
    {
        if ($totalCents > self::MAX_TOTAL_CENTS) {
            throw ValidationException::withMessages([
                $field => 'The total is too large to record. One sale can be up to ₱99,999,999.99. Lower the quantity.',
            ]);
        }
    }
}
