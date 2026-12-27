<?php

namespace App\Notifications;

use App\Support\Emails\EmailWording;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells an administrator about a new appeal. What was written stays on the site, not in the email. */
class AppealReceived extends Notification
{
    public function __construct(public readonly string $groupName) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return EmailWording::message('appeal-received', ['group' => $this->groupName], route('groups.appeals.index'));
    }
}
