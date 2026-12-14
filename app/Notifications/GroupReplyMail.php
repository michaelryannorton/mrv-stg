<?php

namespace App\Notifications;

use App\Support\Groups\MailText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * That someone replied in a conversation. It carries the conversation's title and a link, not the reply or who wrote
 * it: those stay on the page, which asks who is looking.
 */
class GroupReplyMail extends Notification
{
    public function __construct(
        public string $groupName,
        public string $title,
        public string $topicUrl,
        public string $settingsUrl,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $group = MailText::plain($this->groupName);

        return (new MailMessage)
            ->subject(__('groups.mail.reply.subject', ['title' => Str::squish($this->title)]))
            ->greeting(__('groups.mail.greeting'))
            ->line(__('groups.mail.reply.intro', ['group' => $group]))
            ->line(MailText::plain($this->title))
            ->action(__('groups.mail.reply.action'), $this->topicUrl)
            ->line(__('groups.mail.event.choose', ['group' => $group, 'link' => $this->settingsUrl]))
            ->salutation(__('groups.mail.sign_off'))
            ->withSymfonyMessage(fn ($message) => $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$this->settingsUrl}>"));
    }
}
