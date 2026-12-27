<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\Emails\EmailWording;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * The daily email to administrators while event submissions are waiting for review
 * (command submissions:notify-pending). It carries counts and a link, not what visitors typed.
 */
class PendingSubmissionsDigest extends Notification
{
    public function __construct(
        public readonly int $count,
        public readonly Carbon $oldest,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return EmailWording::message('submissions-waiting', [
            'name' => $notifiable->name,
            'submissions' => EmailWording::counted('submissions', $this->count),
            'submissions_are' => EmailWording::counted('submissions_are', $this->count),
            'waited' => $this->oldest->diffForHumans(['parts' => 1, 'syntax' => Carbon::DIFF_ABSOLUTE]),
        ], route('admin.submissions.index'));
    }
}
