<?php

namespace App\Notifications;

use App\Support\Emails\EmailValue;
use App\Support\Emails\EmailWording;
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
        return EmailWording::message('address-change-notice', ['email' => EmailValue::address($this->newEmail)], route('profile.edit'));
    }
}
