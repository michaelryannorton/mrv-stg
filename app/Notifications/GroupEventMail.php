<?php

namespace App\Notifications;

use App\Support\Groups\MailText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** One message about one group event. */
class GroupEventMail extends Notification
{
    public function __construct(
        public string $kind,
        public string $groupName,
        public string $title,
        public string $when,
        public ?string $place,
        public string $eventUrl,
        public string $settingsUrl,
        /** To a person who is not a member: the link stops all email from groups, and says so. */
        public bool $outsider = false,
        /** A short reason the leader gave, shown under the first line. */
        public ?string $note = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $title = MailText::plain($this->title);
        $group = MailText::plain($this->groupName);

        $mail = (new MailMessage)
            // The subject is plain text, so the title keeps its punctuation there; the lines below are read as Markdown.
            ->subject(__("groups.mail.event.{$this->kind}.subject", ['title' => Str::squish($this->title)]))
            ->greeting(__('groups.mail.greeting'))
            ->line(__("groups.mail.event.{$this->kind}.intro", ['group' => $group]));
        if ($this->note !== null && trim($this->note) !== '') {
            $mail->line(__('groups.mail.event.note', ['note' => MailText::plain($this->note)]));
        }
        $mail->line($title)
            ->line(__('groups.mail.event.when', ['when' => $this->when]));
        if ($this->place !== null) {
            $mail->line(__('groups.mail.event.where', ['place' => MailText::plain($this->place)]));
        }

        return $mail
            ->action(__('groups.mail.event.action'), $this->eventUrl)
            ->line(__($this->outsider ? 'groups.mail.event.choose_outsider' : 'groups.mail.event.choose', ['group' => $group, 'link' => $this->settingsUrl]))
            ->salutation(__('groups.mail.sign_off'))
            ->withSymfonyMessage(fn ($message) => $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$this->settingsUrl}>"));
    }
}
