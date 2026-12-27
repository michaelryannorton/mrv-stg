<?php

namespace App\Support\Emails;

use App\Models\User;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Symfony\Component\Mime\Email;

/** An email as it would arrive: its subject, its HTML and plain-text versions and the headers it adds. Nothing is sent. */
class EmailPreview
{
    /** @param  array<string, EmailValue>  $values */
    private function __construct(
        public readonly string $template,
        public readonly string $subject,
        public readonly string $html,
        public readonly string $text,
        public readonly string $headers,
        public readonly array $values,
        public readonly ?string $button,
    ) {}

    public static function of(Notification $notification, ?User $to = null): self
    {
        /** @var MailMessage $message */
        $message = $notification->toMail($to ?? EmailSamples::person());
        $data = $message->data();
        if (isset($message->view)) {
            [$html, $text] = array_map(fn (string $view) => (string) view($view, $data)->render(), $message->view);
        } else {
            $markdown = app(Markdown::class);
            $html = (string) $markdown->render('notifications::email', $data);
            $text = (string) $markdown->renderText('notifications::email', $data);
        }
        $email = new Email;
        foreach ($message->callbacks as $callback) {
            $callback($email);
        }

        return new self(
            $message instanceof EmailMessage ? $message->template : '',
            $message->subject,
            $html,
            $text,
            $email->getHeaders()->toString(),
            $message instanceof EmailMessage ? $message->values : [],
            $message->actionText ?? $data['see'] ?? null,
        );
    }

    /**
     * The HTML for a frame on a screen. Its links open in a new window, which the frame does not allow, so a click in a
     * preview goes nowhere.
     */
    public function framed(): string
    {
        return preg_replace('/<html[^>]*>/', '$0<base target="_blank">', $this->html, 1);
    }
}
