<?php

namespace App\Notifications;

use App\Support\Emails\EmailValue;
use App\Support\Emails\EmailWording;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The code for the second sign-in step, and a link that does the same. It goes at once: a person is waiting for it. */
class SecondStepCode extends Notification
{
    public function __construct(public string $code, public string $url) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return EmailWording::message('sign-in-code', [
            'code' => EmailValue::markdown($this->code),
            'minutes' => (string) config('auth.second_step.code_minutes'),
        ], $this->url);
    }
}
