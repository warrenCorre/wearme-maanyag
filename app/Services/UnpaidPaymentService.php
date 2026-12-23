<?php

namespace App\Services;

use App\Models\InventoryAdjustment;
use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\UnpaidPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UnpaidPaymentService
{
    /**
     * Retry the whole operation if the database picks it as a deadlock victim.
     */
    private const DEADLOCK_ATTEMPTS = 3;

    public function __construct(private StoreActivityRecorder $activities) {}

    public function recordPendingItems(array $data, User $updatedBy): SalesTransaction
    {
        return DB::transaction(function () use ($data, $updatedBy) {
            $this->rejectDuplicateProducts($data['products']);
            $items = [];
            $totalCents = 0;

            foreach ($this->inLockOrder($data['products']) as $row) {
                $product = Product::query()
                    ->whereKey($row['product_id'])
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->first();

                if (! $product) {
                    throw ValidationException::withMessages([
                        'products' => 'One of the selected products is no longer available.',
                    ]);
                }

                $quantity = (int) $row['quantity'];

                if ($quantity > $product->quantity) {
                    throw ValidationException::withMessages([
                        'products' => "Not enough stock for {$product->product_name}. Available quantity: {$product->quantity}.",
                    ]);
                }

                $unitPriceCents = $this->toCents($product->price);
                $subtotalCents = $unitPriceCents * $quantity;

                $totalCents += $subtotalCents;

                $items[] = [
                    'product' => $product,
                    'expected_price' => $row['expected_price'] ?? null,
                    'quantity' => $quantity,
                    'unit_price_cents' => $unitPriceCents,
                    'subtotal_cents' => $subtotalCents,
                ];
            }

            SaleLineChecks::rejectChangedPrices($items, 'products');
            SaleLineChecks::rejectTooLargeTotal($totalCents, 'products');
            $amountPaidCents = $this->toCents($data['amount_paid'] ?? 0);

            if ($amountPaidCents < 0 || $amountPaidCents >= $totalCents) {
                throw ValidationException::withMessages([
                    'amount_paid' => 'The initial payment must be at least ₱0.00 and less than the total amount.',
                ]);
            }

            $transaction = SalesTransaction::create([
                'transaction_no' => $this->generateTransactionNumber(),
                'sale_type' => $data['sale_type'],
                'online_platform' => $data['online_platform'] ?? '',
                'customer_name' => $data['customer_name'],
                'customer_contact' => $data['customer_contact'],
                'delivery_address' => $data['delivery_address'] ?? null,
                'total_amount' => $this->formatCents($totalCents),
                'payment_status' => $amountPaidCents > 0
                    ? 'partially_paid'
                    : 'unpaid',
                'recorded_by' => $updatedBy->id,
                'transaction_date' => now(),
                'form_key' => $data['form_key'] ?? null,
            ]);

            foreach ($items as $item) {
                $product = $item['product'];
                $quantity = $item['quantity'];
                $itemTotalCents = $item['subtotal_cents'];

                $product->update([
                    'quantity' => $product->quantity - $quantity,
                    'updated_by' => $updatedBy->id,
                ]);

                $transaction->items()->create([
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'unit_price' => $this->formatCents($item['unit_price_cents']),
                    'subtotal' => $this->formatCents($itemTotalCents),
                ]);
            }

            $unpaidPayment = $transaction->unpaidPayment()->create([
                'amount_paid' => $this->formatCents($amountPaidCents),
                'balance' => $this->formatCents($totalCents - $amountPaidCents),
                'payment_date' => null,
                'status' => 'pending',
                'updated_by' => $updatedBy->id,
            ]);

            $this->activities->record('sale_created_unpaid', 'sale', $transaction->id, $updatedBy->id);
            if ($amountPaidCents > 0) {
                $this->recordEntry($unpaidPayment, $amountPaidCents, $totalCents - $amountPaidCents, 'initial', $updatedBy);
                $this->activities->record('payment_partial', 'sale', $transaction->id, $updatedBy->id);
            }

            return $transaction->load([
                'items.product',
                'user',
                'unpaidPayment.updatedBy',
            ]);
        }, self::DEADLOCK_ATTEMPTS);
    }

    public function updateTransaction(
        SalesTransaction $transaction,
        array $data,
        User $updatedBy
    ): SalesTransaction {
        return DB::transaction(function () use ($transaction, $data, $updatedBy) {
            $transaction = SalesTransaction::query()
                ->lockForUpdate()
                ->findOrFail($transaction->id);

            if ($transaction->payment_status === 'paid') {
                throw ValidationException::withMessages([
                    'transaction' => 'This unpaid transaction is already settled.',
                ]);
            }

            $payment = $transaction->unpaidPayment()->lockForUpdate()->firstOrFail();

            if ($payment->status !== 'pending' || $this->toCents($payment->amount_paid) + $this->toCents($payment->balance) !== $this->toCents($transaction->total_amount)) {
                throw ValidationException::withMessages([
                    'transaction' => 'The sale balance does not match its unpaid record. Please review this sale.',
                ]);
            }

            $newProductRows = $data['products'] ?? [];
            $this->rejectDuplicateProducts($newProductRows);

            foreach ($this->inLockOrder($newProductRows) as $row) {
                $product = Product::query()
                    ->whereKey($row['product_id'])
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->first();

                if (! $product) {
                    throw ValidationException::withMessages([
                        'products' => 'One of the selected products is no longer available.',
                    ]);
                }

                $quantity = (int) $row['quantity'];

                if ($quantity > $product->quantity) {
                    throw ValidationException::withMessages([
                        'products' => "Not enough stock for {$product->product_name}. Available quantity: {$product->quantity}.",
                    ]);
                }

                $unitPriceCents = $this->toCents($product->price);
                $subtotalCents = $unitPriceCents * $quantity;

                $product->update([
                    'quantity' => $product->quantity - $quantity,
                    'updated_by' => $updatedBy->id,
                ]);

                $transaction->items()->create([
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'unit_price' => $this->formatCents($unitPriceCents),
                    'subtotal' => $this->formatCents($subtotalCents),
                ]);
            }

            $totalCents = $this->toCents($transaction->items()->sum('subtotal'));
            SaleLineChecks::rejectTooLargeTotal($totalCents, 'products');
            $previousPaidCents = $this->toCents($payment->amount_paid);

            if (isset($data['payment_amount'])) {
                if ($this->toCents($data['expected_amount_paid'] ?? null) !== $previousPaidCents) {
                    throw ValidationException::withMessages([
                        'payment_amount' => 'This balance changed since the form was opened. Reload and try again.',
                    ]);
                }

                $paymentCents = $this->toCents($data['payment_amount']);

                if ($paymentCents <= 0 || $previousPaidCents + $paymentCents > $totalCents) {
                    throw ValidationException::withMessages([
                        'payment_amount' => 'The payment must be more than zero and cannot exceed the remaining balance.',
                    ]);
                }

                $amountPaidCents = $previousPaidCents + $paymentCents;
            } else {
                $amountPaidCents = $this->toCents($data['amount_paid']);
            }

            if ($amountPaidCents < $previousPaidCents || $amountPaidCents > $totalCents) {
                throw ValidationException::withMessages([
                    'amount_paid' => 'The cumulative payment cannot decrease or exceed the transaction total.',
                ]);
            }

            $settled = $amountPaidCents === $totalCents;
            $payment->update([
                'amount_paid' => $this->formatCents($amountPaidCents),
                'balance' => $this->formatCents($totalCents - $amountPaidCents),
                'payment_date' => $settled ? now() : null,
                'status' => $settled ? 'settled' : 'pending',
                'updated_by' => $updatedBy->id,
            ]);

            $transaction->update([
                'customer_name' => $data['customer_name'],
                'customer_contact' => $data['customer_contact'],
                'delivery_address' => $data['delivery_address'] ?? null,
                'total_amount' => $this->formatCents($totalCents),
                'payment_status' => $settled
                    ? 'paid'
                    : ($amountPaidCents > 0 ? 'partially_paid' : 'unpaid'),
            ]);

            if ($newProductRows !== [] || $transaction->wasChanged([
                'customer_name', 'customer_contact', 'delivery_address', 'total_amount',
            ])) {
                $this->activities->record('sale_updated', 'sale', $transaction->id, $updatedBy->id);
            }
            if ($amountPaidCents > $previousPaidCents) {
                $this->recordEntry($payment, $amountPaidCents - $previousPaidCents, $totalCents - $amountPaidCents, 'payment', $updatedBy);
                $this->activities->record($settled ? 'payment_settled' : 'payment_partial', 'sale', $transaction->id, $updatedBy->id);
            }

            return $transaction->fresh([
                'items.product',
                'user',
                'unpaidPayment.updatedBy',
            ]);
        }, self::DEADLOCK_ATTEMPTS);
    }

    public function updateCumulativePayment(UnpaidPayment $unpaidPayment, int $amountPaidCents, User $updatedBy): UnpaidPayment
    {
        return DB::transaction(function () use ($unpaidPayment, $amountPaidCents, $updatedBy) {
            $transaction = SalesTransaction::query()->lockForUpdate()->findOrFail($unpaidPayment->transaction_id);

            $payment = UnpaidPayment::query()
                ->whereKey($unpaidPayment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $payment->transaction_id !== $transaction->id) {
                throw ValidationException::withMessages([
                    'amount_paid' => 'The linked sale has changed. Please reload and try again.',
                ]);
            }

            if ($transaction->payment_status === 'paid') {
                throw ValidationException::withMessages([
                    'amount_paid' => 'This unpaid transaction is already settled.',
                ]);
            }

            $currentPaidCents = $this->toCents($payment->amount_paid);
            $totalCents = $this->toCents($transaction->total_amount);

            if ($currentPaidCents + $this->toCents($payment->balance) !== $totalCents) {
                throw ValidationException::withMessages([
                    'amount_paid' => 'The sale balance does not match its total. Please review this sale.',
                ]);
            }

            if ($amountPaidCents < $currentPaidCents || $amountPaidCents > $totalCents) {
                throw ValidationException::withMessages([
                    'amount_paid' => 'Enter a cumulative payment from the current amount up to the original total.',
                ]);
            }

            $balanceCents = $totalCents - $amountPaidCents;
            $settled = $balanceCents === 0;

            $payment->update([
                'amount_paid' => $this->formatCents($amountPaidCents),
                'balance' => $this->formatCents($balanceCents),
                'payment_date' => $settled ? now() : null,
                'status' => $settled ? 'settled' : 'pending',
                'updated_by' => $updatedBy->id,
            ]);

            $transaction->update([
                'payment_status' => $settled
                    ? 'paid'
                    : ($amountPaidCents > 0 ? 'partially_paid' : 'unpaid'),
            ]);

            if ($amountPaidCents > $currentPaidCents) {
                $this->recordEntry($payment, $amountPaidCents - $currentPaidCents, $balanceCents, 'payment', $updatedBy);
                $this->activities->record($settled ? 'payment_settled' : 'payment_partial', 'sale', $transaction->id, $updatedBy->id);
            }

            return $payment->load(['salesTransaction', 'updatedBy']);
        }, self::DEADLOCK_ATTEMPTS);
    }

    /**
     * Cancel an unpaid sale that has no payment yet (for example a returned parcel).
     *
     * Every sold item goes back into stock through a restock adjustment, the sale and
     * its balance are marked cancelled, and nothing is deleted. A sale with any money
     * received must be settled or refunded outside this flow.
     */
    public function cancel(SalesTransaction $transaction, string $reason, User $owner): SalesTransaction
    {
        if (! array_key_exists($reason, SalesTransaction::CANCEL_REASONS)) {
            throw ValidationException::withMessages(['reason' => 'Choose why this sale is cancelled.']);
        }

        return DB::transaction(function () use ($transaction, $reason, $owner) {
            $transaction = SalesTransaction::query()->lockForUpdate()->findOrFail($transaction->id);
            $payment = $transaction->unpaidPayment()->lockForUpdate()->first();

            if ($transaction->payment_status !== 'unpaid' || $payment === null || $payment->status !== 'pending'
                || $this->toCents($payment->amount_paid) !== 0 || $payment->entries()->where('amount', '>', 0)->exists()) {
                throw ValidationException::withMessages([
                    'reason' => 'Only an unpaid sale with no payment received can be cancelled.',
                ]);
            }

            $label = SalesTransaction::CANCEL_REASONS[$reason];
            $items = $transaction->items()->get()->sortBy('product_id')->values();

            foreach ($items as $item) {
                $product = Product::withTrashed()->whereKey($item->product_id)->lockForUpdate()->firstOrFail();
                $before = (int) $product->quantity;
                $after = $before + (int) $item->quantity;

                $product->update(['quantity' => $after, 'updated_by' => $owner->id]);

                InventoryAdjustment::query()->create([
                    'product_id' => $product->id,
                    'adjusted_by' => $owner->id,
                    'direction' => 'increase',
                    'quantity' => (int) $item->quantity,
                    'quantity_before' => $before,
                    'quantity_after' => $after,
                    'reason' => "Cancelled sale {$transaction->transaction_no}: {$label}",
                    'reason_kind' => InventoryAdjustment::REASON_SALE_CANCELLED,
                ]);
            }

            $payment->update([
                'status' => SalesTransaction::CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by' => $owner->id,
                'cancel_reason' => $reason,
                'updated_by' => $owner->id,
            ]);

            $transaction->update(['payment_status' => SalesTransaction::CANCELLED]);
            $this->activities->record('sale_cancelled', 'sale', $transaction->id, $owner->id);

            return $transaction;
        }, self::DEADLOCK_ATTEMPTS);
    }

    private function recordEntry(UnpaidPayment $payment, int $amountCents, int $balanceAfterCents, string $type, User $recordedBy): void
    {
        $payment->entries()->create([
            'amount' => $this->formatCents($amountCents),
            'balance_after' => $this->formatCents($balanceAfterCents),
            'entry_type' => $type,
            'recorded_by' => $recordedBy->id,
            'created_at' => now(),
        ]);
    }

    /**
     * Lock product rows in ascending ID order everywhere, so two sales that share
     * products always queue for the same row first instead of deadlocking.
     *
     * @param  array<int, array{product_id: int|string, quantity: int|string}>  $rows
     * @return list<array{product_id: int|string, quantity: int|string}>
     */
    private function inLockOrder(array $rows): array
    {
        usort($rows, fn (array $first, array $second): int => (int) $first['product_id'] <=> (int) $second['product_id']);

        return $rows;
    }

    private function rejectDuplicateProducts(array $rows): void
    {
        $productIds = array_map(fn (array $row): int => (int) $row['product_id'], $rows);

        if (count($productIds) !== count(array_unique($productIds))) {
            throw ValidationException::withMessages([
                'products' => 'A product can only be selected once per update.',
            ]);
        }
    }

    private function generateTransactionNumber(): string
    {
        do {
            $transactionNumber = 'WM'.now()->format('ymdHis').Str::upper(Str::random(3));
        } while (SalesTransaction::withoutGlobalScope(SalesTransaction::NOT_CANCELLED_SCOPE)->where('transaction_no', $transactionNumber)->exists());

        return $transactionNumber;
    }

    private function toCents(string|int|float|null $amount): int
    {
        return (int) round(((float) ($amount ?? 0)) * 100);
    }

    private function formatCents(int $amountCents): string
    {
        return number_format($amountCents / 100, 2, '.', '');
    }
}
