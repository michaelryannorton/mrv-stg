<?php

namespace App\Notifications;

use App\Models\GroupSignup;
use App\Support\Groups\MailText;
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
        return (new MailMessage)
            ->subject(__('groups.mail.confirm_signup.subject'))
            ->greeting(__('groups.mail.greeting'))
            ->line(__('groups.mail.confirm_signup.intro', ['group' => MailText::plain($this->groupName)]))
            ->action(__('groups.mail.confirm_signup.action'), route('groups.join.confirm', $this->token))
            ->line(__('groups.mail.confirm_signup.works', ['hours' => GroupSignup::HOURS]))
            ->line(__('groups.mail.confirm_signup.ignore'))
            ->salutation(__('groups.mail.sign_off'));
    }
}
