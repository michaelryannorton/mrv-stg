<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Someone asked to move another account to an address that already has one. */
class EmailInUse extends Notification
{
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('account.mail.in_use.subject'))
            ->greeting(__('account.mail.greeting'))
            ->line(__('account.mail.in_use.intro'))
            ->action(__('account.mail.in_use.action'), route('login'))
            ->salutation(__('account.mail.sign_off'));
    }
}
