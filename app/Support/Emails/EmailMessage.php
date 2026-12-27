<?php

namespace App\Support\Emails;

use Illuminate\Notifications\Messages\MailMessage;

/** An email built by EmailWording: Laravel's message, with a note of which template it came from and the values put into it. */
class EmailMessage extends MailMessage
{
    public string $template = '';

    /** @var array<string, EmailValue> */
    public array $values = [];

    /** Adds the header a mail program uses for its own unsubscribe button. */
    public function unsubscribe(?string $url): self
    {
        if ($url !== null) {
            $this->withSymfonyMessage(fn ($message) => $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$url}>"));
        }

        return $this;
    }
}
