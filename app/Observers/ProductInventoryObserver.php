<?php

namespace App\Observers;

use App\Models\Product;
use App\Models\ProductInventoryRevision;
use Illuminate\Support\Facades\Auth;

class ProductInventoryObserver
{
    public function created(Product $product): void
    {
        $this->record($product);
    }

    public function updated(Product $product): void
    {
        if ($product->wasChanged([
            'product_code', 'product_name', 'quantity', 'price', 'low_stock_threshold',
            'collection_date', 'status', 'deleted_at',
        ])) {
            $this->record($product);
        }
    }

    public function deleted(Product $product): void
    {
        $this->record($product);
    }

    public function restored(Product $product): void
    {
        $this->record($product);
    }

    private function record(Product $product): void
    {
        ProductInventoryRevision::query()->create([
            'product_id' => $product->id,
            'product_code' => $product->product_code,
            'product_name' => $product->product_name,
            'quantity' => $product->quantity,
            'price' => $product->price,
            'low_stock_threshold' => $product->low_stock_threshold,
            'collection_date' => $product->collection_date?->toDateString(),
            'available' => $product->exists && $product->status === 'active' && ! $product->trashed(),
            'changed_by' => Auth::id(),
            'recorded_at' => now('UTC'),
        ]);
    }
}
