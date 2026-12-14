<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person's answer to a group event. */
class EventResponse extends Model
{
    /**
     * What a person can choose. "going" becomes "waitlisted" when the event is full, "requested" where leaders approve
     * who comes, and "not_approved" once they have said no.
     */
    public const CHOICES = ['going', 'interested', 'declined'];

    protected $fillable = ['user_id', 'answer', 'hide_name', 'waitlisted_at', 'guests', 'approved_at', 'refused_at', 'answers'];

    protected $casts = [
        'hide_name' => 'boolean', 'waitlisted_at' => 'datetime', 'guests' => 'array', 'approved_at' => 'datetime', 'refused_at' => 'datetime', 'answers' => 'array',
    ];

    /** The places this answer takes: the person and the people they bring. */
    public function party(): int
    {
        return 1 + count($this->guests ?? []);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
