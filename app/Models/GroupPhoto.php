<?php

namespace App\Models;

use App\Models\Scopes\ScreenedPosts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A photo in a group's album. Read and written only through App\Support\Groups\Photos. */
class GroupPhoto extends Model
{
    protected $fillable = ['uuid', 'community_group_id', 'event_id', 'author_id', 'key', 'width', 'height', 'caption', 'held_at', 'held_reason', 'removed_at', 'erased_at', 'public_consent_at', 'public_at', 'public_by', 'public_note', 'screened_at'];

    protected $casts = ['held_at' => 'datetime', 'removed_at' => 'datetime', 'erased_at' => 'datetime', 'public_consent_at' => 'datetime', 'public_at' => 'datetime', 'screened_at' => 'datetime'];

    protected static function booted(): void
    {
        // Held by the site for its contact details (see App\Support\Safety\ContentHolds): shown to its author only.
        static::addGlobalScope(new ScreenedPosts('author_id'));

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
