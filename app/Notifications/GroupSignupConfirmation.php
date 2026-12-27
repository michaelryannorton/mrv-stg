<?php

namespace App\Notifications;

use App\Models\GroupSignup;
use App\Support\Emails\EmailWording;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Asks a new person to confirm their address. It repeats nothing they typed, since anyone can type any address. */
class GroupSignupConfirmation extends Notification
{
    public function __construct(public readonly string $groupName, public readonly string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return EmailWording::message('group-signup-confirm', [
            'group' => $this->groupName,
            'hours' => (string) GroupSignup::HOURS,
        ], route('groups.join.confirm', $this->token));
    }
}
