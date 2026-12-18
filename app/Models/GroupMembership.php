<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person's place in one group. Ended memberships keep their row, so a ban can be honoured later. */
class GroupMembership extends Model
{
    /** In the order they are listed. */
    public const ROLES = ['owner', 'co_organizer', 'moderator', 'member'];

    /** Roles that see a draft group and the member list whatever its setting. */
    public const LEADERS = ['owner', 'co_organizer'];

    /** The role's name in the reader's language, or in the one given for a record that is stored. */
    public static function roleLabel(string $role, ?string $locale = null): string
    {
        return __("groups.role.{$role}", [], $locale);
    }

    /** @return array<string, string> */
    public static function roleLabels(): array
    {
        return array_combine(self::ROLES, array_map(fn (string $role) => self::roleLabel($role), self::ROLES));
    }

    protected $fillable = ['nickname', 'introduction', 'member_tag', 'title', 'community_group_id', 'user_id', 'role', 'status', 'joined_at', 'ended_at', 'group_invitation_id', 'event_email', 'announcement_email', 'new_event_email', 'reply_email', 'posting_paused_until', 'named_publicly', 'group_application_id', 'join_request_mail'];

    protected $casts = ['joined_at' => 'datetime', 'ended_at' => 'datetime', 'announcement_email' => 'boolean', 'new_event_email' => 'boolean', 'reply_email' => 'boolean', 'posting_paused_until' => 'datetime', 'named_publicly' => 'boolean'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(CommunityGroup::class, 'community_group_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
