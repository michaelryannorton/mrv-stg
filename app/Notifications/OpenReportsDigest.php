<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The daily list of reports still waiting. */
class OpenReportsDigest extends Notification
{
    /** @param list<string> $lines one line for each report */
    public function __construct(public readonly array $lines, public readonly int $urgent) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = count($this->lines);
        $mail = (new MailMessage)
            ->subject(($count === 1 ? '1 report' : "{$count} reports").' waiting in Groups'.($this->urgent ? " ({$this->urgent} urgent)" : ''))
            ->greeting('Hello,');

        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        return $mail
            ->action('Open the report queue', route('admin.reports.index'))
            ->line('This email is sent once a day, and only while a report is waiting.')
            ->salutation('Mojave River Valley');
    }
}
