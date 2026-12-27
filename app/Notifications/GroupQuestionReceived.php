<?php

namespace App\Notifications;

use App\Support\Emails\EmailWording;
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
        return EmailWording::message('question-received', ['group' => $this->groupName], $this->url);
    }
}
