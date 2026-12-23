<?php

namespace App\Services;

use App\Models\Product;
use App\Models\SalesTransactionItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class QuickPickService
{
    private const DAYS = 90;

    /**
     * Products to offer for one-tap adding in New sale, most units sold in the last 90 days first.
     * The Store Owner gets the store's best sellers. A Cashier only gets what they sold themselves,
     * because store-wide figures are the Owner's.
     *
     * @param  Collection<int, Product>  $sellable
     * @return Collection<int, Product>
     */
    public function for(User $user, Collection $sellable, int $limit = 3): Collection
    {
        $ranked = SalesTransactionItem::query()
            ->whereIn('product_id', $sellable->modelKeys())
            ->whereHas('salesTransaction', fn (Builder $sale): Builder => $sale
                ->where('transaction_date', '>=', CarbonImmutable::now('Asia/Manila')->startOfDay()->subDays(self::DAYS)->utc())
                ->when(! $user->isStoreOwner(), fn (Builder $own): Builder => $own->where('recorded_by', $user->id)))
            ->selectRaw('product_id, SUM(quantity) as units')
            ->groupBy('product_id')
            ->orderByDesc('units')
            ->orderBy('product_id')
            ->limit($limit)
            ->pluck('product_id');

        return $ranked->map(fn (int $id): ?Product => $sellable->firstWhere('id', $id))->filter()->values()->toBase();
    }
}
