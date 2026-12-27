<?php

namespace App\Notifications;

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

        return (new MailMessage)
            ->subject($this->count === 1 ? 'An item is waiting for review' : 'Items are waiting for review')
            ->greeting('Hello,')
            ->line($this->count === 1 ? 'One item is waiting for review.' : "{$this->count} items are waiting for review.")
            ->line($hours < 1 ? 'The oldest came in within the last hour.' : ($hours === 1 ? 'The oldest has waited about an hour.' : "The oldest has waited about {$hours} hours."))
            ->action('Open the queue', route('admin.safety.queue'))
            ->salutation('Mojave River Valley');
    }
}
