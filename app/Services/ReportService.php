<?php

namespace App\Services;

use App\Models\InventoryAdjustment;
use App\Models\Product;
use App\Models\SalesTransaction;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\ValidationException;

class ReportService
{
    public function __construct(private DashboardService $dashboardService) {}

    public function salesReport(string $period, CarbonInterface $date): array
    {
        [$start, $end] = $this->resolveRange($period, $date);
        [$utcStart, $utcEnd] = $this->salesRangeUtc($period, $date);

        $summary = SalesTransaction::query()
            ->where('transaction_date', '>=', $utcStart)
            ->where('transaction_date', '<', $utcEnd)
            ->selectRaw('COUNT(*) as transaction_count')
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total_sales')
            ->selectRaw('COALESCE(AVG(total_amount), 0) as average_sale')
            ->first();

        return [
            'period' => $period,
            'start' => $start,
            'end' => $end->subSecond(),
            'summary' => [
                'transaction_count' => (int) $summary->transaction_count,
                'total_sales' => (float) $summary->total_sales,
                'average_sale' => (float) $summary->average_sale,
            ],
            'chart' => $this->salesSeries($period, $start, $end),
            'rows' => $this->salesRows($period, $start, $end),
        ];
    }

    /**
     * Daily totals for the days ending on the given Manila date, for the on-screen trend chart.
     *
     * @return array{labels: array<int, string>, totals: array<int, float>}
     */
    public function trailingDaysSeries(CarbonInterface $date, int $days = 7): array
    {
        $end = CarbonImmutable::instance($date)->setTimezone('Asia/Manila')->startOfDay()->addDay();
        $start = $end->subDays($days);

        $rows = SalesTransaction::query()
            ->where('transaction_date', '>=', $start->utc()->format('Y-m-d H:i:s'))
            ->where('transaction_date', '<', $end->utc()->format('Y-m-d H:i:s'))
            ->selectRaw('DATE('.$this->manilaTransactionDateExpression().') as sale_day')
            ->selectRaw('SUM(total_amount) as day_total')
            ->groupBy('sale_day')
            ->pluck('day_total', 'sale_day');

        $labels = [];
        $totals = [];
        for ($day = $start; $day->lt($end); $day = $day->addDay()) {
            $labels[] = $day->format('M j');
            $totals[] = (float) ($rows[$day->toDateString()] ?? 0);
        }

        return ['labels' => $labels, 'totals' => $totals];
    }

    /** @return array{0: string, 1: string} inclusive UTC start, exclusive UTC end */
    public function salesRangeUtc(string $period, CarbonInterface $date): array
    {
        [$start, $end] = $this->resolveRange($period, $date);

        return [$start->utc()->format('Y-m-d H:i:s'), $end->utc()->format('Y-m-d H:i:s')];
    }

    public function inventoryProducts(): Collection
    {
        return Product::with('category')
            ->where('status', 'active')
            ->orderBy('product_name')
            ->get();
    }

    /**
     * Units sold per product between the period's Manila-day boundaries.
     *
     * @return array<int, int> product id => sold quantity
     */
    public function soldQuantities(string $period, CarbonInterface $date): array
    {
        [$utcStart, $utcEnd] = $this->salesRangeUtc($period, $date);

        return DB::table('tbl_sales_transaction_items')
            ->join('tbl_sales_transactions', 'tbl_sales_transactions.id', '=', 'tbl_sales_transaction_items.transaction_id')
            ->whereNotIn('tbl_sales_transactions.payment_status', SalesTransaction::NOT_COUNTED)
            ->where('tbl_sales_transactions.transaction_date', '>=', $utcStart)
            ->where('tbl_sales_transactions.transaction_date', '<', $utcEnd)
            ->groupBy('tbl_sales_transaction_items.product_id')
            ->selectRaw('tbl_sales_transaction_items.product_id as product_id, SUM(tbl_sales_transaction_items.quantity) as sold')
            ->pluck('sold', 'product_id')
            ->map(fn ($sold) => (int) $sold)
            ->all();
    }

    public function inventoryAdjustments(): Collection
    {
        return InventoryAdjustment::with(['product', 'adjustedBy'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    public function paginatedInventoryAdjustments(): LengthAwarePaginator
    {
        return InventoryAdjustment::with(['product', 'adjustedBy'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20, ['*'], 'adjustments_page');
    }

    public function lazyInventoryAdjustments(): LazyCollection
    {
        return InventoryAdjustment::with(['product', 'adjustedBy'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->lazy(200);
    }

    public function inventoryStats(): array
    {
        return $this->dashboardService->inventoryStats();
    }

    public function lowStockProducts(int $limit = 10): Collection
    {
        return $this->dashboardService->lowStockProducts($limit);
    }

    public function lowStockCount(): int
    {
        return $this->dashboardService->lowStockCount();
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable} inclusive start, exclusive end
     */
    private function resolveRange(string $period, CarbonInterface $date): array
    {
        $date = CarbonImmutable::instance($date)->setTimezone('Asia/Manila');

        return match ($period) {
            'daily' => [$date->startOfDay(), $date->addDay()->startOfDay()],
            'weekly' => [$date->startOfWeek(CarbonImmutable::MONDAY), $date->addWeek()->startOfWeek(CarbonImmutable::MONDAY)],
            'monthly' => [$date->startOfMonth(), $date->addMonthNoOverflow()->startOfMonth()],
            'yearly' => [$date->startOfYear(), $date->addYear()->startOfYear()],
            default => throw ValidationException::withMessages([
                'period' => 'Unsupported report period.',
            ]),
        };
    }

    /**
     * @return array{labels: array<int, string>, totals: array<int, float>}
     */
    private function salesSeries(string $period, CarbonImmutable $start, CarbonImmutable $end): array
    {
        [$utcStart, $utcEnd] = $this->salesRangeUtc($period, $start);

        if ($period === 'daily') {
            $rows = SalesTransaction::query()
                ->where('transaction_date', '>=', $utcStart)
                ->where('transaction_date', '<', $utcEnd)
                ->selectRaw($this->hourBucketExpression().' as sale_hour')
                ->selectRaw('SUM(total_amount) as hour_total')
                ->groupBy('sale_hour')
                ->pluck('hour_total', 'sale_hour');

            return [
                'labels' => array_map(fn (int $hour) => sprintf('%02d:00', $hour), range(0, 23)),
                'totals' => array_map(fn (int $hour) => (float) ($rows[$hour] ?? 0), range(0, 23)),
            ];
        }

        if ($period === 'yearly') {
            $rows = SalesTransaction::query()
                ->where('transaction_date', '>=', $utcStart)
                ->where('transaction_date', '<', $utcEnd)
                ->selectRaw($this->monthBucketExpression().' as sale_month')
                ->selectRaw('SUM(total_amount) as month_total')
                ->groupBy('sale_month')
                ->pluck('month_total', 'sale_month');

            return [
                'labels' => array_map(fn (int $month) => $start->month($month)->format('M'), range(1, 12)),
                'totals' => array_map(
                    fn (int $month) => (float) ($rows[$month] ?? 0),
                    range(1, 12),
                ),
            ];
        }

        $rows = SalesTransaction::query()
            ->where('transaction_date', '>=', $utcStart)
            ->where('transaction_date', '<', $utcEnd)
            ->selectRaw('DATE('.$this->manilaTransactionDateExpression().') as sale_day')
            ->selectRaw('SUM(total_amount) as day_total')
            ->groupBy('sale_day')
            ->pluck('day_total', 'sale_day');

        $labels = [];
        $totals = [];

        for ($day = $start; $day->lt($end); $day = $day->addDay()) {
            $labels[] = $day->format($period === 'weekly' ? 'D' : 'd');
            $totals[] = (float) ($rows[$day->toDateString()] ?? 0);
        }

        return ['labels' => $labels, 'totals' => $totals];
    }

    /**
     * Non-empty summary rows matching the chart buckets.
     *
     * @return array<int, array{label: string, transactions: int, total: float}>
     */
    private function salesRows(string $period, CarbonImmutable $start, CarbonImmutable $end): array
    {
        [$utcStart, $utcEnd] = $this->salesRangeUtc($period, $start);
        $groupBy = match ($period) {
            'daily' => $this->hourBucketExpression(),
            'yearly' => $this->monthBucketExpression(),
            default => 'DATE('.$this->manilaTransactionDateExpression().')',
        };

        $rows = SalesTransaction::query()
            ->where('transaction_date', '>=', $utcStart)
            ->where('transaction_date', '<', $utcEnd)
            ->selectRaw("{$groupBy} as bucket")
            ->selectRaw('COUNT(*) as transaction_count')
            ->selectRaw('SUM(total_amount) as bucket_total')
            ->groupBy('bucket')
            ->orderBy('bucket')
            ->get();

        return $rows->map(function ($row) use ($period, $start) {
            $label = match ($period) {
                'daily' => $start->setTime((int) $row->bucket, 0)->format('g:i A'),
                'yearly' => $start->month($row->bucket)->format('M'),
                default => CarbonImmutable::parse($row->bucket)->format($period === 'weekly' ? 'D, M j' : 'M j'),
            };

            return [
                'label' => $label,
                'transactions' => (int) $row->transaction_count,
                'total' => (float) $row->bucket_total,
            ];
        })->all();
    }

    private function hourBucketExpression(): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%H', ".$this->manilaTransactionDateExpression().') AS INTEGER)'
            : 'HOUR('.$this->manilaTransactionDateExpression().')';
    }

    private function monthBucketExpression(): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%m', ".$this->manilaTransactionDateExpression().') AS INTEGER)'
            : 'MONTH('.$this->manilaTransactionDateExpression().')';
    }

    private function manilaTransactionDateExpression(): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "datetime(transaction_date, '+8 hours')"
            : 'DATE_ADD(transaction_date, INTERVAL 8 HOUR)';
    }
}
