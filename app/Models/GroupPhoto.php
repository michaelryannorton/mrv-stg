<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A photo in a group's album. Read and written only through App\Support\Groups\Photos. */
class GroupPhoto extends Model
{
    protected $fillable = ['uuid', 'community_group_id', 'event_id', 'author_id', 'key', 'width', 'height', 'caption', 'held_at', 'held_reason', 'removed_at', 'erased_at', 'public_consent_at', 'public_at', 'public_by', 'public_note'];

    protected $casts = ['held_at' => 'datetime', 'removed_at' => 'datetime', 'erased_at' => 'datetime', 'public_consent_at' => 'datetime', 'public_at' => 'datetime'];

    protected static function booted(): void
    {
        // Taken down by anyone, for any reason, it leaves the public page too and does not return there on its own.
        static::saving(function (self $photo) {
            if ($photo->removed_at !== null) {
                $photo->forceFill(['public_at' => null, 'public_by' => null, 'public_note' => null]);
            }
        });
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
