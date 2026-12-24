<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\Groups\GroupEvents;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The invitation email (Phase 2 slice 1c). Contains the one-time link and no password. Sent
 * synchronously: it is one transactional message per administrator action, not a bulk send.
 */
class UserInvitation extends Notification
{
    public function __construct(
        public readonly string $token,
        public readonly string $inviterName,
        /** @var list<string> */
        public readonly array $roles,
        /** @var list<string> The names of the collections the person is also invited to work on. */
        public readonly array $collections = [],
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $expiresAt = now()->addMinutes((int) config('auth.passwords.invitations.expire'))->setTimezone(GroupEvents::ZONE);
        $url = route('invitation.show', ['token' => $this->token, 'email' => $notifiable->email]);

        return (new MailMessage)
            ->subject('You are invited to Mojave River Valley Community')
            ->greeting("Hello {$notifiable->name},")
            ->when(
                count($this->roles) > 1,
                fn (MailMessage $mail) => $this->severalRoles($mail),
                fn (MailMessage $mail) => $mail->line($this->oneRole($this->roles[0] ?? 'curator')),
            )
            ->when($this->collections !== [], fn (MailMessage $mail) => $mail->line($this->collectionLine()))
            ->action('Set your password', $url)
            ->line('This link can be used once and expires on '.$expiresAt->format('F j, Y').'.')
            ->line('If you were not expecting this invitation, you can ignore this email.')
            ->salutation('Mojave River Valley');
    }

    private function collectionLine(): string
    {
        $list = count($this->collections) > 1 ? implode(', ', array_slice($this->collections, 0, -1)).' and '.end($this->collections) : $this->collections[0];

        return "You have also been asked to help with {$list}. After you sign in you will find it in the menu; you can edit records there and mark them Complete, and an administrator reviews them before visitors see them.";
    }

    /** The clause about Holiday Lights signups (with its commas), empty while that section is hidden. */
    private function holidayClause(): string
    {
        return config('services.holiday_lights.enabled') ? ', review Holiday Lights signups,' : '';
    }

    private function oneRole(string $role): string
    {
        return match ($role) {
            'artist' => "{$this->inviterName} has invited you to look after your artist page on Mojave River Valley.",
            'editor' => "{$this->inviterName} has invited you to Mojave River Valley as an editor. You can edit pages, pictures and the art section{$this->holidayClause()} and curate events for the channels assigned to you.",
            'market_manager' => "{$this->inviterName} has invited you to look after a farmers market's page on Mojave River Valley. After you set your password you can change what visitors read about your market.",
            'organization_manager' => "{$this->inviterName} has invited you to look after an organization's listings on Mojave River Valley. After you set your password you can keep its events and its profile up to date, and add events of your own.",
            'resident' => "{$this->inviterName} has invited you to Mojave River Valley. With an account you can see the community groups, answer their public events and ask their organizers a question. You need to be 18 or older.",
            default => "{$this->inviterName} has invited you to help curate community events as a {$role}.",
        };
    }

    /** One line naming the roles, then one line for what each allows. */
    private function severalRoles(MailMessage $mail): MailMessage
    {
        $names = array_map(function (string $role) {
            $name = str_replace('_', ' ', $role);

            return (preg_match('/^[aeiou]/', $name) ? 'an ' : 'a ').$name;
        }, $this->roles);
        $list = implode(', ', array_slice($names, 0, -1)).' and '.end($names);

        $mail->line("{$this->inviterName} has invited you to Mojave River Valley as {$list}.");

        foreach ($this->roles as $role) {
            $mail->line(match ($role) {
                'artist' => 'As an artist you look after your artist page.',
                'market_manager' => 'As a market manager you look after the page of the farmers market assigned to you.',
                'organization_manager' => 'As an organization manager you keep the events and profile of the organization assigned to you up to date.',
                'editor' => "As an editor you can edit pages, pictures and the art section{$this->holidayClause()} and curate events for the channels assigned to you.",
                default => "As a {$role} you help curate events for the channels assigned to you.",
            });
        }

        return $mail;
    }
}
