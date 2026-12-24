<?php

namespace App\Services\Assistant;

use App\Models\InventoryAdjustment;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class AssistantDamagedAdjustmentService
{
    /**
     * @return array{message: string, totals: array{period: string, period_start: ?string, adjustment_count: int, removed_units: int}}
     */
    public function report(?string $period = null, ?CarbonInterface $referenceDate = null): array
    {
        $measure = $this->measure($period, $referenceDate);

        return [
            'message' => sprintf(
                'You recorded **%d damaged-item %s**, removing **%d %s** from stock %s. Reasons and product details are not shown.',
                $measure['adjustment_count'],
                $measure['adjustment_count'] === 1 ? 'adjustment' : 'adjustments',
                $measure['removed_units'],
                $measure['removed_units'] === 1 ? 'item' : 'items',
                $measure['scope'] === 'all time' ? 'across all recorded time' : $measure['scope'],
            ),
            'totals' => [
                'period' => $measure['period'],
                'period_start' => $measure['period_start'],
                'adjustment_count' => $measure['adjustment_count'],
                'removed_units' => $measure['removed_units'],
            ],
        ];
    }

    public function answer(?string $period = null, ?CarbonInterface $referenceDate = null): string
    {
        return $this->report($period, $referenceDate)['message'];
    }

    /**
     * @return array{period: string, period_start: ?string, scope: string, adjustment_count: int, removed_units: int}
     */
    private function measure(?string $period, ?CarbonInterface $referenceDate): array
    {
        $query = InventoryAdjustment::query()
            ->where('direction', 'decrease')
            ->where('reason_kind', 'damaged');

        $scope = 'all time';
        $periodLabel = 'all_time';
        $periodStart = null;

        if (in_array($period, ['daily', 'monthly', 'weekly', 'yearly'], true)) {
            $date = CarbonImmutable::instance($referenceDate ?? CarbonImmutable::now('Asia/Manila'))
                ->setTimezone('Asia/Manila');
            $start = match ($period) {
                'daily' => $date->startOfDay(),
                'weekly' => $date->startOfWeek(CarbonImmutable::MONDAY),
                'yearly' => $date->startOfYear(),
                default => $date->startOfMonth(),
            };
            $end = match ($period) {
                'daily' => $start->addDay(),
                'weekly' => $start->addWeek(),
                'yearly' => $start->addYear(),
                default => $start->addMonth(),
            };
            $query->where('created_at', '>=', $start->utc()->format('Y-m-d H:i:s'))
                ->where('created_at', '<', $end->utc()->format('Y-m-d H:i:s'));
            $scope = match ($period) {
                'daily' => 'during '.$start->format('F j, Y'),
                'weekly' => 'during week of '.$start->format('F j, Y'),
                'yearly' => 'during '.$start->year,
                default => 'during '.$date->format('F Y'),
            };
            $periodLabel = $period;
            $periodStart = $start->toDateString();
        }

        $totals = $query
            ->toBase()
            ->selectRaw('COUNT(*) as adjustment_count, COALESCE(SUM(quantity), 0) as removed_units')
            ->first();

        return [
            'period' => $periodLabel,
            'period_start' => $periodStart,
            'scope' => $scope,
            'adjustment_count' => (int) $totals->adjustment_count,
            'removed_units' => (int) $totals->removed_units,
        ];
    }
}
