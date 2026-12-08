<?php

namespace App\Notifications;

use App\Models\User;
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
        [$subject, $line] = match ($this->result) {
            self::PUBLISHED => ['Your artist page changes are published', 'The changes you sent for your artist page are now on it.'],
            self::DECLINED => ['Your artist page changes were not published', 'The changes you sent for your artist page were not published.'],
            self::PHOTOS => ['We have looked at your photos', 'We have looked at all the photos you sent. Your artist page lists the ones we kept.'],
            self::SHOW_PUBLISHED => ['Your show is published', "Your show \"{$this->show}\" is now on your artist page."],
            self::SHOW_DECLINED => ['Your show was not published', "What you sent for your show \"{$this->show}\" was not published."],
        };

        $mail = (new MailMessage)->subject($subject)->greeting("Hello {$notifiable->name},")->line($line);
        if ($this->note !== '') {
            $mail->line("Note: {$this->note}");
        }

        return $mail->action('Open my artist page', route('artist-page.edit'))->salutation('Mojave River Valley');
    }
}
