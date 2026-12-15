<?php

namespace App\Notifications;

use App\Support\Groups\MailText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * One morning email in place of several: new events, new conversations, replies and announcements, each as a title
 * and a link. It carries no more than the single emails did, and what was written stays on the page.
 */
class GroupDigestMail extends Notification
{
    /**
     * @param  list<array{kind: string, group: string, title: string, url: string}>  $items
     * @param  array<string, string>  $settings  group name => the link that opens that group's email choices
     */
    public function __construct(public array $items, public array $settings, public string $accountUrl) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(trans_choice('groups.mail.digest.subject', count($this->items), ['count' => count($this->items)]))
            ->greeting(__('groups.mail.greeting'))
            ->line(__('groups.mail.digest.intro'));

        foreach (collect($this->items)->groupBy('group') as $group => $items) {
            $mail->line('**'.MailText::plain((string) $group).'**');
            foreach ($items as $item) {
                $mail->line('- '.__("groups.mail.digest.{$item['kind']}").': ['.MailText::plain($item['title']).']('.$item['url'].')');
            }
        }
        foreach ($this->settings as $group => $link) {
            $mail->line(__('groups.mail.event.choose', ['group' => MailText::plain((string) $group), 'link' => $link]));
        }

        return $mail
            ->line(__('groups.mail.digest.account', ['link' => $this->accountUrl]))
            ->salutation(__('groups.mail.sign_off'))
            ->withSymfonyMessage(fn ($message) => $message->getHeaders()->addTextHeader('List-Unsubscribe', '<'.collect($this->settings)->first().'>'));
    }
}
