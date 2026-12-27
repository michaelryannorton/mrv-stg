<?php

namespace App\Notifications;

use App\Support\Emails\EmailWording;
use App\Support\Groups\GroupEvents;
use Carbon\CarbonInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** An invitation to a group, sent to an address its leader or an administrator entered. */
class GroupInvitationMail extends Notification
{
    public function __construct(
        public readonly string $groupName,
        public readonly string $inviterName,
        public readonly string $code,
        public readonly CarbonInterface $expiresAt,
        public readonly bool $reminder = false,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return EmailWording::message($this->reminder ? 'group-invitation-reminder' : 'group-invitation', [
            'inviter' => $this->inviterName,
            'group' => $this->groupName,
            'expires' => $this->expiresAt->toImmutable()->setTimezone(GroupEvents::ZONE)->isoFormat('LL'),
        ], route('groups.join.show', $this->code));
    }
}
