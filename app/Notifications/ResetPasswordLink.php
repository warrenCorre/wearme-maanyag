<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use SensitiveParameter;

class ResetPasswordLink extends StoreNotification
{
    public readonly string $url;

    public function __construct(#[SensitiveParameter] public readonly string $token, string $email)
    {
        $this->url = $this->link('password.reset', ['token' => $token, 'email' => $email]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->storeMail(
            'Reset your Wear Me Maanyag password',
            'Set a new password',
            ['Someone asked to reset the password for this email. Press the button to choose a new one.', 'The link works once and expires in '.config('auth.passwords.users.expire').' minutes.'],
            "Wasn't you? Ignore this email. Your password stays the same.",
            action: ['label' => 'Set new password', 'url' => $this->url],
        );
    }
}
