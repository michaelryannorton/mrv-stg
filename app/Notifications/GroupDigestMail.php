<?php

namespace App\Notifications;

use App\Support\Emails\EmailValue;
use App\Support\Emails\EmailWording;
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
        $items = [];
        foreach (collect($this->items)->groupBy('group') as $group => $inGroup) {
            $items[] = EmailWording::phrase('digest_group', ['group' => (string) $group])->paragraphs[0];
            foreach ($inGroup as $item) {
                $items[] = EmailWording::phrase('digest_item', [
                    'kind' => EmailWording::phrase("digest_kind.{$item['kind']}"),
                    'title' => $item['title'],
                    'link' => EmailValue::markdown($item['url']),
                ])->paragraphs[0];
            }
        }
        $choices = [];
        foreach ($this->settings as $group => $link) {
            $choices[] = EmailWording::phrase('choices', ['group' => (string) $group, 'link' => EmailValue::markdown($link)])->paragraphs[0];
        }

        return EmailWording::message('group-summary', [
            'things' => EmailWording::counted('digest_things', count($this->items)),
            'items' => EmailValue::paragraphs($items),
            'choices' => EmailValue::paragraphs($choices),
            'summary_link' => EmailValue::markdown($this->accountUrl),
        ])->unsubscribe(collect($this->settings)->first());
    }
}
