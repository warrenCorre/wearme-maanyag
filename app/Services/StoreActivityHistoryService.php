<?php

namespace App\Services;

use App\Models\Category;
use App\Models\InventoryAdjustment;
use App\Models\Product;
use App\Models\SalesTransaction;
use App\Models\StoreActivity;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\Assistant\AssistantCurrentActivityService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * The activity record in words: what was done, to which record, by whom and when.
 * Amounts, customers and old or new values are never included.
 */
class StoreActivityHistoryService
{
    /** Filter name => the kinds of record it covers. */
    public const TYPES = [
        'sales' => ['sale'],
        'products' => ['product', 'category'],
        'stock' => ['adjustment'],
        'accounts' => ['cashier', 'user'],
        'settings' => ['store_setting', 'record_backup'],
    ];

    /** Done by the daily schedule. They are saved under the Owner who turned the setting on, who did not do them by hand. */
    public const AUTOMATIC = ['customer_details_cleared'];

    /** @var array<string, string> */
    private const ICONS = [
        'product' => 'products',
        'category' => 'tag',
        'adjustment' => 'sliders',
        'sale' => 'sales',
        'cashier' => 'cashiers',
        'store_setting' => 'settings',
        'record_backup' => 'download',
    ];

    /** @var array<string, string> */
    private const SETTING_NAMES = [
        StoreSettingsService::LOW_STOCK_THRESHOLD => 'Low-stock alert',
        StoreSettingsService::RECEIPT_MESSAGE => 'Receipt message',
        StoreSettingsService::CLEAR_CUSTOMER_DETAILS => 'Clear customer details',
    ];

    /**
     * Everyone's actions, newest first.
     *
     * @param  array{type?: string|null, person?: int|string|null, from?: string|null, to?: string|null}  $filters
     * @return LengthAwarePaginator<int, array{label: string, name: string|null, icon: string, at: CarbonImmutable, actor: User|null}>
     */
    public function page(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $events = StoreActivity::query()
            ->when(self::TYPES[$filters['type'] ?? ''] ?? null, fn ($query, array $subjects) => $query->whereIn('subject_type', $subjects))
            ->when($filters['person'] ?? null, fn ($query, int|string $person) => $query->where('actor_id', (int) $person)->whereNotIn('event_type', self::AUTOMATIC))
            ->when($filters['from'] ?? null, fn ($query, string $from) => $query->where('created_at', '>=', $this->dayStart($from)->utc()))
            ->when($filters['to'] ?? null, fn ($query, string $to) => $query->where('created_at', '<', $this->dayStart($to)->addDay()->utc()))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
        $actors = User::withTrashed()->whereIn('id', $events->pluck('actor_id')->unique())->get()->keyBy('id');
        $rows = $this->describe($events->getCollection())->map(fn (array $row, int $index): array => [
            ...$row,
            'actor' => in_array($events[$index]->event_type, self::AUTOMATIC, true) ? null : $actors->get($events[$index]->actor_id),
        ]);

        return $events->setCollection($rows);
    }

    /**
     * Everyone who has done something, removed accounts included, for the person filter.
     *
     * @return Collection<int, string>
     */
    public function people(): Collection
    {
        return User::withTrashed()
            ->whereIn('id', StoreActivity::query()->whereNotIn('event_type', self::AUTOMATIC)->select('actor_id'))
            ->orderBy('name')
            ->pluck('name', 'id');
    }

    /**
     * @param  Collection<int, StoreActivity>  $events
     * @return Collection<int, array{label: string, name: string|null, icon: string, at: CarbonImmutable}>
     */
    public function describe(Collection $events): Collection
    {
        $names = $this->names($events);

        return $events->map(fn (StoreActivity $event): array => [
            'label' => $event->event_type === 'sale_created_unpaid' ? 'Unpaid sale recorded' : AssistantCurrentActivityService::eventLabel($event->event_type),
            'name' => $names[$event->subject_type][$event->subject_id] ?? null,
            'icon' => self::ICONS[$event->subject_type] ?? 'user-check',
            'at' => $event->created_at->toImmutable()->setTimezone('Asia/Manila'),
        ])->toBase();
    }

    /**
     * Records deleted for good have no name left.
     *
     * @param  Collection<int, StoreActivity>  $events
     * @return array<string, array<int, string|null>>
     */
    private function names(Collection $events): array
    {
        $ids = fn (string ...$types): array => $events->whereIn('subject_type', $types)->pluck('subject_id')->unique()->values()->all();
        $adjusted = InventoryAdjustment::query()->whereIn('id', $ids('adjustment'))->pluck('product_id', 'id');
        $products = Product::withTrashed()->whereIn('id', [...$ids('product'), ...$adjusted])->pluck('product_name', 'id')->all();
        $accounts = User::withTrashed()->whereIn('id', $ids('cashier', 'user'))->pluck('name', 'id')->all();

        return [
            'product' => $products,
            'category' => Category::query()->whereIn('id', $ids('category'))->pluck('category_name', 'id')->all(),
            'adjustment' => $adjusted->map(fn (?int $productId): ?string => $products[$productId] ?? null)->all(),
            'sale' => SalesTransaction::query()->withoutGlobalScope(SalesTransaction::NOT_CANCELLED_SCOPE)
                ->whereIn('id', $ids('sale'))->pluck('transaction_no', 'id')->all(),
            'cashier' => $accounts,
            'user' => $accounts,
            'store_setting' => StoreSetting::query()->whereIn('id', $ids('store_setting'))->pluck('setting_key', 'id')
                ->map(fn (string $key): ?string => self::SETTING_NAMES[$key] ?? null)->all(),
            'record_backup' => collect($ids('record_backup'))
                ->mapWithKeys(fn (int $month): array => [$month => CarbonImmutable::createFromFormat('!Ym', (string) $month)->format('F Y')])->all(),
        ];
    }

    private function dayStart(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Asia/Manila');
    }
}
