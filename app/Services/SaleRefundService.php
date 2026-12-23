<?php

namespace App\Services;

use App\Models\AssistantDailySnapshot;
use App\Models\InventoryAdjustment;
use App\Models\Product;
use App\Models\SaleRefund;
use App\Models\SalesTransaction;
use App\Models\SalesTransactionItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Records items of a paid sale that came back. The sale is lowered to what the customer kept, so every
 * total that reads sales follows by itself, and the refund tables keep what was returned.
 */
class SaleRefundService
{
    private const DEADLOCK_ATTEMPTS = 3;

    public function __construct(private StoreActivityRecorder $activities, private AssistantDailySnapshotService $snapshots) {}

    /**
     * @param  array<int|string, int|string|null>  $quantities  Sale item id and how many came back.
     * @param  string  $expectedTotal  The sale total the Owner was looking at, so a double click cannot refund twice.
     */
    public function refund(SalesTransaction $transaction, array $quantities, string $reason, bool $restock, string $expectedTotal, User $owner): SaleRefund
    {
        $quantities = array_filter(array_map(intval(...), $quantities), fn (int $quantity): bool => $quantity > 0);

        if ($quantities === []) {
            throw ValidationException::withMessages(['items' => 'Choose at least one item to refund.']);
        }

        $refund = DB::transaction(function () use ($transaction, $quantities, $reason, $restock, $expectedTotal, $owner): SaleRefund {
            $sale = SalesTransaction::query()->withoutGlobalScope(SalesTransaction::NOT_CANCELLED_SCOPE)->lockForUpdate()->findOrFail($transaction->id);

            if ($sale->payment_status !== 'paid') {
                throw ValidationException::withMessages(['items' => 'Only a paid sale can be refunded.']);
            }

            if ($this->toCents($sale->total_amount) !== $this->toCents($expectedTotal)) {
                throw ValidationException::withMessages(['items' => 'This sale has changed since you opened it. Check it, then try again.']);
            }

            $saleItems = $sale->items()->lockForUpdate()->get()->keyBy('id');

            foreach ($quantities as $itemId => $quantity) {
                if (! $saleItems->has($itemId) || $quantity > $saleItems[$itemId]->quantity) {
                    throw ValidationException::withMessages(['items' => 'You can only refund items that are still part of this sale.']);
                }
            }

            $returned = $saleItems->only(array_keys($quantities))->sortBy('product_id');
            $amountCents = $returned->sum(fn (SalesTransactionItem $item): int => $this->toCents($item->unit_price) * $quantities[$item->id]);
            $refund = SaleRefund::query()->create([
                'transaction_id' => $sale->id, 'amount' => $this->formatCents($amountCents),
                'reason' => $reason, 'restocked' => $restock, 'refunded_by' => $owner->id,
            ]);

            foreach ($returned as $item) {
                $quantity = $quantities[$item->id];
                $refund->items()->create([
                    'product_id' => $item->product_id, 'quantity' => $quantity, 'unit_price' => $item->unit_price,
                    'subtotal' => $this->formatCents($this->toCents($item->unit_price) * $quantity),
                ]);

                if ($restock) {
                    $this->putBack($item->product_id, $quantity, $sale, $reason, $owner);
                }

                $this->lowerItem($item, $quantity);
            }

            $keptCents = $this->toCents($sale->items()->sum('subtotal'));
            $sale->update([
                'total_amount' => $this->formatCents($keptCents),
                'payment_status' => $sale->items()->exists() ? 'paid' : SalesTransaction::REFUNDED,
            ]);
            $this->activities->record('sale_refunded', 'sale', $sale->id, $owner->id);

            return $refund->load(['items.product', 'salesTransaction']);
        }, self::DEADLOCK_ATTEMPTS);

        $this->refreshSnapshot($refund->salesTransaction);

        return $refund;
    }

    private function putBack(int $productId, int $quantity, SalesTransaction $sale, string $reason, User $owner): void
    {
        $product = Product::withTrashed()->whereKey($productId)->lockForUpdate()->firstOrFail();
        $before = (int) $product->quantity;
        $product->update(['quantity' => $before + $quantity, 'updated_by' => $owner->id]);

        InventoryAdjustment::query()->create([
            'product_id' => $productId, 'adjusted_by' => $owner->id, 'direction' => 'increase',
            'quantity' => $quantity, 'quantity_before' => $before, 'quantity_after' => $before + $quantity,
            'reason' => "Refunded sale {$sale->transaction_no}: ".SaleRefund::REASONS[$reason],
            'reason_kind' => InventoryAdjustment::REASON_SALE_REFUNDED,
        ]);
    }

    private function lowerItem(SalesTransactionItem $item, int $quantity): void
    {
        $kept = $item->quantity - $quantity;

        if ($kept === 0) {
            $item->delete();

            return;
        }

        $item->update(['quantity' => $kept, 'subtotal' => $this->formatCents($this->toCents($item->unit_price) * $kept)]);
    }

    /** Maanyag's saved figures for that past day follow the refund instead of being set aside as outdated. */
    private function refreshSnapshot(SalesTransaction $sale): void
    {
        $date = $sale->transaction_date->copy()->setTimezone('Asia/Manila')->toDateString();

        if (! AssistantDailySnapshot::query()->forDate($date)->exists()) {
            return;
        }

        try {
            if ($this->snapshots->captureDay($date, 'backfill', true)['status'] === 'stale') {
                $this->snapshots->captureDay($date, 'backfill', true);
            }
        } catch (Throwable $exception) {
            Log::warning('Daily snapshot was not refreshed after a refund', ['date' => $date, 'exception' => $exception::class]);
        }
    }

    private function toCents(mixed $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    private function formatCents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
