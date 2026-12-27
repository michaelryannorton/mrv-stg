<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What was done to held items and to the safety settings, and by whom. Entries are added and never changed. */
class SafetyLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'safety_log';

    protected $guarded = [];

    protected $casts = ['meta' => 'array'];

    public const LABELS = [
        'hold_created' => 'An item was held for review',
        'hold_approved' => 'Approved a held item',
        'hold_rejected' => 'Did not approve a held item',
        'hold_replaced' => 'The writer replaced a held item with text that is not held',
        'hold_reopened' => 'Put a rejected item back in the queue',
        'hold_group_waits' => 'Approved a held item; the group’s leaders approve it next',
        'account_suspended' => 'Suspended an account from the queue',
        'setting_changed' => 'Changed a safety setting',
        'setting_reset' => 'Put a safety setting back to its default',
        'setting_restored' => 'Restored earlier safety settings',
        'permission_granted' => 'Gave a person a permission',
        'permission_revoked' => 'Took a permission back',
    ];

    public static function record(string $action, ?User $actor, ?User $person = null, ?ContentHold $hold = null, ?string $note = null, ?array $meta = null, ?int $groupId = null): self
    {
        return self::create([
            'action' => $action, 'actor_id' => $actor?->id, 'person_id' => $person?->id ?? $hold?->person_id,
            'community_group_id' => $groupId ?? $hold?->community_group_id, 'hold_id' => $hold?->id, 'note' => $note, 'meta' => $meta,
        ]);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'person_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(CommunityGroup::class, 'community_group_id');
    }

    public function hold(): BelongsTo
    {
        return $this->belongsTo(ContentHold::class, 'hold_id');
    }
}
