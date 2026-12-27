<?php

namespace App\Notifications;

use App\Support\Emails\EmailValue;
use App\Support\Emails\EmailWording;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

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
        $reason = $this->note === null || trim($this->note) === '' ? null : $this->note;

        return EmailWording::message("event-{$this->kind}", [
            'group' => $this->groupName,
            'title' => $this->title,
            'when' => EmailValue::markdown($this->when),
            'where' => $this->place === null ? EmailValue::nothing() : EmailWording::phrase('event_where', ['place' => $this->place]),
            'reason' => $reason === null ? EmailValue::nothing() : EmailWording::phrase('event_reason', ['reason' => $reason]),
            'choices' => EmailWording::phrase($this->outsider ? 'choices_outsider' : 'choices', ['group' => $this->groupName, 'link' => EmailValue::markdown($this->settingsUrl)]),
        ], $this->eventUrl)->unsubscribe($this->settingsUrl);
    }
}
