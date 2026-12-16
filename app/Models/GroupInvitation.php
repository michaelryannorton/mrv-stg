<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A way into one group: sent to one email address, or a code that its issuer passes on. */
class GroupInvitation extends Model
{
    protected $fillable = [
        'community_group_id', 'kind', 'email', 'code_hash', 'role', 'max_uses', 'uses', 'expires_at', 'revoked_at', 'issued_by', 'reminded',
    ];

    protected $hidden = ['code_hash'];

    protected $casts = ['expires_at' => 'datetime', 'revoked_at' => 'datetime', 'reminded' => 'boolean'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(CommunityGroup::class, 'community_group_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(GroupMembership::class);
    }

    public function isUsable(): bool
    {
        // A suspended person's links and codes stop working until the suspension is lifted.
        return $this->state() === 'open' && $this->group->status !== 'archived' && ! $this->issuer?->isSuspended();
    }

    /** revoked, used, expired or open. */
    public function state(): string
    {
        return match (true) {
            $this->revoked_at !== null => 'revoked',
            $this->uses >= $this->max_uses => 'used',
            $this->expires_at->isPast() => 'expired',
            default => 'open',
        };
    }
}
