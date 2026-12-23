<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** One look and one sender name for every email the store sends. */
abstract class StoreNotification extends Notification
{
    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    abstract public function toMail(object $notifiable): MailMessage;

    /**
     * @param  list<string>  $lines
     * @param  array{label: string, url: string}|null  $action
     */
    protected function storeMail(string $subject, string $heading, array $lines, string $footnote, ?string $code = null, ?array $action = null): MailMessage
    {
        return (new MailMessage)
            ->from(config('mail.from.address'), 'Wear Me Maanyag')
            ->subject($subject)
            ->view(['emails.store', 'emails.store-text'], [
                'heading' => $heading, 'lines' => $lines, 'footnote' => $footnote, 'code' => $code, 'action' => $action, 'logo' => $this->logo(),
            ]);
    }

    /** Email apps can only fetch the logo from a public address, so a copy on someone's own computer sends the store name alone. */
    private function logo(): ?string
    {
        $address = rtrim((string) config('app.url'), '/');

        return str_starts_with($address, 'https://') ? $address.'/images/email-logo.png' : null;
    }

    /** Links in production always use the store's own address, whatever host the request claimed to be for. */
    protected function link(string $route, array $parameters = []): string
    {
        return app()->isProduction()
            ? rtrim((string) config('app.url'), '/').route($route, $parameters, false)
            : route($route, $parameters);
    }
}
