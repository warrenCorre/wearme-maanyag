<?php

namespace Tests\Unit;

use App\Services\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    /** @return array<string, array{0: string|int|float|null, 1: int, 2: string}> */
    public static function amounts(): array
    {
        return [
            'a price' => ['650.00', 65000, '650.00'],
            'one centavo' => ['0.01', 1, '0.01'],
            'a decimal that is not exact' => [0.1 + 0.2, 30, '0.30'],
            'a price that would lose a centavo without rounding' => ['1.15', 115, '1.15'],
            'the most a column holds' => ['99999999.99', 9_999_999_999, '99999999.99'],
            'whole pesos' => [190, 19000, '190.00'],
            'nothing typed' => [null, 0, '0.00'],
        ];
    }

    #[DataProvider('amounts')]
    public function test_pesos_become_whole_cents_and_come_back_the_same(string|int|float|null $pesos, int $cents, string $column): void
    {
        $this->assertSame($cents, Money::toCents($pesos));
        $this->assertSame($column, Money::fromCents($cents));
    }
}
