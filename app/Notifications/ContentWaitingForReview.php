<?php

namespace App\Notifications;

use App\Support\Emails\EmailWording;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * Tells those who review held posts that some are waiting. It gives a count and how long the oldest has waited, and a
 * link: what was written, who wrote it and the group stay on the site.
 */
class ContentWaitingForReview extends Notification
{
    public function __construct(public readonly int $count, public readonly Carbon $oldest) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $hours = max(0, (int) $this->oldest->diffInHours(now()));

        return EmailWording::message('held-items', [
            'items_are' => EmailWording::counted('held', $this->count),
            'count_are' => EmailWording::counted('held_are', $this->count),
            'oldest' => EmailWording::phrase('held_oldest.'.match (true) {
                $hours < 1 => 'new',
                $hours === 1 => 'hour',
                default => 'hours',
            }, ['hours' => (string) $hours]),
        ], route('admin.safety.queue'));
    }
}
