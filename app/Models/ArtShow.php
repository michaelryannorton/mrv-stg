<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/** A show: work by one or more artists on view somewhere for a time. Dates are kept as Y-m-d strings. */
class ArtShow extends Model
{
    public const WAITING = 'waiting';

    public const PUBLISHED = 'published';

    public const DECLINED = 'declined';

    /** The parts of a show that are written on a form, by an editor or an artist. */
    public const FIELDS = ['title', 'venue', 'town', 'address', 'starts_on', 'ends_on', 'details', 'url'];

    protected $fillable = [...self::FIELDS, 'status', 'proposed', 'note', 'added_by', 'sent_by', 'internal_notes'];

    protected $casts = ['proposed' => 'array'];

    public function artists(): BelongsToMany
    {
        return $this->belongsToMany(Artist::class, 'art_show_artist')->orderBy('artists.name');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /** A new show nobody has looked at, or a change to a published one. */
    public function scopeAwaiting(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('status', self::WAITING)->orWhereNotNull('proposed'));
    }

    public function isAwaiting(): bool
    {
        return $this->status === self::WAITING || $this->proposed !== null;
    }

    /** @return array<string, string|null> the written parts, as they are published now */
    public function written(): array
    {
        return array_combine(self::FIELDS, array_map(fn (string $field) => $this->{$field}, self::FIELDS));
    }

    /** The dates in words; empty when none were given. */
    public function dates(): string
    {
        $day = fn (string $date) => Carbon::parse($date)->format('F j, Y');
        [$from, $to] = [$this->starts_on, $this->ends_on];

        return match (true) {
            $from && $to && $from === $to => $day($from),
            $from !== null && $to !== null => $day($from).' to '.$day($to),
            $from !== null => 'From '.$day($from),
            $to !== null => 'Through '.$day($to),
            default => '',
        };
    }
}
