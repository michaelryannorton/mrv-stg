<?php

namespace App\Notifications;

use App\Support\Emails\EmailWording;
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
        return EmailWording::message('question-answered', [
            'group' => $this->groupName,
            'reply' => $this->reply,
            'question' => Str::limit(Str::squish($this->question), 200),
        ]);
    }
}
