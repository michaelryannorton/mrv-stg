<?php

namespace App\Notifications;

use App\Support\Groups\GroupEvents;
use App\Support\Groups\MailText;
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
        $group = MailText::plain($this->groupName);

        return (new MailMessage)
            ->subject(__($this->reminder ? 'groups.mail.invitation.reminder_subject' : 'groups.mail.invitation.subject', ['group' => $group]))
            ->greeting(__('groups.mail.greeting'))
            ->line(__($this->reminder ? 'groups.mail.invitation.reminder_intro' : 'groups.mail.invitation.intro', ['inviter' => MailText::plain($this->inviterName), 'group' => $group]))
            ->action(__('groups.mail.invitation.action'), route('groups.join.show', $this->code))
            ->line(__('groups.mail.invitation.expires', ['date' => $this->expiresAt->toImmutable()->setTimezone(GroupEvents::ZONE)->isoFormat('LL')]))
            ->line(__('groups.mail.invitation.ignore'))
            ->salutation(__('groups.mail.sign_off'));
    }
}
