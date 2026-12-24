<?php

namespace App\Services;

use App\Models\StoreActivity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class ProfileActivityService
{
    public function __construct(private StoreActivityHistoryService $history) {}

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
            ->whereNotIn('event_type', StoreActivityHistoryService::AUTOMATIC)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        return $this->history->describe($events)->map(fn (array $row): array => [
            'label' => $row['label'],
            'name' => $user->isStoreOwner() ? $row['name'] : null,
            'icon' => $row['icon'],
            'time' => $this->time($row['at']),
        ]);
    }

    private function time(CarbonImmutable $at): string
    {
        return match (true) {
            $at->isToday() => 'Today, '.$at->format('g:i A'),
            $at->isYesterday() => 'Yesterday, '.$at->format('g:i A'),
            default => $at->format('M j, Y'),
        };
    }
}
