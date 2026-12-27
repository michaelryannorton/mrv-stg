<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\Emails\EmailValue;
use App\Support\Emails\EmailWording;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To an artist: what became of what they sent. */
class ArtReviewed extends Notification
{
    public const PUBLISHED = 'published';

    public const DECLINED = 'declined';

    public const PHOTOS = 'photos';

    public const SHOW_PUBLISHED = 'show-published';

    public const SHOW_DECLINED = 'show-declined';

    public function __construct(public readonly string $result, public readonly string $note = '', public readonly string $show = '') {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        // The note is the reviewer's own words and keeps its links.
        return EmailWording::message("art-{$this->result}", [
            'name' => $notifiable->name,
            'show' => $this->show,
            'note' => $this->note === '' ? EmailValue::nothing() : EmailWording::phrase('reviewer_note', ['note' => EmailValue::markdown($this->note)]),
        ], route('artist-page.edit'));
    }
}
