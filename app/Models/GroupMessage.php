<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A message a leader wrote: an announcement to the group, or one about an event. */
class GroupMessage extends Model
{
    protected $fillable = ['community_group_id', 'event_id', 'author_id', 'subject', 'body', 'send_at', 'queued_at', 'cancelled_at', 'cancel_reason', 'removed_at', 'pinned_at', 'audience'];

    protected $casts = ['send_at' => 'datetime', 'queued_at' => 'datetime', 'cancelled_at' => 'datetime', 'removed_at' => 'datetime', 'pinned_at' => 'datetime'];

    /** What the group has been shown: not one still waiting for its send time. */
    public function scopeReleased(Builder $query): void
    {
        $query->where(fn (Builder $any) => $any->whereNull('send_at')->orWhereNotNull('queued_at'));
    }

    /** Written for a later time and not yet released, nor cancelled. */
    public function scopeWaiting(Builder $query): void
    {
        $query->whereNotNull('send_at')->whereNull('queued_at')->whereNull('cancelled_at')->whereNull('removed_at');
    }

    /** Called off before its time, and not cleared from the leaders' queue. */
    public function scopeCancelled(Builder $query): void
    {
        $query->whereNotNull('cancelled_at')->whereNull('removed_at');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(CommunityGroup::class, 'community_group_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
