<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class ProfileVerificationCode extends StoreNotification
{
    public function __construct(
        public readonly string $code,
        public readonly string $purpose,
        public readonly bool $newAddress = false,
    ) {}

    public function toMail(object $notifiable): MailMessage
    {
        $action = $this->newAddress ? 'confirm your new email address' : "change your {$this->purpose}";

        return $this->storeMail(
            'Your Wear Me Maanyag code',
            'Your code',
            ["Type this code in the store system to {$action}. It expires in 10 minutes."],
            "Never share this code. Wasn't you? Leave it unused and change your password.",
            code: $this->code,
        );
    }
}
