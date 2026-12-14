<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The code for the second sign-in step. It goes at once: a person is waiting for it. */
class SecondStepCode extends Notification
{
    public function __construct(public string $code) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your sign-in code for Mojave River Valley')
            ->greeting('Hello,')
            ->line('Your sign-in code is:')
            ->line("**{$this->code}**")
            ->line('It works for '.config('auth.second_step.code_minutes').' minutes, in the browser where you asked for it.')
            ->line('If you did not just sign in, someone has your password. Change it, and tell the site’s administrator.')
            ->salutation('Mojave River Valley');
    }
}
