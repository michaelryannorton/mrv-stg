<?php

namespace App\Notifications;

use App\Support\Emails\EmailValue;
use App\Support\Emails\EmailWording;
use Carbon\CarbonInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the administrators that the words of a guarded email (EditableWording::GUARDED) were changed. */
class EmailWordingChanged extends Notification
{
    public function __construct(
        public readonly string $entry,
        public readonly string $title,
        public readonly bool $original,
        public readonly string $administrator,
        public readonly CarbonInterface $at,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return EmailWording::message('wording-changed', [
            'email_title' => $this->title,
            'change' => EmailValue::text($this->original ? 'The original words were put back.' : 'New words were published.'),
            'administrator' => $this->administrator,
            'changed_at' => $this->at->toImmutable()->setTimezone('America/Los_Angeles')->format('M j, Y, g:i A'),
        ], route('admin.emails.wording.edit', $this->entry));
    }
}
