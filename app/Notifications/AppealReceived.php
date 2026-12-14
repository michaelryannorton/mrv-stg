<?php

namespace App\Notifications;

use App\Support\Groups\MailText;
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
        return (new MailMessage)
            ->subject('An appeal in Groups')
            ->greeting('Hello,')
            ->line('A person appealed against a decision. Group: '.MailText::plain($this->groupName).'.')
            ->action('Open the appeals', route('groups.appeals.index'))
            ->salutation('Mojave River Valley');
    }
}
