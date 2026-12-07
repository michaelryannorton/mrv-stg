<?php

namespace App\Notifications;

use App\Models\User;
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
        $what = $this->change ? 'Someone asked to change or remove a holiday listing' : 'A Holiday Lights submission is waiting for review';

        return (new MailMessage)
            ->subject($what)
            ->greeting("Hello {$notifiable->name},")
            ->line($what.'.')
            ->action('Open the Holiday Lights review', route('holiday.manage.index'))
            ->salutation('Mojave River Valley');
    }
}
