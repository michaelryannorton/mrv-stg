<?php

namespace App\Notifications;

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
        $group = Str::squish($this->groupName);

        return (new MailMessage)
            ->subject($this->welcome
                ? Str::squish($this->subjectLine)
                : __('groups.mail.message.subject', ['group' => $group, 'subject' => Str::squish($this->subjectLine)]))
            ->view(['emails.group-message', 'emails.group-message-text'], [
                'intro' => match (true) {
                    $this->welcome => __('groups.mail.welcome.intro', ['group' => $group]),
                    $this->event === null => __('groups.mail.message.announcement', ['group' => $group]),
                    default => __('groups.mail.message.event', ['group' => $group, 'event' => $this->event]),
                },
                'heading' => $this->subjectLine,
                'body' => $this->body,
                'pageUrl' => $this->pageUrl,
                'settingsUrl' => $this->settingsUrl,
                'settingsLabel' => __($this->outsider ? 'groups.mail.message.choose_outsider' : 'groups.mail.message.choose', ['group' => $group]),
                'group' => $group,
            ])
            ->withSymfonyMessage(fn ($message) => $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$this->settingsUrl}>"));
    }
}
