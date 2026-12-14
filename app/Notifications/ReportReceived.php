<?php

namespace App\Notifications;

use App\Support\Groups\MailText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells an administrator about a new report. What was written stays on the site, not in the email. */
class ReportReceived extends Notification
{
    public function __construct(
        public readonly int $reportId,
        public readonly bool $urgent,
        public readonly string $category,
        public readonly string $groupName,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->urgent ? 'URGENT: a report in Groups' : 'A new report in Groups')
            ->greeting('Hello,')
            ->line(($this->urgent ? 'An urgent report was made. ' : 'A report was made. ').'Category: '.$this->category.'. Group: '.MailText::plain($this->groupName).'.')
            ->action('Open the report', route('admin.reports.show', $this->reportId))
            ->salutation('Mojave River Valley');
    }
}
