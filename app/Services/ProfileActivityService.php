<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\StoreActivity;
use App\Models\User;
use App\Services\Assistant\AssistantCurrentActivityService;
use Illuminate\Support\Collection;

class ProfileActivityService
{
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

    /**
     * The person's own latest actions, newest first. Names of the records are for the Store Owner only,
     * and no amounts or customers are included for anyone.
     *
     * @return Collection<int, array{label: string, name: string|null, icon: string, time: string}>
     */
    public function recentFor(User $user, int $limit = 6): Collection
    {
        $events = StoreActivity::query()
            ->where('actor_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
        $names = $user->isStoreOwner() ? $this->names($events) : [];

        return $events->map(fn (StoreActivity $event): array => [
            'label' => AssistantCurrentActivityService::eventLabel($event->event_type),
            'name' => $names[$event->subject_type][$event->subject_id] ?? null,
            'icon' => self::ICONS[$event->subject_type] ?? 'user-check',
            'time' => $this->time($event),
        ])->toBase();
    }

    /**
     * @param  Collection<int, StoreActivity>  $events
     * @return array<string, array<int, string>>
     */
    private function names(Collection $events): array
    {
        $ids = fn (string $type): array => $events->where('subject_type', $type)->pluck('subject_id')->unique()->all();

        return [
            'product' => Product::withTrashed()->whereIn('id', $ids('product'))->pluck('product_name', 'id')->all(),
            'category' => Category::query()->whereIn('id', $ids('category'))->pluck('category_name', 'id')->all(),
            'cashier' => User::withTrashed()->whereIn('id', $ids('cashier'))->pluck('name', 'id')->all(),
        ];
    }

    private function time(StoreActivity $event): string
    {
        $at = $event->created_at->copy()->setTimezone('Asia/Manila');

        return match (true) {
            $at->isToday() => 'Today, '.$at->format('g:i A'),
            $at->isYesterday() => 'Yesterday, '.$at->format('g:i A'),
            default => $at->format('M j, Y'),
        };
    }
}
