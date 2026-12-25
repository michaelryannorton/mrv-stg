<?php

namespace App\Support\Collections;

use App\Models\Artwork;
use App\Models\Gallery;
use App\Models\HelpResource;
use App\Models\LeaderGuide;
use App\Models\Listing;
use App\Models\Market;
use App\Models\Outing;
use App\Support\Galleries\GalleryDirectory;
use Illuminate\Database\Eloquent\Model;

/**
 * The curated collections that have the review workflow (decisions/2026-12-24-review-workflow-collection-access-private-notes-and-admin-only-export.md).
 * Museums, Farmers Markets and Public Art joined in a second phase (logs/2026 1224 1226 Plan For Phase 2 Of The Review Workflow, Museums, Farmers Markets And Public Art.md).
 */
final class Collections
{
    /** How the details of an Outdoors or Galleries record were confirmed. */
    public const CONFIRM_METHODS = ['page' => 'Official page read', 'phone' => 'By phone', 'email' => 'By email', 'visit' => 'In person', 'other' => 'Other'];

    /** @var array<string, Collection>|null */
    private static ?array $all = null;

    /** @return array<string, Collection> */
    public static function all(): array
    {
        return self::$all ??= [
            'outdoors' => new Collection('outdoors', 'Outdoors', Outing::class, 'outdoors.manage.index', fn (Model $r) => [...self::unmetResearch($r), ...self::pictureNeeds($r)], fn (Model $r) => $r->access === 'hold' ? ['A place on hold is never shown.'] : [], 'name', null, fn (Model $r) => self::pictureNeeds($r)),
            'galleries' => new Collection('galleries', 'Art Galleries', Gallery::class, 'galleries.manage.index', fn (Model $r) => [...self::unmetResearch($r), ...self::pictureNeeds($r)], fn (Model $r) => in_array($r->state, GalleryDirectory::SHOWABLE_STATES, true) ? [] : ['A gallery with this status is never shown.'], 'name', null, fn (Model $r) => self::pictureNeeds($r)),
            'find-help' => new Collection('find-help', 'Find Help', HelpResource::class, 'findhelp.manage.index', fn (Model $r) => self::unmetHelp($r), fn (Model $r) => in_array($r->status, ['hold', 'closed'], true) ? ['A provider on hold or closed is never shown.'] : []),
            'lead-a-group' => new Collection('lead-a-group', 'Lead a Group guides', LeaderGuide::class, 'lead.manage.index', fn (Model $r) => self::unmetGuide($r), fn () => [], 'title'),
            // Museums share the `listings` table with later collections of cards, so every query on them is scoped to their own rows.
            'museums' => new Collection('museums', 'Museums', Listing::class, 'museums.manage.index', fn (Model $r) => self::unmetMuseum($r), fn () => [], 'name', fn ($q) => $q->where('listings.collection', Listing::MUSEUMS), fn (Model $r) => self::pictureNeeds($r)),
            'markets' => new Collection('markets', 'Farmers Markets', Market::class, 'markets.manage.index', fn (Model $r) => [...self::unmetMarket($r), ...self::pictureNeeds($r)], fn () => [], 'name', null, fn (Model $r) => self::pictureNeeds($r)),
            'public-art' => new Collection('public-art', 'Public Art', Artwork::class, 'arts.artworks.index', fn (Model $r) => self::unmetArtwork($r), fn () => [], 'title', null, fn (Model $r) => self::pictureNeeds($r)),
        ];
    }

    public static function get(string $key): Collection
    {
        return self::all()[$key] ?? throw new \InvalidArgumentException("Unknown collection {$key}");
    }

    public static function has(string $key): bool
    {
        return isset(self::all()[$key]);
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function forModel(Model|string $model): Collection
    {
        $class = is_string($model) ? $model : $model::class;
        foreach (self::all() as $collection) {
            if ($collection->model === $class) {
                return $collection;
            }
        }
        throw new \InvalidArgumentException("No collection for {$class}");
    }

    /** What Outdoors and Galleries need before a record is Complete. @return list<string> */
    private static function unmetResearch(Model $r): array
    {
        $unmet = [];
        if (trim((string) $r->summary) === '') {
            $unmet[] = 'Write the visitor wording.';
        }
        if ($r->confirmed_on === null || trim((string) $r->confirmed_method) === '') {
            $unmet[] = 'Record how and when the details were confirmed.';
        }
        if (count($r->sources ?? []) === 0) {
            $unmet[] = 'List at least one source.';
        }

        return $unmet;
    }

    /** @return list<string> */
    private static function unmetHelp(Model $r): array
    {
        $unmet = [];
        if ($r->status !== 'ready' || $r->confirmed_on === null || trim((string) $r->confirmed_method) === '') {
            $unmet[] = 'Confirm the record with the provider: status "Confirmed by an editor", with the date and the way it was confirmed.';
        }
        if (trim((string) $r->phone) === '' && trim((string) $r->cta_url) === '') {
            $unmet[] = 'Give a phone number or a web address for the provider.';
        }
        if (trim((string) $r->description) === '') {
            $unmet[] = 'Write the description.';
        }

        return $unmet;
    }

    /** @return list<string> */
    private static function unmetGuide(Model $r): array
    {
        $unmet = [];
        if ($r->status !== 'ready' || $r->reviewed_on === null) {
            $unmet[] = 'Record the review: status "Reviewed by an editor" with the review date.';
        }
        if (trim((string) $r->summary) === '' || trim((string) $r->body) === '') {
            $unmet[] = 'Give the guide a summary and a body.';
        }

        return $unmet;
    }

    /** What a museum needs before it is Complete. @return list<string> */
    /** Museums and artworks need one picture that is ticked for the page and whose rights are cleared. @return list<string> */
    public static function pictureNeeds(Model $r): array
    {
        if (method_exists($r, 'needsPicture') && ! $r->needsPicture()) {
            return [];
        }
        $parent = method_exists($r, 'hasShownPicture') ? $r->hasShownPicture() : $r->pictures()->shown()->exists();

        return $parent ? [] : ['Add a picture that is ticked for the page and whose rights are cleared.'];
    }

    private static function unmetMuseum(Model $r): array
    {
        $unmet = [];
        if (trim((string) $r->summary) === '') {
            $unmet[] = 'Write the summary.';
        }
        if ($r->needs_check || $r->checked_on === null) {
            $unmet[] = 'Confirm the details: untick "Details not confirmed" and record the date they were checked.';
        }
        if (count($r->sources ?? []) === 0) {
            $unmet[] = 'List at least one source page.';
        }

        $unmet = [...$unmet, ...self::pictureNeeds($r)];

        return $unmet;
    }

    /** @return list<string> */
    private static function unmetMarket(Model $r): array
    {
        $unmet = [];
        if (trim((string) $r->description) === '') {
            $unmet[] = 'Write the description.';
        }
        if (! is_array($r->seasons) || $r->seasons === []) {
            $unmet[] = 'Give the market a season, or choose "no set dates".';
        }
        if ($r->needs_check || $r->checked_on === null) {
            $unmet[] = 'Confirm the details: untick "Verify before visiting" and record the date they were checked.';
        }
        if (trim((string) $r->website) === '' && count($r->sources ?? []) === 0) {
            $unmet[] = 'Give the market\'s website or list a source page.';
        }

        return $unmet;
    }

    /** @return list<string> */
    private static function unmetArtwork(Model $r): array
    {
        $unmet = [];
        if (trim((string) $r->description) === '') {
            $unmet[] = 'Write the description.';
        }
        if (trim((string) $r->address) === '' && ($r->latitude === null || $r->longitude === null)) {
            $unmet[] = 'Give a street address or a map point.';
        }
        if (count($r->sources ?? []) === 0) {
            $unmet[] = 'List at least one source page.';
        }
        if ($r->checked_on === null) {
            $unmet[] = 'Record the date the details were checked.';
        }

        $unmet = [...$unmet, ...self::pictureNeeds($r)];

        return $unmet;
    }
}
