<?php

namespace App\Notifications;

use App\Models\User;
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
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $expiresAt = now()->addMinutes((int) config('auth.passwords.invitations.expire'));
        $url = route('invitation.show', ['token' => $this->token, 'email' => $notifiable->email]);

        return (new MailMessage)
            ->subject('You are invited to Mojave River Valley Community')
            ->greeting("Hello {$notifiable->name},")
            ->when(
                count($this->roles) > 1,
                fn (MailMessage $mail) => $this->severalRoles($mail),
                fn (MailMessage $mail) => $mail->line($this->oneRole($this->roles[0] ?? 'curator')),
            )
            ->action('Set your password', $url)
            ->line('This link can be used once and expires on '.$expiresAt->format('F j, Y').'.')
            ->line('If you were not expecting this invitation, you can ignore this email.')
            ->salutation('Mojave River Valley');
    }

    private function oneRole(string $role): string
    {
        return match ($role) {
            'artist' => "{$this->inviterName} has invited you to look after your artist page on Mojave River Valley.",
            'editor' => "{$this->inviterName} has invited you to Mojave River Valley as an editor. You can edit pages, pictures and the art section, review Holiday Lights signups, and curate events for the channels assigned to you.",
            'resident' => "{$this->inviterName} has invited you to Mojave River Valley. With an account you can see the community groups, answer their public events and ask their organizers a question. You need to be 18 or older.",
            default => "{$this->inviterName} has invited you to help curate community events as a {$role}.",
        };
    }

    /** One line naming the roles, then one line for what each allows. */
    private function severalRoles(MailMessage $mail): MailMessage
    {
        $names = array_map(fn (string $role) => (preg_match('/^[aeiou]/', $role) ? 'an ' : 'a ').$role, $this->roles);
        $list = implode(', ', array_slice($names, 0, -1)).' and '.end($names);

        $mail->line("{$this->inviterName} has invited you to Mojave River Valley as {$list}.");

        foreach ($this->roles as $role) {
            $mail->line(match ($role) {
                'artist' => 'As an artist you look after your artist page.',
                'editor' => 'As an editor you can edit pages, pictures and the art section, review Holiday Lights signups, and curate events for the channels assigned to you.',
                default => "As a {$role} you help curate events for the channels assigned to you.",
            });
        }

        return $mail;
    }
}
