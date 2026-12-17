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
    public function email(CommunityGroup $group, User $issuer, string $email, string $role, bool $reminder = false): bool
    {
        $code = InviteCode::make(InviteCode::LINKED);
        $invitation = $this->create($group, $issuer, $code, ['kind' => 'email', 'email' => Str::lower($email), 'role' => $role, 'max_uses' => 1, 'reminded' => $reminder], self::EMAIL_DAYS);

        try {
            Notification::route('mail', $invitation->email)->notify(new GroupInvitationMail($group->name, $issuer->name, $code, $invitation->expires_at, $reminder));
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

    /** Most addresses in one pasted list, and most emailed invitations from one group in a day. */
    public const BULK_AT_ONCE = 25;

    public const GROUP_PER_DAY = 100;

    /** Open emailed invitations one ordinary member may have waiting. */
    public const MEMBER_OPEN = 10;

    /** Days before an emailed invitation that has not been used is followed up, once. */
    public const FOLLOW_UP_DAYS = 3;

    /** The email addresses in a pasted list, in any mix of lines, commas and spaces, each once. @return list<string> */
    public static function addressesIn(string $text): array
    {
        preg_match_all('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', $text, $found);

        return array_values(array_unique(array_map(Str::lower(...), $found[0])));
    }

    /** Is a person with this address already in the group? */
    public static function isMember(CommunityGroup $group, string $email): bool
    {
        return $group->activeMemberships()->whereHas('user', fn ($users) => $users->where('email', Str::lower($email)))->exists();
    }

    /**
     * Invites each address in a list, skipping those already in the group or already holding an open invitation.
     *
     * @param  list<string>  $emails
     * @return array{sent: int, members: int, waiting: int, failed: int}
     */
    public function bulk(CommunityGroup $group, User $issuer, array $emails, string $role): array
    {
        $result = ['sent' => 0, 'members' => 0, 'waiting' => 0, 'failed' => 0];
        $open = $group->invitations()->where('kind', 'email')->whereNull('revoked_at')->where('expires_at', '>', now())->whereColumn('uses', '<', 'max_uses')->pluck('email')->all();
        foreach ($emails as $email) {
            if (self::isMember($group, $email)) {
                $result['members']++;
            } elseif (in_array($email, $open, true)) {
                $result['waiting']++;
            } elseif ($this->email($group, $issuer, $email, $role)) {
                $result['sent']++;
            } else {
                $result['failed']++;
            }
        }

        return $result;
    }

    /**
     * One reminder, three days after, to each address that has not used an emailed invitation, in groups that turned it
     * on. The reminder carries a new link and the earlier one stops working. Nobody is reminded twice.
     *
     * @return int how many were sent
     */
    public function followUps(): int
    {
        $sent = 0;
        $due = GroupInvitation::with(['group', 'issuer'])->where('kind', 'email')->where('reminded', false)->whereNull('revoked_at')
            ->whereColumn('uses', '<', 'max_uses')->where('expires_at', '>', now())->where('created_at', '<=', now()->subDays(self::FOLLOW_UP_DAYS))
            ->whereHas('group', fn ($groups) => $groups->where('invite_followups', true)->where('status', 'active'))
            ->orderBy('id')->limit(100)->get();

        foreach ($due as $invitation) {
            if (! $invitation->isUsable() || self::isMember($invitation->group, $invitation->email)) {
                continue;
            }
            // The issuer must still be allowed to invite.
            if (! $invitation->group->maySendInvitations($invitation->issuer)) {
                continue;
            }
            $this->email($invitation->group, $invitation->issuer, $invitation->email, $invitation->role, true) ? $sent++ : null;
        }

        return $sent;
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

    /** What a person joining a group on their own can be told: they are in, or they are not and no reason is given. */
    public const JOINED = 'joined';

    public const REFUSED = 'refused';

    /**
     * Whether a person may join this group on their own now, as far as the group and the person's history in it allow.
     * A person who left may join again. A person who was removed or banned may not, and is not told why.
     */
    public static function maysJoinOpen(CommunityGroup $group, User $user): bool
    {
        return $group->takesOpenJoins()
            && $user->suspended_at === null
            && ! $group->memberships()->where('user_id', $user->id)->whereIn('status', ['banned', 'removed'])->exists();
    }

    /**
     * Puts a person in a group that lets people join on their own. Done under a lock on the group, so a pause or a
     * change of setting made at the same moment is respected. A person already in the group stays as they are.
     *
     * @return self::JOINED|self::REFUSED
     */
    public function joinOpen(CommunityGroup $group, User $user): string
    {
        return DB::transaction(function () use ($group, $user) {
            $locked = CommunityGroup::lockForUpdate()->findOrFail($group->id);

            if ($locked->membershipFor($user)) {
                return self::JOINED;
            }
            if (! self::maysJoinOpen($locked, $user)) {
                return self::REFUSED;
            }

            $locked->appoint($user, 'member');
            if ($user->roles()->doesntExist()) {
                $user->assignRole('resident');
            }

            return self::JOINED;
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
