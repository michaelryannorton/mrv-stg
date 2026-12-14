<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells an administrator that a person asked for their account to be deleted. */
class AccountDeletionRequested extends Notification
{
    public function __construct(public readonly int $userId) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('A request to delete an account')
            ->greeting('Hello,')
            ->line('A person asked for their account to be deleted. Open it to see who, and remove it there.')
            ->action('Open the account', route('admin.users.edit', $this->userId))
            ->salutation('Mojave River Valley');
    }
}
