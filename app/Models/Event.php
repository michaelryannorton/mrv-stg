<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use App\Support\ExternalUrl;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Event extends Model
{
    use HasFactory, HasUuid, SoftDeletes;

    /**
     * The exact set of columns IngestIcsSources::processSource() overwrites on every re-sync of an
     * already-linked event. Only these can ever be silently reverted by ingestion, so only these
     * are worth protecting via overridden_fields — everything else (is_free, price, categories,
     * tags, audiences, venue, etc.) is never touched by ingestion and is always safe to hand-edit.
     */
    public const INGESTED_FIELDS = [
        'title', 'description', 'start_at', 'end_at', 'all_day', 'timezone',
        'location_name_override', 'canonical_url', 'organizer_id',
    ];

    /**
     * Maps each INGESTED_FIELDS column to the key IcsCollector::normalize() gives it in a
     * SourceRecord's raw_payload — the only place a field's live "what does the source currently
     * say" value can be read from, for the editor's stale-field comparison. organizer_id has no
     * entry: ingestion sources it from Source::$organization_id, not from the feed payload itself.
     */
    public const SOURCE_PAYLOAD_KEYS = [
        'title' => 'title',
        'description' => 'description',
        'start_at' => 'start_at',
        'end_at' => 'end_at',
        'all_day' => 'all_day',
        'timezone' => 'timezone',
        'location_name_override' => 'location',
        'canonical_url' => 'url',
    ];

    /** The global scope below, by name, for the few places that are allowed past it. */
    public const PUBLIC_ONLY = 'public-only';

    /** Online links are for a group's members, so they never travel with a serialized event. */
    protected $hidden = ['join_url'];

    /**
     * Serialized with every event so public pages never have to decide whether canonical_url is
     * safe to put in an href.
     */
    protected $appends = ['details_url'];

    protected $fillable = [
        'uuid', 'event_series_id', 'title', 'slug', 'short_description', 'description',
        'start_at', 'end_at', 'timezone', 'all_day', 'venue_id', 'organizer_id',
        'location_name_override', 'address_override', 'latitude', 'longitude',
        'canonical_url', 'ticket_url', 'price_min', 'price_max', 'currency', 'is_free',
        'age_restriction', 'accessibility_notes', 'primary_image_path',
        'status', 'editorial_status', 'verification_status', 'access_scope', 'overridden_fields', 'stale_fields',
        'created_by_user_id', 'published_at', 'last_verified_at',
        'community_group_id', 'group_audience', 'join_url',
    ];

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'all_day' => 'boolean',
            'is_free' => 'boolean',
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
            'price_min' => 'decimal:2',
            'price_max' => 'decimal:2',
            'overridden_fields' => 'array',
            'stale_fields' => 'array',
            'published_at' => 'datetime',
            'last_verified_at' => 'datetime',
        ];
    }

    /**
     * An event that belongs to a group is private unless everything says otherwise, so that a page, feed or count
     * written without groups in mind leaves it out. It is public only when its leader chose that, it is neither a
     * draft nor cancelled (the public cards do not show a cancellation), and its group is active and not hidden. A group's own screens
     * reach their events through CommunityGroup::events().
     */
    protected static function booted(): void
    {
        static::addGlobalScope(self::PUBLIC_ONLY, function (Builder $query) {
            $query->where(fn (Builder $either) => $either
                ->whereNull('events.community_group_id')
                ->orWhere(fn (Builder $public) => $public
                    ->where('events.group_audience', 'public')
                    ->where('events.status', 'scheduled')
                    ->whereExists(fn ($group) => $group->selectRaw('1')
                        ->from('community_groups')
                        ->whereColumn('community_groups.id', 'events.community_group_id')
                        ->where('community_groups.status', 'active')
                        // A hidden group has nothing public.
                        ->where('community_groups.visibility', '!=', 'hidden'))));
        });
    }

    /**
     * Backstop for every write path (the editor, the clipper, public submissions); ingestion
     * already cleans the value, and cleaning is idempotent.
     */
    protected function canonicalUrl(): Attribute
    {
        return Attribute::set(fn (?string $value) => ExternalUrl::clean($value));
    }

    /** The event's own page: canonical_url when it is safe to link (ExternalUrl::web), otherwise null. */
    protected function detailsUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => ExternalUrl::web($this->canonical_url));
    }

    public function isFieldOverridden(string $field): bool
    {
        return in_array($field, $this->overridden_fields ?? [], true);
    }

    public function hasStaleFields(): bool
    {
        return ($this->stale_fields ?? []) !== [];
    }

    /**
     * Merges $fields into overridden_fields (deduped), for the editor to call whenever it saves a
     * hand-edited value to one of the INGESTED_FIELDS columns.
     */
    public function protectFields(array $fields): void
    {
        $this->overridden_fields = array_values(array_unique([...($this->overridden_fields ?? []), ...$fields]));
    }

    /**
     * Removes a single field from both overridden_fields and stale_fields — for the editor's
     * "sync to source" action, which adopts the source's current value and lifts the lock.
     */
    public function unlockField(string $field): void
    {
        $this->overridden_fields = array_values(array_diff($this->overridden_fields ?? [], [$field]));
        $this->stale_fields = array_values(array_diff($this->stale_fields ?? [], [$field]));
    }

    /**
     * Compares a currently-stored attribute value (as Eloquent's own casts return it — possibly a
     * Carbon instance or a real bool) against a freshly-obtained value for that same field, which
     * may still be a raw string/scalar. Shared by IngestIcsSources (comparing against a fetched ICS
     * item) and EventEditController (comparing against a submitted form value), so "did this field
     * actually change" is judged identically everywhere it matters.
     */
    public static function valuesDiffer(mixed $current, mixed $incoming): bool
    {
        if ($current instanceof \DateTimeInterface) {
            $incoming = $incoming === null ? null : Carbon::parse($incoming);

            return $incoming === null
                ? $current !== null
                : ! $current->equalTo($incoming);
        }

        if (is_bool($current)) {
            return $current !== (bool) $incoming;
        }

        return $current !== ($incoming === '' ? null : $incoming);
    }

    /**
     * Eloquent stores whatever wall-clock numbers a Carbon object holds — it does not convert to
     * UTC first. Handing it a Carbon already in another timezone (e.g. Carbon::now('America/Los_Angeles'))
     * would silently store the wrong instant, since retrieval re-parses the stored string assuming
     * UTC. These mutators force a real UTC conversion at the boundary, so every caller (tinker, a
     * future ingestion job, the clipper, an admin form) is safe by default. A caller passing a plain
     * string with no timezone info should attach the correct source timezone explicitly first —
     * e.g. Carbon::parse($raw, $sourceTimezone) — since the mutator can't infer intent from a bare
     * string.
     */
    protected function setStartAtAttribute(mixed $value): void
    {
        $this->attributes['start_at'] = $value ? Carbon::parse($value)->utc() : null;
    }

    protected function setEndAtAttribute(mixed $value): void
    {
        $this->attributes['end_at'] = $value ? Carbon::parse($value)->utc() : null;
    }

    public function eventSeries(): BelongsTo
    {
        return $this->belongsTo(EventSeries::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(CommunityGroup::class, 'community_group_id');
    }

    public function series(): BelongsTo
    {
        return $this->belongsTo(GroupEventSeries::class, 'group_series_id');
    }

    /**
     * The moment after which a group event is behind us: its start, or its end where it runs into a later day, so that
     * the second day of a weekend can still be changed or called off.
     */
    public function lastMoment(): CarbonInterface
    {
        $zone = 'America/Los_Angeles';

        return $this->end_at !== null && ! $this->end_at->copy()->setTimezone($zone)->isSameDay($this->start_at->copy()->setTimezone($zone))
            ? $this->end_at
            : $this->start_at;
    }

    /** Is there still something to tell people about? A postponed event is waiting for its date, whenever the old one was. */
    public function stillAhead(): bool
    {
        return $this->lastMoment()->isFuture() || $this->settings?->postponed_at !== null;
    }

    /** Answers to a group event, and what its leader chose about sign-up. */
    public function responses(): HasMany
    {
        return $this->hasMany(EventResponse::class);
    }

    /** People a leader or host put on the list by name. */
    public function addedGuests(): HasMany
    {
        return $this->hasMany(EventGuest::class);
    }

    public function settings(): HasOne
    {
        return $this->hasOne(EventSetting::class);
    }

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organizer_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'event_categories');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'event_tags');
    }

    public function audiences(): BelongsToMany
    {
        return $this->belongsToMany(Audience::class, 'event_audiences');
    }

    /** Explicit channel states (curated, featured, excluded); see scopeInChannel() for the computed membership. */
    public function channelPicks(): BelongsToMany
    {
        return $this->belongsToMany(Channel::class, 'event_channels')
            ->withPivot(['relationship_type', 'added_by_user_id'])
            ->withTimestamps();
    }

    public function eventSources(): HasMany
    {
        return $this->hasMany(EventSource::class);
    }

    public function publicSubmissions(): HasMany
    {
        return $this->hasMany(PublicSubmission::class);
    }

    /**
     * What a curator may see and act on: published events and events still waiting for review,
     * never rejected events or an administrator's private clipper drafts. A pick never publishes
     * an event; this only decides which events a curator can pick.
     */
    public function scopeVisibleToCurators(Builder $query): Builder
    {
        return $query->whereIn('events.editorial_status', ['published', 'pending_review', 'unreviewed'])
            ->where('events.status', '!=', 'draft');
    }

    /** Events listed under these organizations (organizer_id). Group events and an administrator's private drafts are left out. */
    public function scopeOfOrganizations(Builder $query, array $organizationIds): Builder
    {
        return $query->whereIn('events.organizer_id', $organizationIds)
            ->whereNull('events.community_group_id')
            ->where('events.status', '!=', 'draft');
    }

    public function editLog(): HasMany
    {
        return $this->hasMany(EventEditLog::class)->latest('id');
    }

    /** Has not ended yet. */
    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('events.start_at', '>=', now())->orWhere('events.end_at', '>=', now()));
    }

    /** Over: the complement of scopeUpcoming(). */
    public function scopeEnded(Builder $query): Builder
    {
        return $query->where('events.start_at', '<', now())
            ->where(fn (Builder $q) => $q->whereNull('events.end_at')->orWhere('events.end_at', '<', now()));
    }

    /**
     * Events that are in the channel: at least one category linked to the channel, or an explicit
     * curated or featured row, and no excluded row. Membership is computed here rather than stored
     * per event; see community/Community Phase 2 Slice 1 Plan.md, section 6, for why. Does not look
     * at publication status, so callers add scopePublished() where the public can see the result.
     */
    public function scopeInChannel(Builder $query, Channel $channel): Builder
    {
        $explicit = fn (array $types) => DB::table('event_channels')
            ->select('event_id')
            ->where('channel_id', $channel->id)
            ->whereIn('relationship_type', $types);

        return $query
            ->whereNotIn('events.id', $explicit(['excluded']))
            ->where(function (Builder $inner) use ($channel, $explicit) {
                $inner->whereIn('events.id', DB::table('event_categories')
                    ->select('event_id')
                    ->whereIn('category_id', DB::table('channel_categories')->select('category_id')->where('channel_id', $channel->id)))
                    ->orWhereIn('events.id', $explicit(['curated', 'featured']));
            });
    }

    /**
     * Publicly visible per community/reference/Community Information Platform - Database Schema
     * section 97: editorial_status = published AND status not in (draft, candidate).
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('editorial_status', 'published')
            ->whereNotIn('status', ['draft', 'candidate']);
    }

    /**
     * Events overlapping [$start, $end) — used by the day/week/month calendar views, which need
     * every event touching the visible range, not just ones that start inside it (a multi-day event
     * that started yesterday but runs into today's grid cell must still show up on today).
     *
     * $start/$end must be converted to true UTC instants before binding, the same requirement as
     * setStartAtAttribute() above — a query binding is stringified as whatever wall-clock numbers
     * the Carbon object holds, so a caller's Pacific-anchored range (e.g. CalendarRangeCalculator's
     * output) would otherwise get compared against start_at's UTC values as if it were already UTC.
     */
    public function scopeBetween(Builder $query, \DateTimeInterface $start, \DateTimeInterface $end): Builder
    {
        $start = Carbon::instance($start)->utc();
        $end = Carbon::instance($end)->utc();

        return $query->where('start_at', '<', $end)
            ->where(fn (Builder $q) => $q->where('end_at', '>=', $start)
                ->orWhere(fn (Builder $q2) => $q2->whereNull('end_at')->where('start_at', '>=', $start)));
    }
}
