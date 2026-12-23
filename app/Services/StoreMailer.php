<?php

namespace App\Services;

use App\Notifications\AccountChanged;
use Illuminate\Notifications\Notification as MailNotice;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Sends the store's own emails. A failed email never breaks the page that asked for it, and the log
 * keeps only the kind of failure, never an address, a code or a link.
 */
class StoreMailer
{
    public function canDeliver(): bool
    {
        $mailer = config('mail.default');

        return in_array(config("mail.mailers.{$mailer}.transport"), ['smtp', 'ses', 'ses-v2', 'postmark', 'resend', 'mailgun', 'sendmail'], true);
    }

    /** @return string|null What went wrong, in words the Store Owner can act on, or null when the email was accepted. */
    public function send(string $address, MailNotice $notice): ?string
    {
        if (! $this->canDeliver()) {
            return "The store's email isn't set up yet.";
        }

        try {
            Notification::route('mail', $address)->notify($notice);

            return null;
        } catch (Throwable $exception) {
            Log::warning('A store email could not be sent', [
                'notice' => class_basename($notice), 'exception' => $exception::class, 'code' => $exception->getCode(),
            ]);

            return match (true) {
                str_contains($exception->getMessage(), 'Failed to authenticate') => 'The email provider refused the sign-in. Check the email address and its app password.',
                str_contains($exception->getMessage(), 'Connection could not be established') => "The app couldn't reach the email provider. Check the mail host and port.",
                default => "The email couldn't be sent. Check the mail settings, then try again.",
            };
        }
    }

    /** Send once the page has been answered, so nobody waits for the email provider. */
    public function sendLater(string $address, MailNotice $notice): void
    {
        if ($this->canDeliver()) {
            defer(fn (): ?string => $this->send($address, $notice));
        }
    }

    /** Tell someone that their sign-in details changed. An email change is told to the old address. */
    public function noticeOfChange(string $address, string $changed, bool $byOwner = false): void
    {
        $this->sendLater($address, new AccountChanged($changed, now('Asia/Manila')->format('F j, Y, g:i A'), $byOwner));
    }
}
