<?php

namespace App\Notifications;

use App\Support\Groups\MailText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the current address that a change was asked for, so that a change the person did not ask for is noticed. */
class EmailChangeRequested extends Notification
{
    public function __construct(public readonly string $newEmail) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('account.mail.change_requested.subject'))
            ->greeting(__('account.mail.greeting'))
            ->line(__('account.mail.change_requested.intro', ['email' => MailText::plain($this->newEmail)]))
            ->line(__('account.mail.change_requested.later'))
            ->line(__('account.mail.change_requested.not_you'))
            ->action(__('account.mail.change_requested.action'), route('profile.edit'))
            ->salutation(__('account.mail.sign_off'));
    }
}
