<?php

namespace App\Services;

/**
 * Sales, payments and refunds are added up in whole cents, so no centavo is lost to decimals.
 */
class Money
{
    /** From a price or a money column, such as "650.00", to 65000. */
    public static function toCents(string|int|float|null $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    /** From 65000 to "650.00", as the money columns hold it. */
    public static function fromCents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
