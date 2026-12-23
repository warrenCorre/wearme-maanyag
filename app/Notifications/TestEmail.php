<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class TestEmail extends StoreNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        return $this->storeMail(
            'Wear Me Maanyag test email',
            'Your store email works',
            ['Password links, codes and safety notices will now arrive like this one.'],
            'You asked for this test in Settings.',
        );
    }
}
