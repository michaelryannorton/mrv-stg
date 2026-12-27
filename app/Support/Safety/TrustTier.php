<?php

namespace App\Support\Safety;

use App\Models\GroupMembership;
use App\Models\GroupPhoto;
use App\Models\GroupReply;
use App\Models\GroupTopic;
use App\Models\ModerationLog;
use App\Models\SafetyLog;
use App\Models\User;

/**
 * How much room a person has to post: a new account is limited closely, and the limits loosen as the account ages and
 * posts normally, as on other community sites. The tier is worked out each time from the posts and the records, so
 * there is nothing stored that could be edited or left behind.
 */
class TrustTier
{
    /** No limit: the site's administrators. */
    public const EXEMPT = 'exempt';

    /** What counts against an account, when it was done to that account by someone else. */
    private const STRIKES = ['topic_removed', 'reply_removed', 'photo_removed', 'post_refused', 'posting_paused', 'removed', 'banned', 'account_suspended'];

    public static function for(User $user): string
    {
        if ($user->hasRole('administrator')) {
            return self::EXEMPT;
        }
        // Those who run or moderate a group were chosen by someone; their groups' own tools apply to them.
        if (self::leads($user)) {
            return 'trusted';
        }
        $threshold = SafetySettings::get('limits.thresholds');
        $days = (int) $user->created_at->diffInDays(now());
        $posts = self::postsKept($user);

        $tier = match (true) {
            $days >= $threshold['trusted_days'] && $posts >= $threshold['trusted_posts'] => 'trusted',
            $days >= $threshold['established_days'] && $posts >= $threshold['established_posts'] => 'established',
            default => 'new',
        };

        return self::strikes($user) > 0 ? self::lower($tier) : $tier;
    }

    public static function leads(User $user): bool
    {
        return GroupMembership::where('user_id', $user->id)->where('status', 'active')
            ->whereIn('role', ['owner', 'co_organizer', 'moderator'])->exists();
    }

    /** Topics, replies and photos of this person that were not removed and are not waiting. */
    public static function postsKept(User $user): int
    {
        $kept = fn ($query) => $query->where('author_id', $user->id)->whereNull('removed_at')->whereNull('held_at')->whereNull('screened_at');

        return $kept(GroupTopic::withoutGlobalScopes())->count()
            + $kept(GroupReply::withoutGlobalScopes())->count()
            + GroupPhoto::where('author_id', $user->id)->whereNull('removed_at')->whereNull('held_at')->count();
    }

    /** Actions against the account within the strike window. */
    public static function strikes(User $user): int
    {
        $since = now()->subDays((int) SafetySettings::get('limits.thresholds.strike_days'));

        return ModerationLog::where('target_user_id', $user->id)->whereIn('action', self::STRIKES)->where('created_at', '>=', $since)->count()
            + SafetyLog::where('person_id', $user->id)->where('action', 'hold_rejected')->where('created_at', '>=', $since)->count();
    }

    public static function lower(string $tier): string
    {
        return match ($tier) {
            'trusted' => 'established',
            default => 'new',
        };
    }
}
