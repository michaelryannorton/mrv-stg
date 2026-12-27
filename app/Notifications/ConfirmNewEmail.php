<?php

namespace App\Notifications;

use App\Support\Account\EmailChange;
use App\Support\Emails\EmailWording;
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
        return EmailWording::message('confirm-new-address', ['hours' => (string) EmailChange::HOURS], $this->link);
    }
}
