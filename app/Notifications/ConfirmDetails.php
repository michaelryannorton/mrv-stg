<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The "are your details current?" email: one button, to the page where the details are checked. Sent from `php artisan details:remind --send`, one message for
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
        return (new MailMessage)
            ->subject("Are the details for {$this->name} still current?")
            ->greeting("Hello {$notifiable->name},")
            ->line("You look after the page for {$this->name} on Mojave River Valley. Visitors use it to plan a trip, so we ask now and then whether it is still right: hours, address, what is sold, how to reach you.")
            ->line('The button opens the page for it, where you can look over the details, tap **Confirm current** if they are right, or change them if they are not.')
            ->action('Review and confirm', $this->url)
            ->line('The button signs you in and works for '.(int) config('details.link_days').' days. You will not be asked about the same page more than once a month.')
            ->salutation('Mojave River Valley');
    }
}
