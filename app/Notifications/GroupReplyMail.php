<?php

namespace App\Notifications;

use App\Support\Emails\EmailValue;
use App\Support\Emails\EmailWording;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * That someone started a conversation, or replied in one. It carries the conversation's title and a link, not what was
 * written or who wrote it: those stay on the page, which asks who is looking.
 */
class GroupReplyMail extends Notification
{
    public function __construct(
        public string $groupName,
        public string $title,
        public string $topicUrl,
        public string $settingsUrl,
        /** 'reply' or 'new_topic'. */
        public string $kind = 'reply',
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return EmailWording::message("conversation-{$this->kind}", [
            'group' => $this->groupName,
            'title' => $this->title,
            'choices' => EmailWording::phrase('choices', ['group' => $this->groupName, 'link' => EmailValue::markdown($this->settingsUrl)]),
        ], $this->topicUrl)->unsubscribe($this->settingsUrl);
    }
}
