<?php

namespace App\Models;

use App\Support\Groups\EventAdmissions;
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

    protected $fillable = ['user_id', 'answer', 'hide_name', 'waitlisted_at', 'guests', 'approved_at', 'refused_at', 'answers', 'offered_at', 'offer_expires_at', 'admission', 'guest_admissions', 'guest_answers', 'mode'];

    protected $casts = [
        'hide_name' => 'boolean', 'waitlisted_at' => 'datetime', 'guests' => 'array', 'approved_at' => 'datetime', 'refused_at' => 'datetime', 'answers' => 'array', 'offered_at' => 'datetime', 'offer_expires_at' => 'datetime', 'guest_admissions' => 'array', 'guest_answers' => 'array',
    ];

    /**
     * The places this answer takes, by kind of place. A host of the event takes no place for themself, only for the people
     * they bring: the spec says hosts do not count against the limit.
     */
    public function needs(): array
    {
        return EventAdmissions::needsOf($this->event, $this->user_id, $this->admission, $this->guests, $this->guest_admissions, $this->mode ?? 'in_person');
    }

    /** How many places in the room this answer takes in all; an online place is counted by onlinePlaces(). */
    public function places(): int
    {
        return array_sum(array_diff_key($this->needs(), [EventAdmissions::ONLINE => 0]));
    }

    /** 1 where this answer holds an online place. */
    public function onlinePlaces(): int
    {
        return $this->needs()[EventAdmissions::ONLINE] ?? 0;
    }

    public function isOnline(): bool
    {
        return $this->mode === 'online';
    }

    public function event(): BelongsTo
    {
        // Group events are hidden from the public-only scope, and this answer belongs to one.
        return $this->belongsTo(Event::class)->withoutGlobalScope(Event::PUBLIC_ONLY);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
