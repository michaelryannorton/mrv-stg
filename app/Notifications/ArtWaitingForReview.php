<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\Emails\EmailWording;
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
        return EmailWording::message('art-waiting', ['name' => $notifiable->name, 'artist' => $this->artistName], route('arts.changes.index'));
    }
}
