<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ProfileVerificationCode extends Notification
{
    public function __construct(
        public readonly string $code,
        public readonly string $purpose,
        public readonly bool $newAddress = false,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $action = $this->newAddress ? 'verify your new email address' : "approve the change to your {$this->purpose}";

        return (new MailMessage)
            ->subject('Wear Me Maanyag verification code')
            ->line("Use this code to {$action}.")
            ->line("**{$this->code}**")
            ->line('It expires in 10 minutes. Do not share it with anyone.')
            ->line('If you did not request this change, leave the code unused and contact your store owner.');
    }
}
