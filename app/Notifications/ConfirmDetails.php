<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\Emails\EmailWording;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The "are your details current?" email: one button, to the page where the details are checked. Sent from `php artisan details:remind --send` or by an administrator on a market's staff screen, one message for
 * each person and record, so it is sent at once and not queued.
 */
class ConfirmDetails extends Notification
{
    public function __construct(
        public readonly string $kind,
        public readonly string $noun,
        public readonly string $name,
        public readonly string $url,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return EmailWording::message('confirm-details', [
            'name' => $notifiable->name,
            'page' => $this->name,
            'days' => (string) (int) config('details.link_days'),
        ], $this->url);
    }
}
