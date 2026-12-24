<?php

namespace App\Services;

use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesTransactionService
{
    /**
     * Retry the whole sale if the database picks it as a deadlock victim.
     */
    private const DEADLOCK_ATTEMPTS = 3;

    public function __construct(private StoreActivityRecorder $activities) {}

    public function createPaidSale(array $data, User $recordedBy): SalesTransaction
    {
        if (($data['payment_status'] ?? null) !== 'paid') {
            throw ValidationException::withMessages([
                'payment_status' => 'Only paid sales are available in this Sales Transactions slice.',
            ]);
        }

        return DB::transaction(function () use ($data, $recordedBy) {
            $items = collect($data['items'] ?? [])
                ->filter(fn (array $item) => filled($item['product_id'] ?? null))
                ->values();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Add at least one product to the sale.',
                ]);
            }

            $productIds = $items->pluck('product_id')->map(fn ($id) => (int) $id);

            if ($productIds->duplicates()->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'A product can only be added once to the same sale.',
                ]);
            }

            $products = Product::query()
                ->whereIn('id', $productIds->all())
                ->where('status', 'active')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($products->count() !== $productIds->count()) {
                throw ValidationException::withMessages([
                    'items' => 'One or more selected products are no longer available.',
                ]);
            }

            $preparedItems = [];
            $totalCents = 0;

            foreach ($items as $index => $item) {
                $productId = (int) $item['product_id'];
                $quantity = (int) $item['quantity'];
                $product = $products->get($productId);

                if ($quantity > $product->quantity) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" => "Not enough stock for {$product->product_name}. Available quantity: {$product->quantity}.",
                    ]);
                }

                $unitPriceCents = Money::toCents($product->price);
                $subtotalCents = $unitPriceCents * $quantity;
                $totalCents += $subtotalCents;

                $preparedItems[] = [
                    'product' => $product,
                    'expected_price' => $item['expected_price'] ?? null,
                    'quantity' => $quantity,
                    'unit_price' => Money::fromCents($unitPriceCents),
                    'subtotal' => Money::fromCents($subtotalCents),
                ];
            }

            SaleLineChecks::rejectChangedPrices($preparedItems, 'items');
            SaleLineChecks::rejectTooLargeTotal($totalCents, 'items');

            $transaction = SalesTransaction::create([
                'transaction_no' => SalesTransaction::newNumber(),
                'sale_type' => $data['sale_type'],
                'online_platform' => $data['online_platform'] ?? '',
                'customer_name' => $data['customer_name'] ?? null,
                'customer_contact' => $data['customer_contact'] ?? null,
                'delivery_address' => $data['delivery_address'] ?? null,
                'total_amount' => Money::fromCents($totalCents),
                'payment_status' => 'paid',
                'recorded_by' => $recordedBy->id,
                'transaction_date' => now(),
                'form_key' => $data['form_key'] ?? null,
            ]);

            foreach ($preparedItems as $preparedItem) {
                $product = $preparedItem['product'];

                $product->update([
                    'quantity' => $product->quantity - $preparedItem['quantity'],
                    'updated_by' => $recordedBy->id,
                ]);

                $transaction->items()->create([
                    'product_id' => $product->id,
                    'quantity' => $preparedItem['quantity'],
                    'unit_price' => $preparedItem['unit_price'],
                    'subtotal' => $preparedItem['subtotal'],
                ]);
            }

            $this->activities->record('sale_created_paid', 'sale', $transaction->id, $recordedBy->id);

            return $transaction->load('items.product');
        }, self::DEADLOCK_ATTEMPTS);
    }
}
