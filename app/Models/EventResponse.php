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

    protected $fillable = ['user_id', 'answer', 'hide_name', 'waitlisted_at', 'guests', 'approved_at', 'refused_at', 'answers', 'offered_at', 'offer_expires_at', 'admission', 'guest_admissions', 'guest_answers'];

    protected $casts = [
        'hide_name' => 'boolean', 'waitlisted_at' => 'datetime', 'guests' => 'array', 'approved_at' => 'datetime', 'refused_at' => 'datetime', 'answers' => 'array', 'offered_at' => 'datetime', 'offer_expires_at' => 'datetime', 'guest_admissions' => 'array', 'guest_answers' => 'array',
    ];

    /** The places this answer takes: the person and the people they bring. */
    public function party(): int
    {
        return 1 + count($this->guests ?? []);
    }

    /** The places this answer takes, by kind of place. */
    public function needs(): array
    {
        return EventAdmissions::needs($this->admission, $this->guests, $this->guest_admissions);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
