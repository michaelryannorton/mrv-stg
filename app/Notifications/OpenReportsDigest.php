<?php

namespace App\Notifications;

use App\Support\Emails\EmailValue;
use App\Support\Emails\EmailWording;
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
        return EmailWording::message('reports-daily', [
            'reports' => EmailWording::counted('reports', count($this->lines)),
            'urgent' => $this->urgent ? EmailWording::phrase('reports_urgent', ['count' => (string) $this->urgent]) : EmailValue::nothing(),
            'report_list' => EmailValue::paragraphs($this->lines),
        ], route('admin.reports.index'));
    }
}
