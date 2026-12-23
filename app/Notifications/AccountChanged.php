<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class AccountChanged extends StoreNotification
{
    /** @param 'email'|'password' $changed */
    public function __construct(
        public readonly string $changed,
        public readonly string $changedAt,
        public readonly bool $byOwner = false,
    ) {}

    public function toMail(object $notifiable): MailMessage
    {
        $who = $this->byOwner ? 'The Store Owner changed' : 'You changed';
        $lines = ["{$who} the {$this->changed} of your account on {$this->changedAt} (Philippine time)."];

        if ($this->changed === 'email') {
            $lines[] = 'This address no longer signs in to the store system.';
        }

        return $this->storeMail(
            "Your Wear Me Maanyag {$this->changed} was changed",
            "Your {$this->changed} was changed",
            $lines,
            $this->byOwner
                ? 'Not expecting this? Ask the Store Owner.'
                : ($this->changed === 'password'
                    ? "Wasn't you? Use Forgot password on the login page right away."
                    : "Wasn't you? Contact whoever manages the store system right away."),
        );
    }
}
