<?php

namespace App\Services\Assistant;

use App\Models\InventoryAdjustment;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class AssistantStockAdjustmentService
{
    /**
     * @return array{message: string, totals: array{period: string, period_start: ?string, increase_count: int, units_added: int, decrease_count: int, units_removed: int}}
     */
    public function report(?string $period = null, ?CarbonInterface $referenceDate = null): array
    {
        $measure = $this->measure($period, $referenceDate);

        return [
            'message' => sprintf(
                'Not counting sales, you adjusted stock up **%d %s** (**%d %s** added) and down **%d %s** (**%d %s** removed) %s. Reasons and product details are not shown.',
                $measure['increase_count'],
                $measure['increase_count'] === 1 ? 'time' : 'times',
                $measure['units_added'],
                $measure['units_added'] === 1 ? 'item' : 'items',
                $measure['decrease_count'],
                $measure['decrease_count'] === 1 ? 'time' : 'times',
                $measure['units_removed'],
                $measure['units_removed'] === 1 ? 'item' : 'items',
                $measure['scope'] === 'all time' ? 'across all recorded time' : $measure['scope'],
            ),
            'totals' => [
                'period' => $measure['period'],
                'period_start' => $measure['period_start'],
                'increase_count' => $measure['increase_count'],
                'units_added' => $measure['units_added'],
                'decrease_count' => $measure['decrease_count'],
                'units_removed' => $measure['units_removed'],
            ],
        ];
    }

    public function answer(?string $period = null, ?CarbonInterface $referenceDate = null): string
    {
        return $this->report($period, $referenceDate)['message'];
    }

    /**
     * @return array{period: string, period_start: ?string, scope: string, increase_count: int, units_added: int, decrease_count: int, units_removed: int}
     */
    private function measure(?string $period, ?CarbonInterface $referenceDate): array
    {
        $query = InventoryAdjustment::query()->whereNotIn('reason_kind', InventoryAdjustment::SALE_REVERSALS);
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
            ->selectRaw("COUNT(CASE WHEN direction = 'increase' THEN 1 END) as increase_count")
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'increase' THEN quantity ELSE 0 END), 0) as units_added")
            ->selectRaw("COUNT(CASE WHEN direction = 'decrease' THEN 1 END) as decrease_count")
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'decrease' THEN quantity ELSE 0 END), 0) as units_removed")
            ->first();

        return [
            'period' => $periodLabel,
            'period_start' => $periodStart,
            'scope' => $scope,
            'increase_count' => (int) $totals->increase_count,
            'units_added' => (int) $totals->units_added,
            'decrease_count' => (int) $totals->decrease_count,
            'units_removed' => (int) $totals->units_removed,
        ];
    }
}
