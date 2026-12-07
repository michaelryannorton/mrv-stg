<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To administrators and editors: an artist has sent something. It carries a link, not what the artist typed. */
class ArtWaitingForReview extends Notification
{
    public function __construct(public readonly string $artistName) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Waiting for review: {$this->artistName}'s artist page")
            ->greeting("Hello {$notifiable->name},")
            ->line("{$this->artistName} has sent something for their artist page: changes, photos or a show. They do not show until someone approves them.")
            ->action('Look at what is waiting', route('arts.changes.index'))
            ->line('You get no second email while something from this artist is still waiting.')
            ->salutation('Mojave River Valley');
    }
}
