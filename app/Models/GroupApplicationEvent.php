<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something that happened to a request to join. Written once; a row is never changed or removed by the application. */
class GroupApplicationEvent extends Model
{
    public const UPDATED_AT = null;

    public const KINDS = ['submitted', 'edited', 'withdrawn', 'approved', 'declined', 'superseded'];

    protected $fillable = ['group_application_id', 'community_group_id', 'user_id', 'actor_user_id', 'kind', 'batch'];

    protected $casts = ['batch' => 'boolean', 'created_at' => 'datetime'];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }
}
