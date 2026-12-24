<?php

namespace App\Support\Collections;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * The "Needs attention" and "State" selectors shared by the four staff lists. Each attention choice is a database condition (so a bulk action
 * can run it again on the server); a test compares them with the reasons the lists print beside each record.
 */
final class CollectionFilters
{
    public const STALE_DAYS = 90;

    public const HELP_STALE_DAYS = 180;

    /** @var array<string, string> */
    private const COMMON = [
        'never_checked' => 'Never checked',
        'stale' => 'Not checked lately',
        'awaiting_review' => 'Complete, awaiting review',
        'returned' => 'Returned to an editor',
        'changed_since_public' => 'Changed since made Public',
        'mine' => 'Assigned to me',
        'unassigned' => 'Not assigned',
    ];

    /** @var array<string, array<string, string>> */
    private const OWN = [
        'outdoors' => ['unconfirmed' => 'Details not confirmed', 'no_wording' => 'No visitor wording'],
        'galleries' => ['unconfirmed' => 'Details not confirmed', 'no_wording' => 'No visitor wording'],
        'find-help' => ['unconfirmed' => 'Not confirmed with the provider', 'no_contact' => 'No phone or link', 'source_failed' => 'Source or link did not load'],
        'lead-a-group' => ['unconfirmed' => 'Not reviewed', 'no_wording' => 'No summary'],
        'museums' => ['unconfirmed' => 'Details not confirmed', 'no_wording' => 'No summary', 'no_source' => 'No source page', 'no_picture' => 'No approved picture'],
        'markets' => ['unconfirmed' => 'Details not confirmed', 'no_wording' => 'No description', 'no_source' => 'No website or source'],
        'public-art' => ['no_wording' => 'No description', 'no_source' => 'No source page', 'no_place' => 'No address or map point', 'no_picture' => 'No approved picture'],
    ];

    /** @return array<string, string> */
    public static function attentionOptions(string $key): array
    {
        return [...(self::OWN[$key] ?? []), ...self::COMMON];
    }

    /** @return array<string, string> */
    public static function stateOptions(): array
    {
        return ['in_progress' => 'In progress', 'complete' => 'Complete, awaiting review', 'returned' => 'Returned', 'public' => 'Public', 'hidden' => 'Hidden'];
    }

    /**
     * Narrow a query by the `attention` and `state` choices in the request.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public static function apply(Builder $query, string $key, Request $request, ?User $user = null, ?string $today = null): Builder
    {
        $attention = (string) $request->query('attention', '');
        $state = (string) $request->query('state', '');
        if (array_key_exists($state, self::stateOptions())) {
            $query->where('review_state', $state);
        }
        if (array_key_exists($attention, self::attentionOptions($key))) {
            self::scope($query, $key, $attention, $user, $today);
        }

        return $query;
    }

    /**
     * @param  Builder<Model>  $query
     */
    public static function scope(Builder $query, string $key, string $attention, ?User $user = null, ?string $today = null): void
    {
        $table = Collections::get($key)->table();
        $days = $key === 'find-help' ? self::HELP_STALE_DAYS : self::STALE_DAYS;
        $stale = CarbonImmutable::parse($today ?? now()->toDateString())->subDays($days)->toDateString();
        // The column that holds the words a visitor reads: markets and artworks call it the description.
        $wording = in_array($key, ['markets', 'public-art'], true) ? 'description' : 'summary';
        match ($attention) {
            'never_checked' => $query->whereNull("{$table}.checked_on"),
            'stale' => $key === 'find-help'
                ? $query->where('status', 'ready')->whereNotNull('confirmed_on')->where('confirmed_on', '<', $stale)
                : $query->whereNotNull("{$table}.checked_on")->where("{$table}.checked_on", '<', $stale),
            'awaiting_review' => $query->where('review_state', 'complete'),
            'returned' => $query->where('review_state', 'returned'),
            'changed_since_public' => $query->where('review_state', 'public')->whereExists(fn ($q) => $q->selectRaw('1')->from('record_revisions')
                ->whereColumn('record_revisions.record_id', "{$table}.id")->where('record_revisions.collection', $key)
                ->where('record_revisions.action', 'updated')->whereColumn('record_revisions.created_at', '>', "{$table}.published_at")),
            'mine' => $query->where('assigned_to', $user?->id ?? 0),
            'unassigned' => $query->whereNull('assigned_to'),
            'unconfirmed' => match ($key) {
                'find-help' => $query->where(fn ($w) => $w->where('status', 'pending')->orWhereNull('confirmed_on')),
                'lead-a-group' => $query->whereNull('reviewed_on'),
                'museums', 'markets' => $query->where("{$table}.needs_check", true),
                default => $query->whereNull('confirmed_on'),
            },
            'no_wording' => $query->where(fn ($w) => $w->whereNull($wording)->orWhere($wording, '')),
            'no_source' => $key === 'markets'
                ? $query->where(fn ($w) => $w->whereNull('website')->orWhere('website', ''))->where(fn ($w) => $w->whereNull('sources')->orWhere('sources', '[]'))
                : $query->where(fn ($w) => $w->whereNull('sources')->orWhere('sources', '[]')),
            'no_picture' => $query->whereDoesntHave('pictures', fn ($q) => $q->shown()),
            'no_place' => $query->where(fn ($w) => $w->whereNull('address')->orWhere('address', ''))->where(fn ($w) => $w->whereNull('latitude')->orWhereNull('longitude')),
            'no_contact' => $query->where(fn ($w) => $w->whereNull('phone')->orWhere('phone', ''))->where(fn ($w) => $w->whereNull('cta_url')->orWhere('cta_url', '')),
            'source_failed' => $query->where(fn ($w) => $w->where('evidence->source', 'failed')->orWhere('evidence->link', 'failed')),
            default => null,
        };
    }

    /**
     * How many records each attention choice matches, for the numbers beside the selector.
     *
     * @return array<string, int>
     */
    public static function counts(string $key, ?User $user): array
    {
        $counts = [];
        foreach (array_keys(self::attentionOptions($key)) as $choice) {
            $query = Collections::get($key)->query();
            self::scope($query, $key, $choice, $user);
            $counts[$choice] = $query->count();
        }

        return $counts;
    }
}
