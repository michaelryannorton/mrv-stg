<?php

namespace App\Notifications;

use App\Support\Account\EmailChange;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent to the address someone asked to move their account to. It repeats nothing they typed. */
class ConfirmNewEmail extends Notification
{
    public function __construct(public readonly string $link) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('account.mail.confirm_new.subject'))
            ->greeting(__('account.mail.greeting'))
            ->line(__('account.mail.confirm_new.intro'))
            ->action(__('account.mail.confirm_new.action'), $this->link)
            ->line(__('account.mail.confirm_new.works', ['hours' => EmailChange::HOURS]))
            ->line(__('account.mail.confirm_new.ignore'))
            ->salutation(__('account.mail.sign_off'));
    }
}
