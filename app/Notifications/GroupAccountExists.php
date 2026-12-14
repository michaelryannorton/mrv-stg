<?php

namespace App\Notifications;

use App\Support\Groups\MailText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent in place of the confirmation when the address already has an account, so the screen says the same thing
 * either way and does not reveal which addresses have accounts.
 */
class GroupAccountExists extends Notification
{
    public function __construct(public readonly string $groupName, public readonly string $code) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('groups.mail.account_exists.subject'))
            ->greeting(__('groups.mail.greeting'))
            ->line(__('groups.mail.account_exists.intro', ['group' => MailText::plain($this->groupName)]))
            ->action(__('groups.mail.account_exists.action'), route('groups.join.show', $this->code))
            ->line(__('groups.mail.account_exists.ignore'))
            ->salutation(__('groups.mail.sign_off'));
    }
}
