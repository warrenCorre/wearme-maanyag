<?php

namespace App\Services\Assistant;

use App\Models\AssistantDailySnapshot;
use App\Models\Product;
use App\Models\ProductInventoryRevision;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

class AssistantReportService
{
    public function __construct(
        private AssistantContextService $contextService,
        private AssistantCurrentActivityService $activityService,
        private ReportService $reportService,
        private AssistantHistoricalInventoryService $historicalInventory,
        private AssistantStockAdjustmentService $stockAdjustmentService,
        private AssistantDamagedAdjustmentService $damagedAdjustmentService,
        private AssistantStoreSignalsService $storeSignalsService,
        private AssistantDailySnapshotService $dailySnapshots,
    ) {}

    /** @return array{date: string, sections: list<array<string, mixed>>} */
    public function build(AssistantReportSpec $spec, CarbonInterface $date): array
    {
        if ($spec->asOf !== null) {
            $day = CarbonImmutable::parse($spec->asOf, 'Asia/Manila');

            if (! $this->historicalInventory->canReport($day)) {
                throw new InvalidArgumentException('Inventory history is not available for that complete day.');
            }

            $snapshot = $this->dailySnapshots->find($spec->asOf);

            if ($snapshot === null) {
                throw new InvalidArgumentException('No verified daily snapshot exists for that date.');
            }

            $snapshot = $this->dailySnapshots->verifyForRead($snapshot);

            if (! $snapshot->isFinal() || ! $snapshot->hasVerifiedInventory()) {
                throw new InvalidArgumentException('The verified daily snapshot is not final or has no reconstructed inventory aggregate.');
            }

            $products = $this->historicalInventory->snapshot($day);
            $this->assertHistoricalRowsMatchSnapshot($snapshot, $products);

            return [
                'date' => $spec->asOf,
                'sections' => array_map(fn (string $name): array => $this->historicalSection($name, $products, $spec->asOf, $snapshot), $spec->sections),
            ];
        }

        $context = $this->contextService->build('daily', $date);
        $sections = [];

        foreach ($spec->sections as $name) {
            $sections[] = $this->section($name, $context, $date);
        }

        return ['date' => $date->toDateString(), 'sections' => $sections];
    }

    /** @param Collection<int, ProductInventoryRevision> $products
     * @return array<string, mixed>
     */
    private function historicalSection(string $name, Collection $products, string $asOf, AssistantDailySnapshot $snapshot): array
    {
        $scope = 'As of end of '.$asOf.' Philippine time; verified daily snapshot and recorded product history';

        return match ($name) {
            'inventory_totals' => [
                'title' => 'Inventory totals', 'scope' => $scope, 'type' => 'metrics',
                'metrics' => [
                    ['label' => 'Active products', 'value' => (int) $snapshot->inventory_product_count, 'format' => 'count'],
                    ['label' => 'Units in stock', 'value' => (int) $snapshot->inventory_total_units, 'format' => 'count'],
                    ['label' => 'Stock value', 'value' => (float) $snapshot->inventory_stock_value, 'format' => 'currency'],
                ],
            ],
            'active_products' => [
                'title' => 'Active products', 'scope' => $scope.'; category names are not retained in history', 'type' => 'table',
                'columns' => [
                    ['label' => 'Code', 'format' => 'text'], ['label' => 'Product', 'format' => 'text'],
                    ['label' => 'Units', 'format' => 'count'], ['label' => 'Price', 'format' => 'currency'],
                    ['label' => 'Collection date', 'format' => 'date'],
                ],
                'rows' => $products->map(fn (ProductInventoryRevision $product): array => [
                    $product->product_code, $product->product_name, $product->quantity,
                    (float) $product->price, $product->collection_date?->toDateString(),
                ])->all(),
                'empty_message' => 'No active products in this recorded snapshot.',
            ],
            'low_stock' => [
                'title' => 'Low-stock products', 'scope' => $scope.'; up to 10 products', 'type' => 'table',
                'columns' => [['label' => 'Product', 'format' => 'text'], ['label' => 'Units', 'format' => 'count'], ['label' => 'Threshold', 'format' => 'count']],
                'rows' => $products->filter(fn (ProductInventoryRevision $product): bool => $product->quantity <= $product->low_stock_threshold)
                    ->take(10)->map(fn (ProductInventoryRevision $product): array => [$product->product_name, $product->quantity, $product->low_stock_threshold])->values()->all(),
                'empty_message' => 'No low-stock products in this recorded snapshot.',
            ],
            'collection_dates' => [
                'title' => 'Scheduled collection dates', 'scope' => $scope.'; recorded dates do not confirm collection happened', 'type' => 'table',
                'columns' => [['label' => 'Product', 'format' => 'text'], ['label' => 'Scheduled date', 'format' => 'date']],
                'rows' => $products->filter(fn (ProductInventoryRevision $product): bool => $product->collection_date !== null)
                    ->sortByDesc('collection_date')->take(10)->map(fn (ProductInventoryRevision $product): array => [$product->product_name, $product->collection_date->toDateString()])->values()->all(),
                'empty_message' => 'No collection dates in this recorded snapshot.',
            ],
        };
    }

    /** @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function section(string $name, array $context, CarbonInterface $date): array
    {
        return match ($name) {
            'inventory_totals' => [
                'title' => 'Current inventory totals', 'scope' => 'Current when opened', 'type' => 'metrics',
                'metrics' => [
                    ['label' => 'Active products', 'value' => $context['inventory']['stats']['product_count'], 'format' => 'count'],
                    ['label' => 'Units in stock', 'value' => $context['inventory']['stats']['total_units'], 'format' => 'count'],
                    ['label' => 'Stock value', 'value' => $context['inventory']['stats']['stock_value'], 'format' => 'currency'],
                ],
            ],
            'active_products' => $this->activeProducts(),
            'low_stock' => [
                'title' => 'Current low-stock products', 'scope' => 'Up to 10 active products, current when opened', 'type' => 'table',
                'columns' => [['label' => 'Product', 'format' => 'text'], ['label' => 'Units', 'format' => 'count'], ['label' => 'Threshold', 'format' => 'count']],
                'rows' => array_map(fn (array $product): array => [$product['product_name'], $product['quantity'], $product['low_stock_threshold']], $context['inventory']['low_stock_products']),
                'empty_message' => 'No low-stock products in the current snapshot.',
            ],
            'collection_dates' => [
                'title' => 'Scheduled collection dates', 'scope' => 'Up to 10 active products with recorded dates; dates do not confirm collection happened', 'type' => 'table',
                'columns' => [['label' => 'Product', 'format' => 'text'], ['label' => 'Scheduled date', 'format' => 'date']],
                'rows' => array_map(fn (array $product): array => [$product['product_name'], $product['collection_date']], $context['collection_dates']),
                'empty_message' => 'No active products have a recorded collection date.',
            ],
            'sales_today' => [
                'title' => 'Recorded sales today', 'scope' => $date->toDateString().' Philippine time; includes paid and unpaid transactions', 'type' => 'metrics',
                'metrics' => [
                    ['label' => 'Transactions', 'value' => $context['sales']['summary']['transaction_count'], 'format' => 'count'],
                    ['label' => 'Recorded sales', 'value' => $context['sales']['summary']['total_sales'], 'format' => 'currency'],
                ],
            ],
            'unpaid_balances' => [
                'title' => 'Current aggregate unpaid balances', 'scope' => 'Current when opened; no customer or individual-sale details', 'type' => 'metrics',
                'metrics' => [
                    ['label' => 'Pending sales', 'value' => $context['unpaid_summary']['pending_transaction_count'], 'format' => 'count'],
                    ['label' => 'Outstanding', 'value' => $context['unpaid_summary']['outstanding_balance'], 'format' => 'currency'],
                ],
            ],
            'best_sellers' => [
                'title' => 'All-time best sellers', 'scope' => 'Top five products by paid units across all recorded paid sales', 'type' => 'table',
                'columns' => [['label' => 'Product', 'format' => 'text'], ['label' => 'Paid units', 'format' => 'count']],
                'rows' => array_map(fn (array $product): array => [$product['product_name'], $product['units_sold']], $context['best_sellers']),
                'empty_message' => 'No recorded paid sales to rank.',
            ],
            'activity_today' => [
                'title' => 'Recorded activity today', 'scope' => $date->toDateString().' Philippine time; only activity recorded by this app', 'type' => 'text',
                'lines' => explode("\n", str_replace('**', '', $this->activityService->answer($date))),
            ],
            'stock_adjustments' => [
                'title' => 'Non-sales stock adjustments', 'scope' => 'All recorded time; aggregate totals only, without reasons or product details', 'type' => 'text',
                'lines' => [str_replace('**', '', $this->stockAdjustmentService->answer())],
            ],
            'damaged_adjustments' => [
                'title' => 'Damaged-item adjustments', 'scope' => 'All recorded time; aggregate totals only, without reasons or product details', 'type' => 'text',
                'lines' => [str_replace('**', '', $this->damagedAdjustmentService->answer())],
            ],
            'store_signals' => [
                'title' => 'Store sales signals',
                'scope' => 'Elapsed days of this and the previous Philippine calendar month; current inventory when opened. No causal conclusion or custom period.',
                'type' => 'text',
                'style' => 'signals',
                'lines' => $this->storeSignalsService->reportLines($date),
            ],
        };
    }

    /**
     * The PDF rows and its totals must describe the same verified day. A
     * mismatch blocks the PDF instead of emitting internally inconsistent data.
     *
     * @param  Collection<int, ProductInventoryRevision>  $products
     */
    private function assertHistoricalRowsMatchSnapshot(AssistantDailySnapshot $snapshot, Collection $products): void
    {
        $stockValue = '0.00';

        foreach ($products as $product) {
            $stockValue = bcadd($stockValue, bcmul((string) $product->quantity, (string) $product->price, 2), 2);
        }

        if ($products->count() !== (int) $snapshot->inventory_product_count
            || (int) $products->sum('quantity') !== (int) $snapshot->inventory_total_units
            || bccomp($stockValue, (string) $snapshot->inventory_stock_value, 2) !== 0) {
            throw new InvalidArgumentException('Historical inventory rows do not match the verified daily snapshot.');
        }
    }

    /** @return array<string, mixed> */
    private function activeProducts(): array
    {
        return [
            'title' => 'Current active products', 'scope' => 'All active products, current when opened', 'type' => 'table',
            'columns' => [
                ['label' => 'Code', 'format' => 'text'], ['label' => 'Product', 'format' => 'text'],
                ['label' => 'Category', 'format' => 'text'], ['label' => 'Units', 'format' => 'count'],
                ['label' => 'Price', 'format' => 'currency'], ['label' => 'Collection date', 'format' => 'date'],
            ],
            'rows' => $this->reportService->inventoryProducts()
                ->map(fn (Product $product): array => [
                    $product->product_code, $product->product_name, $product->category?->category_name ?? 'Uncategorized',
                    $product->quantity, (float) $product->price, $product->collection_date?->toDateString(),
                ])->all(),
            'empty_message' => 'No active products in the current snapshot.',
        ];
    }
}
