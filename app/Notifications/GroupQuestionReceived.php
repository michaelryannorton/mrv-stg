<?php

namespace App\Notifications;

use App\Support\Groups\MailText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To a group's leaders: a question is waiting. What was asked stays on the site. */
class GroupQuestionReceived extends Notification
{
    public function __construct(public string $groupName, public string $url) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $group = MailText::plain($this->groupName);

        return (new MailMessage)
            ->subject(__('groups.mail.question.subject', ['group' => $this->groupName]))
            ->greeting(__('groups.mail.greeting'))
            ->line(__('groups.mail.question.intro', ['group' => $group]))
            ->action(__('groups.mail.question.action'), $this->url)
            ->salutation(__('groups.mail.sign_off'));
    }
}
