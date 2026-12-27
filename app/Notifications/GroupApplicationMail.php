<?php

namespace App\Notifications;

use App\Support\Emails\EmailValue;
use App\Support\Emails\EmailWording;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * A message about a request to join a group: to a leader that one came, and to the person who asked that it was
 * approved or not. It uses the same plain view as a leader's message. A request's answers are never in it.
 */
class GroupApplicationMail extends Notification
{
    public function __construct(
        /** received, approved or declined */
        public string $kind,
        public string $groupName,
        public string $pageUrl,
        public string $settingsUrl,
        /** The person who asked, for a leader's message. Cleaned before it gets here. */
        public ?string $personName = null,
        /** What the leaders wrote on a decline, if anything. Cleaned before it gets here. */
        public ?string $leaderMessage = null,
        /** To a person who is not a member: the link stops all email from groups, and says so. */
        public bool $outsider = false,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = $this->kind === 'declined' && filled($this->leaderMessage) ? $this->leaderMessage : null;

        return EmailWording::note("application-{$this->kind}", [
            'group' => Str::squish($this->groupName),
            'person' => $this->personName ?? '',
            'leaders_message' => $message === null ? EmailValue::nothing() : EmailWording::phrase('leaders_message', ['message' => EmailValue::markdown($message)]),
        ], $this->pageUrl, $this->settingsUrl, $this->outsider);
    }
}
