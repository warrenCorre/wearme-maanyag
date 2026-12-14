<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\ProfileVerificationCode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Throwable;

class ProfileVerificationService
{
    private const EXPIRED = 'This verification has expired or been replaced. Request a new code.';

    public function __construct(private StoreActivityRecorder $activities) {}

    public function canDeliver(): bool
    {
        $mailer = config('mail.default');

        return in_array(config("mail.mailers.{$mailer}.transport"), ['smtp', 'ses', 'ses-v2', 'postmark', 'resend', 'mailgun', 'sendmail'], true);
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

    /** One outstanding request per account. A failed delivery cannot be confirmed. */
    public function send(User $user, string $session, string $purpose, ?string $newEmail): ?string
    {
        if (! $this->canDeliver()) {
            return 'Email delivery is unavailable. Ask the administrator to configure email before making this change.';
        }

        $key = $this->key($user);
        if (! Cache::add($key.':cooldown', true, 60)) {
            return 'Please wait one minute between code requests.';
        }

        $code = $this->code();
        $other = $purpose === 'email' ? $this->code() : null;
        while ($other === $code) {
            $other = $this->code();
        }

        $challenge = [
            'binding' => $this->binding($user, $session, $purpose),
            'email' => $newEmail,
            'digest' => $this->digest($code, $other),
            'expires' => now()->addMinutes(10)->timestamp,
            'remaining' => 5,
        ];

        $lock = Cache::lock($key.':lock', 90);
        if (! $lock->get()) {
            return 'Verification is already in progress. Please try again shortly.';
        }

        try {
            Cache::forget($key);
            try {
                Notification::route('mail', $user->email)->notify(new ProfileVerificationCode($code, $purpose));
                if ($other !== null) {
                    Notification::route('mail', $newEmail)->notify(new ProfileVerificationCode($other, $purpose, true));
                }
            } catch (Throwable) {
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

    /** @param array{code: string, new_code?: string, password?: string} $values */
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

            if (! hash_equals($challenge['digest'], $this->digest($values['code'], $values['new_code'] ?? null))) {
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

            return DB::transaction(function () use ($user, $session, $purpose, $values, $challenge): ?string {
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

    private function digest(string $code, ?string $other): string
    {
        return hash_hmac('sha256', $code.'|'.$other, config('app.key'));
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
