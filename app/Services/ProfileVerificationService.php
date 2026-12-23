<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\ProfileVerificationCode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

class ProfileVerificationService
{
    private const EXPIRED = 'This verification has expired or been replaced. Request a new code.';

    public function __construct(private StoreActivityRecorder $activities, private StoreMailer $mailer) {}

    public function canDeliver(): bool
    {
        return $this->mailer->canDeliver();
    }

    /** @return array{email: ?string, expires: int}|null */
    public function pending(User $user, string $session, string $purpose): ?array
    {
        $challenge = Cache::get($this->key($user));
        if (! $this->matches($challenge, $user, $session, $purpose)) {
            return null;
        }

        return ['email' => $challenge['email'], 'expires' => $challenge['expires']];
    }

    /** Leaving the code step ends it, so the next change starts at the current password again. */
    public function cancel(User $user, string $session): void
    {
        if ($this->pending($user, $session, 'password') !== null || $this->pending($user, $session, 'email') !== null) {
            Cache::forget($this->key($user));
        }
    }

    /** Seconds until this account may be sent another code. */
    public function wait(User $user): int
    {
        return max(0, (int) Cache::get($this->key($user).':cooldown') - now()->timestamp);
    }

    /** One outstanding request per account. A failed delivery cannot be confirmed. */
    public function send(User $user, string $session, string $purpose, ?string $newEmail): ?string
    {
        if (! $this->canDeliver()) {
            return 'Email delivery is unavailable. Ask the administrator to configure email before making this change.';
        }

        $key = $this->key($user);
        if (! Cache::add($key.':cooldown', now()->addMinute()->timestamp, 60)) {
            return 'Please wait one minute between code requests.';
        }

        $code = $this->code();

        $challenge = [
            'binding' => $this->binding($user, $session, $purpose),
            'email' => $newEmail,
            'digest' => $this->digest($code),
            'expires' => now()->addMinutes(10)->timestamp,
            'remaining' => 5,
        ];

        $lock = Cache::lock($key.':lock', 90);
        if (! $lock->get()) {
            return 'Verification is already in progress. Please try again shortly.';
        }

        try {
            Cache::forget($key);
            // A new email is confirmed from its own inbox, so an old address that no longer works cannot block the change.
            if ($this->mailer->send($newEmail ?? $user->email, new ProfileVerificationCode($code, $purpose)) !== null) {
                return 'I could not send the verification email. Please try again in a minute.';
            }

            if (! Cache::put($key, $challenge, 600)) {
                return self::EXPIRED;
            }

            return null;
        } finally {
            $lock->release();
        }
    }

    /** @param array{code: string, password?: string} $values */
    public function confirm(User $user, string $session, string $purpose, array $values): ?string
    {
        $key = $this->key($user);
        $lock = Cache::lock($key.':lock', 15);
        if (! $lock->get()) {
            return 'Verification is already in progress. Please try again shortly.';
        }

        try {
            $challenge = Cache::get($key);
            if (! $this->matches($challenge, $user, $session, $purpose)) {
                return self::EXPIRED;
            }

            if (! hash_equals($challenge['digest'], $this->digest($values['code']))) {
                $seconds = $challenge['expires'] - now()->timestamp;
                if (--$challenge['remaining'] <= 0 || $seconds <= 0 || ! Cache::put($key, $challenge, $seconds)) {
                    Cache::forget($key);

                    return 'Too many attempts or the code expired. Request a new code.';
                }

                return 'Check the verification code and try again.';
            }

            if (! Cache::forget($key)) {
                return self::EXPIRED;
            }

            $oldEmail = $user->email;
            $error = DB::transaction(function () use ($user, $session, $purpose, $values, $challenge): ?string {
                $account = User::query()->lockForUpdate()->findOrFail($user->id);
                if ($account->status !== 'active' || ! $this->matches($challenge, $account, $session, $purpose)) {
                    return self::EXPIRED;
                }

                if ($purpose === 'email' && User::withTrashed()->where('email', $challenge['email'])->exists()) {
                    return 'That email is already in use. Start again with a different email.';
                }

                Password::deleteToken($account);
                $account->update([$purpose => $purpose === 'email' ? $challenge['email'] : $values['password']]);
                if ($purpose === 'email') {
                    Password::deleteToken($account);
                }

                $this->activities->record('profile_updated', 'user', $account->id, $account->id);

                return null;
            });

            if ($error === null) {
                $this->mailer->noticeOfChange($oldEmail, $purpose);
            }

            return $error;
        } finally {
            $lock->release();
        }
    }

    private function key(User $user): string
    {
        return 'profile:verify:'.$user->id;
    }

    private function code(): string
    {
        return sprintf('%06d', random_int(0, 999999));
    }

    private function digest(string $code): string
    {
        return hash_hmac('sha256', $code, config('app.key'));
    }

    private function binding(User $user, string $session, string $purpose): string
    {
        return hash('sha256', implode('|', [$user->id, $session, $purpose, $user->email, $user->password]));
    }

    /** @param array{binding: string, expires: int}|null $challenge */
    private function matches(?array $challenge, User $user, string $session, string $purpose): bool
    {
        return $challenge !== null && $challenge['expires'] > now()->timestamp
            && hash_equals($challenge['binding'], $this->binding($user, $session, $purpose));
    }
}
