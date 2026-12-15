<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Audience;
use App\Models\Category;
use App\Models\Event;
use App\Models\EventEditLog;
use App\Models\Organization;
use App\Models\Tag;
use App\Models\Venue;
use App\Support\Events\EventFieldLabels;
use App\Support\Events\EventUpdater;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EventEditController extends Controller
{
    public function edit(Event $event): Response
    {
        $event->load(['venue', 'organizer', 'categories', 'tags', 'audiences', 'eventSources.source', 'eventSources.sourceRecord']);

        return Inertia::render('admin/events/edit', [
            'event' => $event,
            'sourceValues' => app(EventUpdater::class)->feedValues($event),
            'edit_log' => $event->editLog()->with(['user:id,name', 'organization:id,name'])->limit(30)->get()->map(fn (EventEditLog $entry) => [
                'action' => $entry->action,
                'fields' => EventFieldLabels::names($entry->changed_fields ?? [], admin: true),
                'by' => $entry->user?->name,
                'organization' => $entry->organization?->name,
                'at' => $entry->created_at?->toIso8601String(),
            ])->values(),
            'venues' => Venue::orderBy('name')->get(['id', 'name', 'city']),
            'organizations' => Organization::orderBy('name')->get(['id', 'name']),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'tags' => Tag::orderBy('name')->get(['id', 'name']),
            'audiences' => Audience::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, Event $event, EventUpdater $updater): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:500',
            'short_description' => 'nullable|string',
            'description' => 'nullable|string',
            'start_at' => 'required|date',
            'end_at' => 'nullable|date|after_or_equal:start_at',
            'timezone' => 'required|string|max:64',
            'all_day' => 'boolean',
            'venue_id' => 'nullable|integer|exists:venues,id',
            'organizer_id' => 'nullable|integer|exists:organizations,id',
            'location_name_override' => 'nullable|string|max:255',
            'address_override' => 'nullable|string',
            'canonical_url' => 'nullable|url|max:2048',
            'ticket_url' => 'nullable|url|max:2048',
            'price_min' => 'nullable|numeric|min:0',
            'price_max' => 'nullable|numeric|min:0',
            'currency' => 'nullable|string|size:3',
            'is_free' => 'boolean',
            'age_restriction' => 'nullable|string|max:255',
            'accessibility_notes' => 'nullable|string',
            'category_ids' => 'array',
            'category_ids.*' => 'integer|exists:categories,id',
            'tag_ids' => 'array',
            'tag_ids.*' => 'integer|exists:tags,id',
            'audience_ids' => 'array',
            'audience_ids.*' => 'integer|exists:audiences,id',
        ], [], EventFieldLabels::attributes());

        $categoryIds = $data['category_ids'] ?? [];
        $tagIds = $data['tag_ids'] ?? [];
        $audienceIds = $data['audience_ids'] ?? [];
        unset($data['category_ids'], $data['tag_ids'], $data['audience_ids']);

        // A full-form save is a review of the event: any previously flagged disagreement with the feed is resolved by it.
        $updater->update($event, $data, resolvesStale: true);
        $event->categories()->sync($categoryIds);
        $event->tags()->sync($tagIds);
        $event->audiences()->sync($audienceIds);

        return redirect()->route('admin.events.index')->with('success', "\"{$event->title}\" updated.");
    }

    /**
     * Adopts the source's current value for a single locked field — used from the editor's "sync to
     * source" action once a curator has looked at a flagged field and decided to accept the source's
     * newer value rather than keep their own edit. Lifts the lock on that one field only; every other
     * locked field (and its staleness, if any) is untouched.
     */
    public function syncField(Request $request, Event $event, EventUpdater $updater): RedirectResponse
    {
        $data = $request->validate([
            'field' => 'required|string|in:'.implode(',', Event::INGESTED_FIELDS),
        ]);
        $field = $data['field'];

        if (! $updater->useFeedValue($event, $field)) {
            return back()->with('success', 'No current source value to sync — nothing changed.');
        }

        return redirect()->route('admin.events.edit', $event)->with('success', "\"{$field}\" synced to the source's current value.");
    }
}
