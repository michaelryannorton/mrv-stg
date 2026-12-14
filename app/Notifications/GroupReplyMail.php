<?php

namespace App\Notifications;

use App\Support\Groups\MailText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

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
        $group = MailText::plain($this->groupName);

        return (new MailMessage)
            ->subject(__("groups.mail.{$this->kind}.subject", ['title' => Str::squish($this->title)]))
            ->greeting(__('groups.mail.greeting'))
            ->line(__("groups.mail.{$this->kind}.intro", ['group' => $group]))
            ->line(MailText::plain($this->title))
            ->action(__("groups.mail.{$this->kind}.action"), $this->topicUrl)
            ->line(__('groups.mail.event.choose', ['group' => $group, 'link' => $this->settingsUrl]))
            ->salutation(__('groups.mail.sign_off'))
            ->withSymfonyMessage(fn ($message) => $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$this->settingsUrl}>"));
    }
}
