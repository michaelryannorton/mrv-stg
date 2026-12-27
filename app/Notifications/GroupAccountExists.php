<?php

namespace App\Notifications;

use App\Support\Emails\EmailWording;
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
        return EmailWording::message('group-account-exists', ['group' => $this->groupName], route('groups.join.show', $this->code));
    }
}
