<?php

namespace App\Support\Collections;

use App\Models\Gallery;
use App\Models\HelpResource;
use App\Models\LeaderGuide;
use App\Models\Outing;
use App\Support\Galleries\GalleryDirectory;
use Illuminate\Database\Eloquent\Model;

/**
 * The curated collections that have the review workflow (decisions/2026-12-24-review-workflow-collection-access-private-notes-and-admin-only-export.md).
 * Museums, Farmers Markets and Public Art join in a second phase.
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
            'outdoors' => new Collection('outdoors', 'Outdoors', Outing::class, 'outdoors.manage.index', fn (Model $r) => self::unmetResearch($r), fn (Model $r) => $r->access === 'hold' ? ['A place on hold is never shown.'] : []),
            'galleries' => new Collection('galleries', 'Art Galleries', Gallery::class, 'galleries.manage.index', fn (Model $r) => self::unmetResearch($r), fn (Model $r) => in_array($r->state, GalleryDirectory::SHOWABLE_STATES, true) ? [] : ['A gallery with this status is never shown.']),
            'find-help' => new Collection('find-help', 'Find Help', HelpResource::class, 'findhelp.manage.index', fn (Model $r) => self::unmetHelp($r), fn (Model $r) => in_array($r->status, ['hold', 'closed'], true) ? ['A provider on hold or closed is never shown.'] : []),
            'lead-a-group' => new Collection('lead-a-group', 'Lead a Group guides', LeaderGuide::class, 'lead.manage.index', fn (Model $r) => self::unmetGuide($r), fn () => [], 'title'),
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
}
