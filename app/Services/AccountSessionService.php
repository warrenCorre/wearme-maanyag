<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Lists and ends an account's signed-in devices.
 *
 * Only the database session driver keeps sessions in a table, so on any other driver there is nothing
 * to list or end here; the role middleware still rejects an inactive account.
 */
class AccountSessionService
{
    public function isAvailable(): bool
    {
        return config('session.driver') === 'database';
    }

    /**
     * Sign the account out everywhere, or everywhere except the given session.
     *
     * @return int the number of sessions that ended
     */
    public function end(User $user, ?string $exceptSessionId = null): int
    {
        if (! $this->isAvailable()) {
            return 0;
        }

        return $this->sessionsOf($user)
            ->when($exceptSessionId !== null, fn (Builder $query) => $query->where('id', '!=', $exceptSessionId))
            ->delete();
    }

    /**
     * Devices with a session that has not expired, the current one first.
     *
     * @return list<array{device: string, is_current: bool, last_active: CarbonImmutable}>
     */
    public function activeFor(User $user, string $currentSessionId): array
    {
        if (! $this->isAvailable()) {
            return [];
        }

        return $this->sessionsOf($user)
            ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->getTimestamp())
            ->orderByDesc('last_activity')
            ->get(['id', 'user_agent', 'last_activity'])
            ->map(fn (object $session): array => [
                'device' => $this->deviceName((string) $session->user_agent),
                'is_current' => $session->id === $currentSessionId,
                'last_active' => CarbonImmutable::createFromTimestamp($session->last_activity, 'Asia/Manila'),
            ])
            ->sortByDesc('is_current')
            ->values()
            ->all();
    }

    private function sessionsOf(User $user): Builder
    {
        return DB::table(config('session.table', 'sessions'))->where('user_id', $user->id);
    }

    /** A plain name such as "Chrome on Windows". Edge and Opera also say "Chrome", so they are checked first. */
    private function deviceName(string $userAgent): string
    {
        $browser = $this->firstMatch($userAgent, ['Edg' => 'Edge', 'OPR/' => 'Opera', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Safari' => 'Safari']);
        $system = $this->firstMatch($userAgent, ['Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Windows' => 'Windows', 'Mac OS' => 'Mac', 'Linux' => 'Linux']);

        return match (true) {
            $browser !== null && $system !== null => "{$browser} on {$system}",
            default => $browser ?? $system ?? 'Unknown device',
        };
    }

    /**
     * @param  array<string, string>  $names
     */
    private function firstMatch(string $userAgent, array $names): ?string
    {
        foreach ($names as $needle => $name) {
            if (str_contains($userAgent, $needle)) {
                return $name;
            }
        }

        return null;
    }
}
