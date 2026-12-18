<?php

namespace App\Notifications;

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
        $group = Str::squish($this->groupName);
        $body = __("groups.mail.application.{$this->kind}.body", ['group' => $group]);
        if ($this->kind === 'declined' && filled($this->leaderMessage)) {
            $body .= "\n\n".__('groups.mail.application.declined.message', ['message' => $this->leaderMessage]);
        }

        return (new MailMessage)
            ->subject(__("groups.mail.application.{$this->kind}.subject", ['group' => $group]))
            ->view(['emails.group-message', 'emails.group-message-text'], [
                'intro' => __("groups.mail.application.{$this->kind}.intro", ['group' => $group]),
                'heading' => __("groups.mail.application.{$this->kind}.heading", ['name' => $this->personName ?? '']),
                'body' => $body,
                'pageUrl' => $this->pageUrl,
                'settingsUrl' => $this->settingsUrl,
                'settingsLabel' => __($this->outsider ? 'groups.mail.message.choose_outsider' : 'groups.mail.message.choose', ['group' => $group]),
                'group' => $group,
            ])
            ->withSymfonyMessage(fn ($message) => $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$this->settingsUrl}>"));
    }
}
