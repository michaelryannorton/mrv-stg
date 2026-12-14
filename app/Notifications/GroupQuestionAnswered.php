<?php

namespace App\Notifications;

use App\Support\Groups\MailText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** The organizer's answer, to the person who asked. */
class GroupQuestionAnswered extends Notification
{
    public function __construct(public string $groupName, public string $question, public string $reply) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('groups.mail.answer.subject', ['group' => $this->groupName]))
            ->greeting(__('groups.mail.greeting'))
            ->line(__('groups.mail.answer.intro', ['group' => MailText::plain($this->groupName)]))
            ->line(MailText::plain(Str::squish($this->reply)))
            ->line(__('groups.mail.answer.asked', ['question' => MailText::plain(Str::limit(Str::squish($this->question), 200))]))
            ->salutation(__('groups.mail.sign_off'));
    }
}
