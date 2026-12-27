<?php

namespace App\Notifications;

use App\Support\Account\SignInLink;
use App\Support\Emails\EmailWording;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The link a person asked for to sign in without a password. It goes at once: they are waiting for it. */
class SignInLinkMail extends Notification
{
    public function __construct(public string $url) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return EmailWording::message('sign-in-link', ['minutes' => (string) SignInLink::minutes()], $this->url);
    }
}
