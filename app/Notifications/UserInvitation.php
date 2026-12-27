<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\Emails\EmailValue;
use App\Support\Emails\EmailWording;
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

        return EmailWording::message('site-invitation', [
            'name' => $notifiable->name,
            'invitation' => EmailValue::paragraphs($this->invitation()),
            'collections' => $this->collections === [] ? EmailValue::nothing()
                : EmailWording::phrase('invitation_collections', ['collections' => EmailWording::listed($this->collections)]),
            'expires' => $expiresAt->format('F j, Y'),
        ], route('invitation.show', ['token' => $this->token, 'email' => $notifiable->email]));
    }

    /**
     * One role: a line about it. Several: a line naming them, then one line for what each allows.
     *
     * @return list<string>
     */
    private function invitation(): array
    {
        // The clause about Holiday Lights signups is empty while that section is hidden.
        $values = [
            'inviter' => $this->inviterName,
            'holiday' => config('services.holiday_lights.enabled') ? EmailWording::phrase('invitation_holiday') : EmailValue::nothing(),
        ];
        if (count($this->roles) < 2) {
            $role = $this->roles[0] ?? 'curator';
            $known = in_array($role, ['artist', 'editor', 'market_manager', 'organization_manager', 'resident'], true);

            return EmailWording::phrase('invitation_role.'.($known ? $role : 'other'), [...$values, 'role' => EmailValue::markdown($role)])->paragraphs;
        }

        $names = array_map(function (string $role) {
            $name = str_replace('_', ' ', $role);

            return (preg_match('/^[aeiou]/', $name) ? 'an ' : 'a ').$name;
        }, $this->roles);
        $lines = EmailWording::phrase('invitation_roles', [...$values, 'roles' => EmailWording::listed($names)])->paragraphs;
        foreach ($this->roles as $role) {
            $known = in_array($role, ['artist', 'editor', 'market_manager', 'organization_manager'], true);
            array_push($lines, ...EmailWording::phrase('invitation_each.'.($known ? $role : 'other'), [...$values, 'role' => EmailValue::markdown($role)])->paragraphs);
        }

        return $lines;
    }
}
