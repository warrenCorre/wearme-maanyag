<?php

namespace App\Services\Assistant;

use App\Models\InventoryAdjustment;
use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\StoreActivity;
use App\Models\UnpaidPayment;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class AssistantCurrentActivityService
{
    /**
     * @return array{message: string, totals: array{date: string, sales_count: int, sales_value: float, stock_adjustments: int, products_added: int, settled_unpaid_sales: int, collection_dates: int}}
     */
    public function report(?CarbonInterface $referenceDate = null): array
    {
        [$today, $start, $end] = $this->dayWindow($referenceDate);
        $totals = $this->totals($today);

        $eventCounts = StoreActivity::query()
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->selectRaw('event_type, COUNT(*) as event_count')
            ->groupBy('event_type')
            ->pluck('event_count', 'event_type');
        $trackedChanges = [
            'product edits' => (int) ($eventCounts['product_updated'] ?? 0),
            'product archives' => (int) ($eventCounts['product_archived'] ?? 0),
            'product restores' => (int) ($eventCounts['product_restored'] ?? 0),
            'product removals' => (int) ($eventCounts['product_deleted'] ?? 0),
            'category changes' => (int) ($eventCounts['category_created'] ?? 0)
                + (int) ($eventCounts['category_updated'] ?? 0)
                + (int) ($eventCounts['category_status_changed'] ?? 0),
            'unpaid sale edits' => (int) ($eventCounts['sale_updated'] ?? 0),
            'partial payments' => (int) ($eventCounts['payment_partial'] ?? 0),
            'cashier account changes' => (int) ($eventCounts['cashier_created'] ?? 0)
                + (int) ($eventCounts['cashier_updated'] ?? 0)
                + (int) ($eventCounts['cashier_status_changed'] ?? 0)
                + (int) ($eventCounts['cashier_deleted'] ?? 0),
            'profile updates' => (int) ($eventCounts['profile_updated'] ?? 0),
            'store setting changes' => (int) ($eventCounts['store_setting_changed'] ?? 0),
            'password resets' => (int) ($eventCounts['password_reset'] ?? 0),
        ];
        $recordedChanges = collect($trackedChanges)
            ->filter(fn (int $count): bool => $count > 0)
            ->map(fn (int $count, string $label): string => "{$label}: {$count}")
            ->values()
            ->implode('; ');
        $recentEvents = StoreActivity::query()
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get(['event_type', 'created_at']);
        $recentActions = $recentEvents
            ->map(fn (StoreActivity $event): string => sprintf(
                '%s (%s Philippine time)',
                self::eventLabel($event->event_type),
                $event->created_at->setTimezone('Asia/Manila')->format('g:i A'),
            ))
            ->implode('; ');

        return [
            'message' => sprintf(
                "Here's what was recorded today, %s (Philippine time):\n- Sales: **%d**, worth **₱%s** (this may include unpaid sales)\n- Stock adjustments (not from sales): %d\n- Products added: %d\n- Unpaid sales settled: %d\n- Other changes: %s\n- Recent actions: %s\n- Collection dates scheduled today: %d (a date doesn't confirm it was collected)\nOlder edits, partial payments and account changes from before tracking began can't be shown, and anything done outside this app isn't recorded.",
                $today->format('F j, Y'),
                $totals['sales_count'],
                number_format($totals['sales_value'], 2),
                $totals['stock_adjustments'],
                $totals['products_added'],
                $totals['settled_unpaid_sales'],
                $recordedChanges === '' ? 'none' : $recordedChanges,
                $recentActions === '' ? 'none since tracking began' : $recentActions,
                $totals['collection_dates'],
            ),
            'totals' => $totals,
        ];
    }

    public function answer(?CarbonInterface $referenceDate = null): string
    {
        return $this->report($referenceDate)['message'];
    }

    /**
     * @return array{date: string, sales_count: int, sales_value: float, stock_adjustments: int, products_added: int, settled_unpaid_sales: int, collection_dates: int}
     */
    public function totals(?CarbonInterface $referenceDate = null): array
    {
        [$today, $start, $end] = $this->dayWindow($referenceDate);

        $sales = SalesTransaction::query()
            ->where('transaction_date', '>=', $start)
            ->where('transaction_date', '<', $end)
            ->toBase()
            ->selectRaw('COUNT(*) as transaction_count')
            ->selectRaw('COALESCE(SUM(total_amount), 0) as transaction_value')
            ->first();
        $adjustments = InventoryAdjustment::query()
            ->whereNotIn('reason_kind', InventoryAdjustment::SALE_REVERSALS)
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->count();
        $productsAdded = Product::withTrashed()
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->count();
        $collectionsDatedToday = Product::query()
            ->whereDate('collection_date', $today->toDateString())
            ->count();
        $settlements = UnpaidPayment::query()
            ->where('status', 'settled')
            ->where('payment_date', '>=', $start)
            ->where('payment_date', '<', $end)
            ->count();

        return [
            'date' => $today->toDateString(),
            'sales_count' => (int) $sales->transaction_count,
            'sales_value' => (float) $sales->transaction_value,
            'stock_adjustments' => $adjustments,
            'products_added' => $productsAdded,
            'settled_unpaid_sales' => $settlements,
            'collection_dates' => $collectionsDatedToday,
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: string, 2: string}
     */
    private function dayWindow(?CarbonInterface $referenceDate): array
    {
        $today = CarbonImmutable::instance($referenceDate ?? CarbonImmutable::now('Asia/Manila'))
            ->setTimezone('Asia/Manila')
            ->startOfDay();

        return [
            $today,
            $today->utc()->format('Y-m-d H:i:s'),
            $today->addDay()->utc()->format('Y-m-d H:i:s'),
        ];
    }

    public static function eventLabel(string $eventType): string
    {
        return match ($eventType) {
            'product_created' => 'Product added',
            'product_updated' => 'Product edited',
            'product_archived' => 'Product archived',
            'product_restored' => 'Product restored',
            'product_deleted' => 'Product permanently removed',
            'category_created' => 'Category added',
            'category_updated' => 'Category edited',
            'category_status_changed' => 'Category status changed',
            'inventory_adjusted' => 'Stock adjusted',
            'sale_created_paid', 'sale_created_unpaid' => 'Sale recorded',
            'sale_updated' => 'Unpaid sale edited',
            'sale_cancelled' => 'Unpaid sale cancelled',
            'sale_refunded' => 'Paid sale refunded',
            'payment_partial' => 'Partial payment recorded',
            'payment_settled' => 'Unpaid sale settled',
            'cashier_created' => 'Cashier account added',
            'cashier_updated' => 'Cashier account edited',
            'cashier_status_changed' => 'Cashier account status changed',
            'cashier_deleted' => 'Cashier account removed',
            'profile_updated' => 'Profile updated',
            'password_reset' => 'Password reset',
            'store_setting_changed' => 'Store setting changed',
            'other_sessions_ended' => 'Other devices logged out',
            'records_backup_downloaded' => 'Records backup downloaded',
            'customer_details_cleared' => 'Old customer details cleared',
            default => 'Store record changed',
        };
    }
}
