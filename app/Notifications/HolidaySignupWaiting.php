<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\Emails\EmailWording;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Something sent to the Holiday Light Tour is waiting. It carries a link, not what the visitor typed. */
class HolidaySignupWaiting extends Notification
{
    public function __construct(public readonly bool $change) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return EmailWording::message($this->change ? 'holiday-change' : 'holiday-new', ['name' => $notifiable->name], route('holiday.manage.index'));
    }
}
