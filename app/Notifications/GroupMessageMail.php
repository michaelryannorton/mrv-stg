<?php

namespace App\Notifications;

use App\Support\Emails\EmailWording;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * What a leader wrote, emailed. It uses its own plain view, not the Markdown one: nothing typed can become a link
 * behind other words, and what was typed arrives as it was.
 */
class GroupMessageMail extends Notification
{
    public function __construct(
        public string $groupName,
        public string $subjectLine,
        public string $body,
        public ?string $event,
        public string $pageUrl,
        public string $settingsUrl,
        /** To a person who is not a member: the link stops all email from groups, and says so. */
        public bool $outsider = false,
        /** The group's welcome to a new member, not an announcement. */
        public bool $welcome = false,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $template = match (true) {
            $this->welcome => 'group-welcome',
            $this->event === null => 'announcement',
            default => 'announcement-event',
        };

        return EmailWording::note($template, [
            'group' => Str::squish($this->groupName),
            'subject' => $this->subjectLine,
            'event' => (string) $this->event,
            'message' => $this->body,
        ], $this->pageUrl, $this->settingsUrl, $this->outsider);
    }
}
