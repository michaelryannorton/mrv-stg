<?php

namespace App\Models;

use App\Models\Scopes\ScreenedPosts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One time one person asked to join one group. A person who asks again has a new row, so the rows for one person and
 * group are the count of times they asked. Answers are never deleted; once the request is closed or the membership
 * ends they are marked hidden and no screen but an administrator's reads them.
 */
class GroupApplication extends Model
{
    public const PENDING = 'pending';

    public const STATUSES = ['pending', 'approved', 'declined', 'withdrawn', 'superseded'];

    protected $fillable = [
        'community_group_id', 'user_id', 'status', 'note', 'answers', 'rules_agreed_at', 'decline_message',
        'answers_hidden_at', 'decided_by_user_id', 'decided_at', 'last_changed_at', 'screened_at',
    ];

    protected $casts = [
        'answers' => 'array',
        'rules_agreed_at' => 'datetime',
        'answers_hidden_at' => 'datetime',
        'decided_at' => 'datetime',
        'last_changed_at' => 'datetime',
        'screened_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Held by the site for its contact details (see App\Support\Safety\ContentHolds): shown to its writer only.
        static::addGlobalScope(new ScreenedPosts('user_id'));
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(CommunityGroup::class, 'community_group_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(GroupApplicationEvent::class);
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }
}
