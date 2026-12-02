<?php

namespace App\Services;

use App\Models\Product;
use Carbon\CarbonInterface;

class AssistantReportService
{
    public function __construct(
        private AssistantContextService $contextService,
        private AssistantCurrentActivityService $activityService,
        private ReportService $reportService,
    ) {}

    /** @return array{date: string, sections: list<array<string, mixed>>} */
    public function build(AssistantReportSpec $spec, CarbonInterface $date): array
    {
        $context = $this->contextService->build('daily', $date);
        $sections = [];

        foreach ($spec->sections as $name) {
            $sections[] = $this->section($name, $context, $date);
        }

        return ['date' => $date->toDateString(), 'sections' => $sections];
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
                'lines' => explode("\n", $this->activityService->answer($date)),
            ],
        };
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
