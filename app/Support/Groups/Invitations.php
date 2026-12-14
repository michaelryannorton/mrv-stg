<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupInvitation;
use App\Models\TermsAcceptance;
use App\Models\User;
use App\Notifications\GroupInvitationMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/** Issuing invitations and turning one into a membership. */
class Invitations
{
    public const EMAIL_DAYS = 7;

    /** An invitation to one address. Returns false when the email could not be sent; nothing is kept then. */
    public function email(CommunityGroup $group, User $issuer, string $email, string $role): bool
    {
        $code = InviteCode::make(InviteCode::LINKED);
        $invitation = $this->create($group, $issuer, $code, ['kind' => 'email', 'email' => Str::lower($email), 'role' => $role, 'max_uses' => 1], self::EMAIL_DAYS);

        try {
            Notification::route('mail', $invitation->email)->notify(new GroupInvitationMail($group->name, $issuer->name, $code, $invitation->expires_at));
        } catch (\Throwable $e) {
            report($e);
            $invitation->delete();

            return false;
        }

        // An earlier invitation to the same address stops working, so there is one live link.
        $group->invitations()->where('kind', 'email')->where('email', $invitation->email)->whereKeyNot($invitation->id)
            ->whereNull('revoked_at')->update(['revoked_at' => now()]);

        return true;
    }

    /** A code for the issuer to pass on. The code is returned here and cannot be read again. */
    public function code(CommunityGroup $group, User $issuer, int $uses, int $days, string $role): string
    {
        $code = InviteCode::make(InviteCode::TYPED);
        $this->create($group, $issuer, $code, ['kind' => 'code', 'role' => $role, 'max_uses' => $uses], $days);

        return $code;
    }

    /** The invitation for a code, if it can still be used. Unknown, used, expired and revoked all give null. */
    public function usable(string $code): ?GroupInvitation
    {
        $invitation = GroupInvitation::with('group', 'issuer')->where('code_hash', InviteCode::hash($code))->first();

        return $invitation?->isUsable() ? $invitation : null;
    }

    /**
     * Puts the person in the group and counts the use. False when the invitation can no longer be used, the group
     * has paused new members, or the person is banned from the group. A person already in the group stays as they are and uses nothing.
     */
    public function accept(GroupInvitation $invitation, User $user): bool
    {
        return DB::transaction(function () use ($invitation, $user) {
            $locked = GroupInvitation::with('group')->lockForUpdate()->findOrFail($invitation->id);
            $group = $locked->group;

            if ($group->membershipFor($user)) {
                return true;
            }
            if (! $locked->isUsable() || $group->joins_paused_at !== null || $group->memberships()->where('user_id', $user->id)->where('status', 'banned')->exists()) {
                return false;
            }

            $membership = $group->appoint($user, $locked->role);
            $membership->update(['group_invitation_id' => $locked->id]);
            $locked->increment('uses');

            if ($user->roles()->doesntExist()) {
                $user->assignRole('resident');
            }

            return true;
        });
    }

    public static function hasAcceptedTerms(User $user): bool
    {
        return TermsAcceptance::where('user_id', $user->id)->where('version', config('groups.terms_version'))->exists();
    }

    public static function recordTerms(User $user, ?string $version = null, mixed $adultConfirmedAt = null): void
    {
        TermsAcceptance::firstOrCreate(
            ['user_id' => $user->id, 'version' => $version ?? config('groups.terms_version')],
            ['adult_confirmed_at' => $adultConfirmedAt ?? now(), 'accepted_at' => now()],
        );
    }

    private function create(CommunityGroup $group, User $issuer, string $code, array $attributes, int $days): GroupInvitation
    {
        return $group->invitations()->create([
            ...$attributes,
            'code_hash' => InviteCode::hash($code),
            'issued_by' => $issuer->id,
            'expires_at' => now()->addDays($days),
        ]);
    }
}
