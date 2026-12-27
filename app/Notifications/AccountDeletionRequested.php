<?php

namespace App\Notifications;

use App\Support\Emails\EmailWording;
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
        return EmailWording::message('deletion-requested', [], route('admin.users.edit', $this->userId));
    }
}
