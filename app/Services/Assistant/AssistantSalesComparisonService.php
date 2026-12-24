<?php

namespace App\Services\Assistant;

use App\Models\SalesTransaction;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class AssistantSalesComparisonService
{
    /**
     * @return array{current: array{transactions: int, amount: float, label: string, days: int}, previous: array{transactions: int, amount: float, label: string, days: int}, amount_difference: float|null}
     */
    public function compare(CarbonInterface $referenceDate): array
    {
        $today = CarbonImmutable::instance($referenceDate)->setTimezone('Asia/Manila');
        $currentStart = $today->startOfMonth()->startOfDay();
        $previousStart = $currentStart->subMonth();
        $previousDays = min($today->day, $previousStart->daysInMonth);

        $current = $this->aggregate($currentStart, $today->startOfDay()->addDay(), $today->day);
        $previous = $this->aggregate($previousStart, $previousStart->addDays($previousDays), $previousDays);

        return [
            'current' => $current,
            'previous' => $previous,
            'amount_difference' => $today->day === $previousDays
                ? round($current['amount'] - $previous['amount'], 2) : null,
        ];
    }

    /**
     * @return array{transactions: int, amount: float, label: string, days: int}
     */
    private function aggregate(CarbonImmutable $start, CarbonImmutable $end, int $days): array
    {
        $sales = SalesTransaction::query()
            ->where('transaction_date', '>=', $start->utc()->format('Y-m-d H:i:s'))
            ->where('transaction_date', '<', $end->utc()->format('Y-m-d H:i:s'))
            ->selectRaw('COUNT(*) as transaction_count')
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total_sales')
            ->first();

        return [
            'transactions' => (int) $sales->transaction_count,
            'amount' => (float) $sales->total_sales,
            'label' => $start->format('F').' 1'.($days > 1 ? '–'.$days : '').', '.$start->year,
            'days' => $days,
        ];
    }
}
