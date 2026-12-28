<?php

namespace App\Support\Emails;

use App\Models\User;
use App\Models\UserProfile;
use App\Support\Safety\SafetyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The emails that tell staff something is waiting. Each person chooses which of them they get, and each notice always
 * reaches somebody: the last person who gets one cannot turn it off, and if nobody is left who wants it, it goes to
 * everyone who can act on it.
 *
 * A report, an appeal, a request for deletion and a change to a protected email are not here: every administrator gets those.
 */
class StaffNotices
{
    public const SUBMISSIONS = 'submissions-waiting';

    public const HOLIDAY = 'holiday-waiting';

    public const ART = 'art-waiting';

    public const REPORTS = 'reports-daily';

    public const HELD = 'held-items';

    /** By the key of the email in EmailCatalog: what the person reads beside the box. */
    private const LABELS = [
        self::SUBMISSIONS => ['Event submissions', 'Once a day, while any are waiting'],
        self::HOLIDAY => ['Holiday Lights', 'When a listing or a change is sent in'],
        self::ART => ['Artist pages', 'When an artist sends something for review'],
        self::REPORTS => ['Reports still waiting in Groups', 'Once a day, while any are waiting. A new report is emailed to every administrator in any case.'],
        self::HELD => ['Held posts', 'When a post is held, at most once an hour, and once a day while any wait'],
    ];

    public static function has(string $email): bool
    {
        return isset(self::LABELS[$email]);
    }

    /** Who gets the notice now. The person whose own work it is about is left out. */
    public static function recipients(string $notice, ?User $except = null): Collection
    {
        $able = self::able($notice)->reject(fn (User $user) => $except !== null && $user->is($except))->values();
        $wanting = $able->reject(fn (User $user) => self::hasOff($user, $notice))->values();

        return $wanting->isEmpty() ? $able : $wanting;
    }

    /** @return list<array{key: string, label: string, note: string, on: bool, last: bool}> the notices this person can get */
    public static function of(User $user): array
    {
        // Most accounts work no queue, so they are not looked up for each of them.
        if (! $user->hasRole('administrator') && ! $user->can('art.manage') && ! SafetyAccess::review($user)) {
            return [];
        }
        $notices = [];
        foreach (self::LABELS as $notice => [$label, $note]) {
            if (self::isShown($notice) && self::able($notice)->contains($user)) {
                $last = self::isLast($user, $notice);
                $notices[] = ['key' => $notice, 'label' => $label, 'note' => $note, 'on' => $last || ! self::hasOff($user, $notice), 'last' => $last];
            }
        }

        return $notices;
    }

    /** @return bool false when nobody else gets the notice, so it stays on */
    public static function choose(User $user, string $notice, bool $on): bool
    {
        return DB::transaction(function () use ($user, $notice, $on) {
            if (! $on && self::isLast($user, $notice)) {
                return false;
            }
            $profile = UserProfile::firstOrCreate(['user_id' => $user->id]);
            $off = array_values(array_diff($profile->staff_email_off ?? [], [$notice]));
            $profile->update(['staff_email_off' => $on ? $off : [...$off, $notice]]);

            return true;
        });
    }

    /** Whether nobody else would get the notice. */
    private static function isLast(User $user, string $notice): bool
    {
        return self::able($notice)->every(fn (User $other) => $other->is($user) || self::hasOff($other, $notice));
    }

    private static function hasOff(User $user, string $notice): bool
    {
        return in_array($notice, $user->profile?->staff_email_off ?? [], true);
    }

    /** Those who can act on what is waiting, with an account they can sign in to. */
    private static function able(string $notice): Collection
    {
        $people = match ($notice) {
            self::ART => User::permission('art.manage'),
            self::HELD => User::query()->where(fn (Builder $any) => $any
                ->whereHas('roles', fn ($roles) => $roles->where('name', 'administrator'))
                ->orWhereHas('permissions', fn ($permissions) => $permissions->where('name', SafetyAccess::REVIEW))
                ->orWhereHas('roles.permissions', fn ($permissions) => $permissions->where('name', SafetyAccess::REVIEW))),
            default => User::role('administrator'),
        };

        return $people->whereNotNull('email')->with('profile')->orderBy('id')->get()
            ->reject(fn (User $user) => $user->isPending() || $user->isSuspended())->values();
    }

    private static function isShown(string $notice): bool
    {
        return match ($notice) {
            self::HOLIDAY => (bool) config('services.holiday_lights.enabled'),
            self::REPORTS, self::HELD => (bool) config('groups.enabled'),
            default => true,
        };
    }
}
