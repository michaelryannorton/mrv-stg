<?php

namespace App\Http\Controllers\Organizations;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventEditLog;
use App\Models\Organization;
use App\Models\Venue;
use App\Support\Events\EventFieldLabels;
use App\Support\Events\EventUpdater;
use App\Support\Events\OrganizationListing;
use App\Support\ExternalUrl;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * An organization's manager: the events listed under the organizations they are assigned to, and nothing else; any
 * other event or organization is a 404. They change what a visitor reads (title, description, time, place, links,
 * cost, access notes), withdraw and put back a listing, add an event by hand, and edit the organization's own profile.
 * Categories, tags, audiences, the organizer and the review state stay with administrators. A changed field is locked
 * against the feed (EventUpdater); every action is written to the event's log (EventEditLog).
 */
class ManagerEventController extends Controller
{
    /** Fields a manager may change, as validation rules; nothing else is read from the request. */
    private const RULES = [
        'title' => 'required|string|max:500',
        'short_description' => 'nullable|string|max:1000',
        'description' => 'nullable|string|max:20000',
        'start_at' => 'required|date',
        'end_at' => 'nullable|date|after_or_equal:start_at',
        'timezone' => 'required|timezone:all',
        'all_day' => 'boolean',
        'venue_id' => 'nullable|integer|exists:venues,id',
        'location_name_override' => 'nullable|string|max:255',
        'address_override' => 'nullable|string|max:1000',
        'canonical_url' => 'nullable|url|max:2048',
        'ticket_url' => 'nullable|url|max:2048',
        'price_min' => 'nullable|numeric|min:0',
        'price_max' => 'nullable|numeric|min:0',
        'currency' => 'nullable|string|size:3',
        'is_free' => 'boolean',
        'age_restriction' => 'nullable|string|max:255',
        'accessibility_notes' => 'nullable|string|max:5000',
    ];

    /** The fed fields a manager can take the feed's value for (not the organizer, which is theirs by assignment). */
    private const FED = ['title', 'description', 'start_at', 'end_at', 'all_day', 'timezone', 'location_name_override', 'canonical_url'];

    public function index(Request $request): Response
    {
        return Inertia::render('organization-manager/index', [
            'organizations' => $request->user()->managedOrganizations()->orderBy('organizations.name')->get()
                ->map(fn (Organization $organization) => [
                    'id' => $organization->id,
                    'name' => $organization->name,
                    'events' => OrganizationListing::rows($organization->id),
                    'past_shown' => OrganizationListing::PAST_SHOWN,
                ])->values(),
        ]);
    }

    public function create(Request $request, Organization $organization): Response
    {
        $this->mineOrganization($request, $organization);

        return Inertia::render('organization-manager/event', [
            'organization' => ['id' => $organization->id, 'name' => $organization->name],
            'event' => null,
            'venues' => $this->venues(),
            'sourceValues' => [],
            'publishesAtOnce' => $this->publishesAtOnce($organization),
            'log' => [],
        ]);
    }

    public function store(Request $request, Organization $organization): RedirectResponse
    {
        $this->mineOrganization($request, $organization);
        $data = $request->validate(self::RULES, [], EventFieldLabels::attributes());

        $data['start_at'] = Carbon::parse($data['start_at'], $data['timezone']);
        $data['end_at'] = isset($data['end_at']) ? Carbon::parse($data['end_at'], $data['timezone']) : null;
        $data['slug'] = Str::slug($data['title']).'-'.Str::random(6);
        $data['organizer_id'] = $organization->id;
        $data['created_by_user_id'] = $request->user()->id;
        $data['status'] = 'scheduled';
        $live = $this->publishesAtOnce($organization);
        $data['editorial_status'] = $live ? 'published' : 'pending_review';
        $data['published_at'] = $live ? now() : null;

        $event = Event::create($data);
        $this->log($request, $event, $organization, 'created', []);

        return redirect()->route('my-organization.index')->with('success', $live
            ? "\"{$event->title}\" is on the calendar."
            : "\"{$event->title}\" is saved and waits for an administrator to review it before visitors see it.");
    }

    public function edit(Request $request, Event $event): Response
    {
        $organization = $this->mine($request, $event);
        $event->load(['eventSources.source:id,name', 'editLog' => fn ($log) => $log->limit(15)->with('user:id,name')]);
        $feed = collect((new EventUpdater)->feedValues($event))->only(self::FED)->all();

        return Inertia::render('organization-manager/event', [
            'organization' => ['id' => $organization->id, 'name' => $organization->name],
            'event' => [
                ...$event->only(array_keys(self::RULES)),
                'id' => $event->id,
                'overridden_fields' => $event->overridden_fields ?? [],
                'stale_fields' => $event->stale_fields ?? [],
                'feed_name' => $event->eventSources->first()?->source?->name,
                'state' => OrganizationListing::states(collect([$event]))[$event->id],
            ],
            'venues' => $this->venues(),
            'sourceValues' => $feed,
            'publishesAtOnce' => false,
            'log' => $event->editLog->map(fn (EventEditLog $entry) => [
                'action' => $entry->action,
                'fields' => EventFieldLabels::names($entry->changed_fields ?? []),
                'by' => $entry->user?->name,
                'at' => $entry->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function update(Request $request, Event $event, EventUpdater $updater): RedirectResponse
    {
        $organization = $this->mine($request, $event);
        $data = $request->validate(self::RULES, [], EventFieldLabels::attributes());

        $updater->update($event, $data, resolvesStale: false);
        $changed = array_values(array_diff(array_keys($event->getChanges()), ['updated_at', 'overridden_fields', 'stale_fields']));

        if ($changed === []) {
            return redirect()->route('my-organization.events.edit', $event)->with('success', 'Nothing was different, so nothing changed.');
        }

        $this->log($request, $event, $organization, 'edited', $changed);

        return redirect()->route('my-organization.events.edit', $event)->with('success', $event->editorial_status === 'published'
            ? 'Saved. Visitors see it now.'
            : 'Saved. It is not on the calendar yet; an administrator has to review it first.');
    }

    /** Takes the feed's current value for one field the manager had changed, and lets the feed keep it up to date again. */
    public function useFeedValue(Request $request, Event $event, EventUpdater $updater): RedirectResponse
    {
        $organization = $this->mine($request, $event);
        $field = $request->validate(['field' => 'required|string|in:'.implode(',', self::FED)])['field'];

        if (! $updater->useFeedValue($event, $field)) {
            return back()->with('success', 'The feed has no value for that field, so nothing changed.');
        }

        $this->log($request, $event, $organization, 'used_feed_value', [$field]);

        return redirect()->route('my-organization.events.edit', $event)->with('success', 'Now using the feed’s value.');
    }

    /** Takes the listing off the calendar. The next feed run leaves it withdrawn. */
    public function withdraw(Request $request, Event $event): RedirectResponse
    {
        $organization = $this->mine($request, $event);
        abort_if($event->editorial_status === 'rejected', 422, 'This listing is already off the calendar.');

        $before = $event->editorial_status;
        $event->update(['editorial_status' => 'rejected']);
        $this->log($request, $event, $organization, 'withdrew', ['editorial_status' => [$before, 'rejected']]);

        return redirect()->route('my-organization.index')->with('success', "\"{$event->title}\" is off the calendar. You can put it back from its page.");
    }

    /** Reverses a withdrawal the organization made. An administrator's rejection is not undone here. */
    public function restore(Request $request, Event $event): RedirectResponse
    {
        $organization = $this->mine($request, $event);
        abort_unless(OrganizationListing::states(collect([$event]))[$event->id] === 'withdrawn', 422, 'Only a listing you withdrew can be put back.');

        $last = EventEditLog::where('event_id', $event->id)->where('action', 'withdrew')->latest('id')->first();
        $previous = $last?->changed_fields['editorial_status'][0] ?? 'pending_review';
        $event->update(['editorial_status' => in_array($previous, ['published', 'pending_review', 'unreviewed'], true) ? $previous : 'pending_review']);
        $this->log($request, $event, $organization, 'put_back', ['editorial_status' => ['rejected', $event->editorial_status]]);

        return redirect()->route('my-organization.events.edit', $event)->with('success', $event->editorial_status === 'published'
            ? 'It is back on the calendar.'
            : 'It is back in the review queue.');
    }

    public function profile(Request $request, Organization $organization): Response
    {
        $this->mineOrganization($request, $organization);

        return Inertia::render('organization-manager/profile', [
            'organization' => $organization->only(['id', 'name', 'description', 'website_url', 'phone', 'email']),
        ]);
    }

    public function updateProfile(Request $request, Organization $organization): RedirectResponse
    {
        $this->mineOrganization($request, $organization);
        $data = $request->validate([
            'description' => 'nullable|string|max:5000',
            'website_url' => 'nullable|url|max:2048',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
        ], [], ['website_url' => 'website']);
        $data['website_url'] = ExternalUrl::clean($data['website_url'] ?? null);

        $organization->update($data);

        return redirect()->route('my-organization.profile', $organization)->with('success', 'Saved.');
    }

    /** The event must be listed under an organization this person is assigned to. */
    private function mine(Request $request, Event $event): Organization
    {
        $organization = $event->organizer_id === null ? null : $request->user()->managedOrganizations()->whereKey($event->organizer_id)->first();
        abort_if($organization === null || $event->community_group_id !== null || $event->status === 'draft', 404);

        return $organization;
    }

    private function mineOrganization(Request $request, Organization $organization): void
    {
        abort_unless($request->user()->managedOrganizations()->whereKey($organization->id)->exists(), 404);
    }

    /** True when one of the organization's feeds is trusted to publish without review. */
    private function publishesAtOnce(Organization $organization): bool
    {
        return $organization->sources()->where('active', true)->where('trust_level', 'auto_publish')->exists();
    }

    private function venues()
    {
        return Venue::orderBy('name')->get(['id', 'name', 'city']);
    }

    /** @param  array<int|string, mixed>  $fields */
    private function log(Request $request, Event $event, Organization $organization, string $action, array $fields): void
    {
        EventEditLog::create([
            'event_id' => $event->id,
            'user_id' => $request->user()->id,
            'organization_id' => $organization->id,
            'action' => $action,
            'changed_fields' => $fields === [] ? null : $fields,
        ]);
    }
}
