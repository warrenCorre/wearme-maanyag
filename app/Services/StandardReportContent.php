<?php

namespace App\Services;

use App\Exports\ReportWorkbook;
use App\Models\InventoryAdjustment;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Puts the Reports page's sales and stock reports in the same shape as the reports Maanyag builds, so one
 * Excel file and one Word file maker serve them all.
 *
 * @phpstan-import-type Report from ReportWorkbook
 */
class StandardReportContent
{
    private const PERIODS = ['daily' => ['Daily sales', 'Hour'], 'weekly' => ['Weekly sales', 'Day'], 'monthly' => ['Monthly sales', 'Day'], 'yearly' => ['Yearly sales', 'Month']];

    /**
     * @param  array<string, array<string, mixed>>  $reports  One or more results of ReportService::salesReport().
     * @return Report
     */
    public function sales(array $reports): array
    {
        $isOne = count($reports) === 1;
        $sections = [];
        $points = [];

        foreach ($reports as $period => $report) {
            [$title, $first] = self::PERIODS[$period];
            $dates = $this->dates($period, $report);
            $summary = $report['summary'];
            $points[] = sprintf('%s, %s: ₱%s from %s %s.', $title, $dates, number_format($summary['total_sales'], 2), number_format($summary['transaction_count']), $summary['transaction_count'] === 1 ? 'sale' : 'sales');
            $sections[] = [
                'name' => 'sales_'.$period, 'title' => $title, 'scope' => $dates.'. All recorded sales, including unpaid ones.',
                'columns' => [$first, 'Transactions', 'Total'],
                'rows' => array_map(fn (array $row): array => [[(string) $row['label'], 'text'], [(int) $row['transactions'], 'count'], [(float) $row['total'], 'money']], $report['rows']),
                'total' => [['Total', 'text'], [$summary['transaction_count'], 'count'], [$summary['total_sales'], 'money']],
                'chart' => ['title' => $title.', '.$dates, 'labels' => $report['chart']['labels'], 'values' => array_map(floatval(...), $report['chart']['totals'])],
                'empty' => 'No sales recorded for this period.',
            ];
        }

        $summary = reset($reports)['summary'];
        $dates = $isOne ? $this->dates((string) array_key_first($reports), reset($reports)) : null;

        return [
            'title' => 'Sales report, '.($dates ?? 'all periods'), 'period' => $dates, 'compared_with' => null, 'filter' => null,
            'points' => $isOne ? [] : $points,
            'notice' => $isOne ? null : 'These periods overlap, so do not add their totals together.',
            'cards' => $isOne ? [['Total sales', $summary['total_sales'], 'money'], ['Transactions', $summary['transaction_count'], 'count'], ['Average sale', $summary['average_sale'], 'money']] : [],
            'sections' => $sections,
        ];
    }

    /**
     * @param  Collection<int, Product>  $products
     * @param  iterable<InventoryAdjustment>  $adjustments
     * @param  array{product_count: int, total_units: int, stock_value: float}  $stats
     * @param  array<int, int>|null  $soldQuantities
     * @return Report
     */
    public function stock(Collection $products, iterable $adjustments, array $stats, ?array $soldQuantities = null, ?string $soldLabel = null): array
    {
        $lowStock = $products->filter(fn (Product $product): bool => $product->quantity <= $product->low_stock_threshold)->values();
        $top = ReportChartImage::topStockProducts($products);
        $name = fn (Product $product): array => [
            [$product->product_code, 'text'], [$product->product_name, 'text'], [$product->category?->category_name ?? 'Uncategorized', 'text'],
            $product->collection_date === null ? ['Not recorded', 'text'] : [$product->collection_date->format('M j, Y'), 'date'],
        ];
        $history = [];

        foreach ($adjustments as $adjustment) {
            $history[] = [
                [$adjustment->created_at->copy()->setTimezone('Asia/Manila')->format('M j, Y g:i A'), 'datetime'],
                [$adjustment->product?->product_name ?? 'Unknown product', 'text'],
                [($adjustment->direction === 'increase' ? 1 : -1) * (int) $adjustment->quantity, 'count_change'],
                [(int) $adjustment->quantity_before, 'count'], [(int) $adjustment->quantity_after, 'count'],
                [$adjustment->reason, 'text'], [$adjustment->adjustedBy?->name ?? 'Unknown owner', 'text'],
            ];
        }

        $today = now('Asia/Manila')->format('M j, Y');

        return [
            'title' => 'Stock report, '.$today, 'period' => $today, 'compared_with' => null, 'filter' => null, 'points' => [], 'notice' => null,
            'cards' => [
                ['Active products', (int) $stats['product_count'], 'count'], ['Units in stock', (int) $stats['total_units'], 'count'],
                ['Stock value', (float) $stats['stock_value'], 'money'], ['Low stock', $lowStock->count(), 'count'],
            ],
            'sections' => [
                [
                    'name' => 'stock_low', 'title' => 'Low stock', 'scope' => 'Products at or below their low-stock alert when this file was made.',
                    'columns' => ['Code', 'Product', 'Category', 'Collection date', 'Quantity', 'Alert at'], 'widths' => [20, 34, 22, 19, 13, 13],
                    'rows' => $lowStock->map(fn (Product $product): array => [...$name($product), [(int) $product->quantity, 'count'], [(int) $product->low_stock_threshold, 'count']])->all(),
                    'chart' => ['title' => 'Most units in stock', 'unit' => 'pieces', 'labels' => $top->pluck('product_name')->all(), 'values' => $top->map(fn (Product $product): int => (int) $product->quantity)->all()],
                    'empty' => 'No low-stock products.',
                ],
                [
                    'name' => 'stock_all', 'title' => 'All active products',
                    'scope' => 'Every active product and its stock when this file was made.'.($soldLabel === null ? '' : ' Sold covers '.$soldLabel.'.'),
                    'columns' => ['Code', 'Product', 'Category', 'Collection date', 'Price', 'Quantity', 'Alert at', ...($soldQuantities === null ? [] : ['Sold']), 'Status'],
                    'widths' => [20, 34, 22, 19, 15, 13, 13, ...($soldQuantities === null ? [] : [11]), 16],
                    'rows' => $products->map(fn (Product $product): array => [
                        ...$name($product), [(float) $product->price, 'money'], [(int) $product->quantity, 'count'], [(int) $product->low_stock_threshold, 'count'],
                        ...($soldQuantities === null ? [] : [[(int) ($soldQuantities[$product->id] ?? 0), 'count']]),
                        [$product->quantity <= 0 ? 'Out of stock' : ($product->quantity <= $product->low_stock_threshold ? 'Low stock' : 'Available'), 'status'],
                    ])->values()->all(),
                    'empty' => 'No active products yet.',
                ],
                [
                    'name' => 'stock_history', 'title' => 'Stock adjustments', 'scope' => 'Stock changes that were not sales, including archived products, newest first.',
                    'columns' => ['Recorded', 'Product', 'Change', 'Before', 'After', 'Reason', 'Owner'], 'widths' => [25, 34, 12, 12, 12, 46, 24],
                    'rows' => $history,
                    'empty' => 'No non-sales stock adjustments recorded yet.',
                ],
            ],
        ];
    }

    /** The dates that the "Sold" column of the stock report covers. */
    public function soldLabel(string $period, CarbonInterface $date): string
    {
        $day = CarbonImmutable::parse($date->toDateString());

        return $this->dates($period, ['start' => $period === 'weekly' ? $day->startOfWeek(CarbonInterface::MONDAY) : $day, 'end' => $day->endOfWeek(CarbonInterface::SUNDAY)]);
    }

    /** @param array<string, mixed> $report */
    private function dates(string $period, array $report): string
    {
        return match ($period) {
            'daily' => $report['start']->format('M j, Y'),
            'monthly' => $report['start']->format('F Y'),
            'yearly' => $report['start']->format('Y'),
            default => $report['start']->format('M j').' to '.$report['end']->format('M j, Y'),
        };
    }
}
