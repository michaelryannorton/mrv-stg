<?php

namespace Tests\Feature\Organizations;

use App\Models\Event;
use App\Models\EventEditLog;
use App\Models\Organization;
use App\Models\OrganizationAssignment;
use App\Models\Source;
use App\Models\User;
use App\Models\Venue;
use App\Notifications\UserInvitation;
use App\Services\Ingestion\EventIngestor;
use App\Support\Account\AccountRemoval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Roles-work phase 3: an organization's manager reaches the events and profile of the organizations assigned to them and nothing else. */
class OrganizationManagerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => false]);
    }

    private function organization(string $name = 'Desert Arts'): Organization
    {
        return Organization::create(['name' => $name, 'slug' => str($name)->slug()->toString()]);
    }

    private function feed(Organization $organization, string $trust = 'review', bool $active = true): Source
    {
        return Source::create([
            'name' => "{$organization->name} feed", 'source_type' => 'ics', 'collector_type' => 'ics', 'feed_url' => 'https://example.test/'.$organization->slug,
            'access_scope' => 'public', 'active' => $active, 'trust_level' => $trust, 'organization_id' => $organization->id,
        ]);
    }

    /** An event as the feed delivers it, created by the ingestor so its links and records are the real ones. */
    private function fed(Source $source, array $item = []): Event
    {
        app(EventIngestor::class)->ingest($source, [$this->item($item)]);

        return Event::withoutGlobalScopes()->whereHas('eventSources', fn ($q) => $q->where('external_id', $item['external_id'] ?? 'a'))->latest('id')->firstOrFail();
    }

    private function item(array $overrides = []): array
    {
        return [
            'external_id' => 'a', 'title' => 'Open mic', 'description' => 'Bring a song.', 'start_at' => now()->addDays(3)->setTime(18, 0),
            'end_at' => now()->addDays(3)->setTime(20, 0), 'all_day' => false, 'location' => 'The Hall', 'url' => 'https://example.org/open-mic',
            'timezone' => 'America/Los_Angeles', 'raw' => '{"a":1}', ...$overrides,
        ];
    }

    private function manager(Organization ...$organizations): User
    {
        $user = User::factory()->create()->assignRole('organization_manager');
        foreach ($organizations as $organization) {
            OrganizationAssignment::create(['organization_id' => $organization->id, 'user_id' => $user->id, 'status' => 'active', 'started_at' => now()]);
        }

        return $user;
    }

    private function person(string $role): User
    {
        return User::factory()->create()->assignRole($role);
    }

    /** @return array<string, mixed> */
    private function form(Event $event, array $changes = []): array
    {
        return array_replace([
            'title' => $event->title,
            'description' => $event->description,
            'start_at' => $event->start_at->setTimezone($event->timezone)->format('Y-m-d\TH:i'),
            'end_at' => $event->end_at?->setTimezone($event->timezone)->format('Y-m-d\TH:i'),
            'timezone' => $event->timezone,
            'location_name_override' => $event->location_name_override,
            'canonical_url' => $event->canonical_url,
        ], $changes);
    }

    public function test_the_permission_is_held_by_the_role_and_administrators_only(): void
    {
        $this->assertTrue($this->manager()->can('organization-events.edit'));
        $this->assertTrue($this->person('administrator')->can('organization-events.edit'));
        foreach (['editor', 'curator', 'artist', 'market_manager', 'resident'] as $role) {
            $this->assertFalse($this->person($role)->can('organization-events.edit'), $role);
        }
    }

    public function test_the_role_alone_reaches_no_existing_screen(): void
    {
        $user = $this->manager($this->organization());

        foreach (['/admin/events', '/admin/users', '/manage/markets', '/content/pages', '/curate', '/my-markets', '/my-artist-page'] as $address) {
            $this->actingAs($user)->get($address)->assertForbidden();
        }
    }

    public function test_a_manager_changes_an_event_and_visitors_see_it_at_once(): void
    {
        $organization = $this->organization();
        $event = $this->fed($this->feed($organization, 'auto_publish'));
        $user = $this->manager($organization);

        $this->actingAs($user)->put(route('my-organization.events.update', $event), $this->form($event, ['title' => 'Open mic night', 'description' => 'Bring a song or a story.']))
            ->assertRedirect(route('my-organization.events.edit', $event))->assertSessionHas('success', 'Saved. Visitors see it now.');

        $event->refresh();
        $this->assertSame('Open mic night', $event->title);
        $this->assertEqualsCanonicalizing(['title', 'description'], $event->overridden_fields);
        $log = EventEditLog::sole();
        $this->assertSame(['edited', $user->id, $organization->id, $event->id], [$log->action, $log->user_id, $log->organization_id, $log->event_id]);
        $this->assertEqualsCanonicalizing(['title', 'description'], $log->changed_fields);
        $this->assertTrue(Event::published()->whereKey($event->id)->where('title', 'Open mic night')->exists());
    }

    public function test_an_event_waiting_for_review_stays_waiting_when_the_manager_saves_it(): void
    {
        $organization = $this->organization();
        $event = $this->fed($this->feed($organization));

        $this->actingAs($this->manager($organization))->put(route('my-organization.events.update', $event), $this->form($event, ['title' => 'Open mic night']))
            ->assertSessionHas('success', 'Saved. It is not on the calendar yet; an administrator has to review it first.');

        $this->assertSame('pending_review', $event->fresh()->editorial_status);
    }

    public function test_nothing_but_the_allowed_fields_is_read_whatever_is_sent(): void
    {
        $organization = $this->organization();
        $other = $this->organization('Other');
        $event = $this->fed($this->feed($organization, 'auto_publish'));
        $slug = $event->slug;

        $this->actingAs($this->manager($organization))->put(route('my-organization.events.update', $event), $this->form($event, [
            'organizer_id' => $other->id, 'editorial_status' => 'rejected', 'status' => 'cancelled', 'slug' => 'taken', 'access_scope' => 'members',
            'overridden_fields' => [], 'stale_fields' => ['title'], 'category_ids' => [1], 'tag_ids' => [1], 'audience_ids' => [1], 'community_group_id' => 5,
            'created_by_user_id' => 1, 'published_at' => '2020-01-01',
        ]))->assertSessionHasNoErrors();

        $event->refresh();
        $this->assertSame($organization->id, $event->organizer_id);
        $this->assertSame(['published', 'scheduled', $slug], [$event->editorial_status, $event->status, $event->slug]);
        $this->assertNull($event->community_group_id);
        $this->assertNull($event->stale_fields);
        $this->assertNull($event->created_by_user_id);
        $this->assertNotSame('members', $event->access_scope);
        $this->assertSame(0, $event->categories()->count() + $event->tags()->count() + $event->audiences()->count());
        $this->assertSame(0, EventEditLog::count());
    }

    public function test_a_save_that_changes_nothing_is_not_logged_or_locked(): void
    {
        $organization = $this->organization();
        $event = $this->fed($this->feed($organization, 'auto_publish'));

        $this->actingAs($this->manager($organization))->put(route('my-organization.events.update', $event), $this->form($event))
            ->assertSessionHas('success', 'Nothing was different, so nothing changed.');

        $this->assertSame(0, EventEditLog::count());
        $this->assertEmpty($event->fresh()->overridden_fields);
    }

    public function test_the_checks_are_the_same_as_the_editors(): void
    {
        $organization = $this->organization();
        $event = $this->fed($this->feed($organization, 'auto_publish'));

        $this->actingAs($this->manager($organization))->put(route('my-organization.events.update', $event), $this->form($event, [
            'title' => '', 'canonical_url' => 'javascript:alert(1)', 'end_at' => '2000-01-01T10:00', 'venue_id' => 999999,
        ]))->assertSessionHasErrors(['title', 'canonical_url', 'end_at', 'venue_id']);
        $this->assertSame('Open mic', $event->fresh()->title);
    }

    public function test_the_feed_keeps_the_managers_value_and_the_disagreement_is_flagged_until_it_is_dealt_with(): void
    {
        $organization = $this->organization();
        $source = $this->feed($organization, 'auto_publish');
        $event = $this->fed($source);
        $user = $this->manager($organization);
        $this->actingAs($user)->put(route('my-organization.events.update', $event), $this->form($event, ['title' => 'Open mic night']));

        app(EventIngestor::class)->ingest($source, [$this->item(['title' => 'Open mic, new name', 'raw' => '{"a":2}'])]);

        $event->refresh();
        $this->assertSame('Open mic night', $event->title);
        $this->assertSame(['title'], $event->stale_fields);
        $this->get(route('my-organization.index'))->assertInertia(fn (Assert $page) => $page
            ->where('organizations.0.events.0.differs', true));
        $this->get(route('my-organization.events.edit', $event))->assertInertia(fn (Assert $page) => $page
            ->where('sourceValues.title', 'Open mic, new name')->where('event.stale_fields', ['title']));

        $this->post(route('my-organization.events.feed-value', $event), ['field' => 'title'])->assertSessionHas('success');
        $event->refresh();
        $this->assertSame('Open mic, new name', $event->title);
        $this->assertNotContains('title', $event->overridden_fields ?? []);
        $this->assertNull($event->stale_fields ?: null);
        $this->assertSame('used_feed_value', EventEditLog::latest('id')->first()->action);
    }

    public function test_a_save_by_the_manager_does_not_clear_the_flag_but_an_administrators_full_save_does(): void
    {
        $organization = $this->organization();
        $source = $this->feed($organization, 'auto_publish');
        $event = $this->fed($source);
        $user = $this->manager($organization);
        $this->actingAs($user)->put(route('my-organization.events.update', $event), $this->form($event, ['title' => 'Open mic night']));
        app(EventIngestor::class)->ingest($source, [$this->item(['title' => 'Open mic, new name', 'raw' => '{"a":2}'])]);

        $this->put(route('my-organization.events.update', $event), $this->form($event->fresh(), ['description' => 'Changed again']));
        $this->assertSame(['title'], $event->fresh()->stale_fields);

        $this->actingAs($this->person('administrator'))->put(route('admin.events.update', $event), [
            ...$this->form($event->fresh()), 'organizer_id' => $organization->id,
        ])->assertSessionHasNoErrors();
        $this->assertNull($event->fresh()->stale_fields);
    }

    public function test_an_event_of_another_organization_is_refused_in_every_way(): void
    {
        $mine = $this->organization();
        $other = $this->organization('Other');
        $theirs = $this->fed($this->feed($other, 'auto_publish'));
        $this->actingAs($this->manager($mine));

        $this->get(route('my-organization.events.edit', $theirs))->assertNotFound();
        $this->put(route('my-organization.events.update', $theirs), $this->form($theirs, ['title' => 'Taken']))->assertNotFound();
        $this->post(route('my-organization.events.withdraw', $theirs))->assertNotFound();
        $this->post(route('my-organization.events.restore', $theirs))->assertNotFound();
        $this->post(route('my-organization.events.feed-value', $theirs), ['field' => 'title'])->assertNotFound();
        $this->get(route('my-organization.events.create', $other))->assertNotFound();
        $this->post(route('my-organization.events.store', $other), $this->form($theirs))->assertNotFound();
        $this->get(route('my-organization.profile', $other))->assertNotFound();
        $this->put(route('my-organization.profile.update', $other), ['description' => 'Taken'])->assertNotFound();

        $this->assertSame('Open mic', $theirs->fresh()->title);
        $this->assertSame('published', $theirs->fresh()->editorial_status);
        $this->assertNull($other->fresh()->description);
        $this->assertSame(0, EventEditLog::count());
    }

    public function test_an_event_with_no_organizer_a_group_event_and_a_draft_are_not_reachable(): void
    {
        $organization = $this->organization();
        $source = $this->feed($organization, 'auto_publish');
        $event = $this->fed($source);
        $user = $this->manager($organization);

        $event->update(['status' => 'draft']);
        $this->actingAs($user)->get(route('my-organization.events.edit', $event))->assertNotFound();
        $event->update(['status' => 'scheduled', 'organizer_id' => null]);
        $this->get(route('my-organization.events.edit', $event))->assertNotFound();
        $this->get(route('my-organization.index'))->assertInertia(fn (Assert $page) => $page->where('organizations.0.events', []));
    }

    public function test_withdrawing_takes_it_off_the_calendar_and_the_feed_leaves_it_there_and_putting_it_back_restores_it(): void
    {
        $organization = $this->organization();
        $source = $this->feed($organization, 'auto_publish');
        $event = $this->fed($source);
        $user = $this->manager($organization);

        $this->actingAs($user)->post(route('my-organization.events.withdraw', $event))->assertRedirect(route('my-organization.index'));
        $this->assertSame('rejected', $event->fresh()->editorial_status);
        $this->assertFalse(Event::published()->whereKey($event->id)->exists());
        $this->get(route('my-organization.index'))->assertInertia(fn (Assert $page) => $page->where('organizations.0.events.0.state', 'withdrawn'));

        app(EventIngestor::class)->ingest($source, [$this->item(['raw' => '{"a":3}', 'description' => 'New words'])]);
        $this->assertSame('rejected', $event->fresh()->editorial_status);

        $this->post(route('my-organization.events.restore', $event))->assertSessionHas('success', 'It is back on the calendar.');
        $this->assertSame('published', $event->fresh()->editorial_status);
        $this->assertSame(['withdrew', 'put_back'], EventEditLog::orderBy('id')->pluck('action')->all());
    }

    public function test_a_listing_that_was_waiting_goes_back_to_waiting(): void
    {
        $organization = $this->organization();
        $event = $this->fed($this->feed($organization));
        $this->actingAs($this->manager($organization));

        $this->post(route('my-organization.events.withdraw', $event));
        $this->post(route('my-organization.events.restore', $event))->assertSessionHas('success', 'It is back in the review queue.');

        $this->assertSame('pending_review', $event->fresh()->editorial_status);
    }

    public function test_an_administrators_rejection_cannot_be_put_back_by_the_manager_and_withdrawing_twice_is_refused(): void
    {
        $organization = $this->organization();
        $event = $this->fed($this->feed($organization));
        $event->update(['editorial_status' => 'rejected']);
        $this->actingAs($this->manager($organization));

        $this->post(route('my-organization.events.restore', $event))->assertStatus(422);
        $this->post(route('my-organization.events.withdraw', $event))->assertStatus(422);
        $this->get(route('my-organization.index'))->assertInertia(fn (Assert $page) => $page->where('organizations.0.events.0.state', 'not_accepted'));
        $this->assertSame('rejected', $event->fresh()->editorial_status);
        $this->assertSame(0, EventEditLog::count());
    }

    public function test_an_event_added_by_hand_is_published_only_when_a_trusted_active_feed_exists(): void
    {
        $trusted = $this->organization('Trusted');
        $this->feed($trusted, 'auto_publish');
        $plain = $this->organization('Plain');
        $this->feed($plain, 'review');
        $off = $this->organization('Off');
        $this->feed($off, 'auto_publish', active: false);
        $none = $this->organization('None');
        $user = $this->manager($trusted, $plain, $off, $none);
        $this->actingAs($user);
        $venue = Venue::create(['name' => 'The Hall', 'slug' => 'the-hall']);
        $payload = ['title' => 'Bake sale', 'start_at' => now()->addDays(5)->format('Y-m-d\T10:00'), 'timezone' => 'America/Los_Angeles', 'venue_id' => $venue->id, 'is_free' => true];

        foreach ([[$trusted, 'published'], [$plain, 'pending_review'], [$off, 'pending_review'], [$none, 'pending_review']] as [$organization, $expected]) {
            $this->post(route('my-organization.events.store', $organization), $payload)->assertSessionHasNoErrors()->assertRedirect(route('my-organization.index'));
            $event = Event::where('organizer_id', $organization->id)->sole();
            $this->assertSame($expected, $event->editorial_status, $organization->name);
            $this->assertSame([$user->id, 'scheduled'], [$event->created_by_user_id, $event->status]);
            $this->assertSame($expected === 'published', $event->published_at !== null);
            $this->assertSame('created', EventEditLog::where('event_id', $event->id)->sole()->action);
        }
    }

    public function test_an_event_added_by_hand_reads_only_the_allowed_fields(): void
    {
        $organization = $this->organization();
        $other = $this->organization('Other');
        $this->actingAs($this->manager($organization))->post(route('my-organization.events.store', $organization), [
            'title' => 'Bake sale', 'start_at' => now()->addDays(5)->format('Y-m-d\T10:00'), 'timezone' => 'America/Los_Angeles',
            'organizer_id' => $other->id, 'editorial_status' => 'published', 'status' => 'cancelled', 'slug' => 'x', 'category_ids' => [1],
        ])->assertSessionHasNoErrors();

        $event = Event::sole();
        $this->assertSame([$organization->id, 'pending_review', 'scheduled'], [$event->organizer_id, $event->editorial_status, $event->status]);
        $this->assertNotSame('x', $event->slug);
        $this->assertSame(0, $event->categories()->count());
        $this->actingAs($this->manager($organization))->post(route('my-organization.events.store', $organization), ['title' => ''])->assertSessionHasErrors(['title', 'start_at', 'timezone']);
    }

    public function test_the_profile_changes_four_fields_and_nothing_else(): void
    {
        $organization = $this->organization();
        $organization->update(['verification_status' => 'verified']);
        $this->actingAs($this->manager($organization))->put(route('my-organization.profile.update', $organization), [
            'description' => 'We make art.', 'website_url' => 'https://example.org/', 'phone' => '760-555-0100', 'email' => 'hello@example.org',
            'name' => 'Renamed', 'slug' => 'renamed', 'verification_status' => 'unverified', 'city' => 'Elsewhere',
        ])->assertSessionHasNoErrors();

        $organization->refresh();
        $this->assertSame(['We make art.', 'https://example.org/', '760-555-0100', 'hello@example.org'], [$organization->description, $organization->website_url, $organization->phone, $organization->email]);
        $this->assertSame(['Desert Arts', 'desert-arts', 'verified', null], [$organization->name, $organization->slug, $organization->verification_status, $organization->city]);

        $this->put(route('my-organization.profile.update', $organization), ['website_url' => 'javascript:alert(1)', 'email' => 'not an email'])
            ->assertSessionHasErrors(['website_url', 'email']);
    }

    public function test_the_role_with_no_assignment_sees_nothing_and_an_assignment_without_the_role_reaches_nothing(): void
    {
        $organization = $this->organization();
        $event = $this->fed($this->feed($organization, 'auto_publish'));

        $this->actingAs($this->manager())->get(route('my-organization.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('organization-manager/index')->where('organizations', []));
        $this->get(route('my-organization.events.edit', $event))->assertNotFound();

        $user = $this->manager($organization);
        $this->actingAs($user)->get(route('my-organization.events.edit', $event))->assertOk();
        $user->removeRole('organization_manager');
        $this->get(route('my-organization.events.edit', $event))->assertForbidden();
        $this->assertSame(0, $user->fresh()->managedOrganizations()->count());

        $ended = $this->manager($organization);
        OrganizationAssignment::where('user_id', $ended->id)->update(['status' => 'ended', 'ended_at' => now()]);
        $this->actingAs($ended)->get(route('my-organization.events.edit', $event))->assertNotFound();
    }

    public function test_one_manager_of_two_organizations_and_two_managers_of_one(): void
    {
        $a = $this->organization('Alpha');
        $b = $this->organization('Beta');
        $first = $this->fed($this->feed($a, 'auto_publish'), ['external_id' => 'a', 'title' => 'Alpha night']);
        $second = $this->fed($this->feed($b, 'auto_publish'), ['external_id' => 'b', 'title' => 'Beta night']);
        $both = $this->manager($a, $b);
        $one = $this->manager($a);

        $this->actingAs($both)->get(route('my-organization.index'))->assertInertia(fn (Assert $page) => $page
            ->has('organizations', 2)->where('organizations.0.name', 'Alpha')->where('organizations.1.events.0.title', 'Beta night'));
        $this->actingAs($both)->put(route('my-organization.events.update', $second), $this->form($second, ['title' => 'Beta evening']))->assertSessionHasNoErrors();
        $this->actingAs($one)->get(route('my-organization.events.edit', $second))->assertNotFound();
        $this->actingAs($one)->put(route('my-organization.events.update', $first), $this->form($first, ['title' => 'Alpha evening']))->assertSessionHasNoErrors();
        $this->actingAs($both)->get(route('my-organization.events.edit', $first))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('event.title', 'Alpha evening')->where('log.0.by', $one->name));
    }

    public function test_an_unticked_free_box_leaves_an_unknown_free_setting_unknown(): void
    {
        $organization = $this->organization();
        $event = $this->fed($this->feed($organization));
        $event->update(['is_free' => null]);
        $manager = $this->manager($organization);

        // The form always sends the box; unticked on an unknown setting says nothing.
        $this->actingAs($manager)->put(route('my-organization.events.update', $event), $this->form($event, ['title' => 'Open mic night', 'short_description' => 'Songs', 'is_free' => false]));
        $this->assertNull($event->fresh()->is_free);

        $this->get(route('my-organization.events.edit', $event))->assertInertia(fn (Assert $page) => $page->where('log.0.fields', ['Title', 'Short description']));

        $this->put(route('my-organization.events.update', $event), $this->form($event->fresh(), ['is_free' => true]));
        $this->assertTrue($event->fresh()->is_free);

        $this->put(route('my-organization.events.update', $event), $this->form($event->fresh(), ['is_free' => false]));
        $this->assertFalse($event->fresh()->is_free);
    }

    public function test_the_administrators_editor_also_leaves_an_unknown_free_setting_unknown(): void
    {
        $organization = $this->organization();
        $event = $this->fed($this->feed($organization));
        $event->update(['is_free' => null]);

        $this->actingAs($this->person('administrator'))->put(route('admin.events.update', $event), [...$this->form($event, ['title' => 'Open mic night']), 'is_free' => false])->assertSessionHasNoErrors();

        $this->assertSame('Open mic night', $event->fresh()->title);
        $this->assertNull($event->fresh()->is_free);
    }

    public function test_messages_name_the_field_as_the_form_does(): void
    {
        $organization = $this->organization();
        $event = $this->fed($this->feed($organization));

        $this->actingAs($this->manager($organization))->put(route('my-organization.events.update', $event), $this->form($event, [
            'title' => '', 'end_at' => now()->subYear()->format('Y-m-d\TH:i'), 'canonical_url' => 'not a url',
        ]))->assertSessionHasErrors([
            'title' => 'The title field is required.',
            'end_at' => 'The end time field must be a date after or equal to start time.',
            'canonical_url' => 'The event link field must be a valid URL.',
        ]);
    }

    public function test_the_list_names_each_events_state_and_whether_it_came_from_a_feed(): void
    {
        $organization = $this->organization();
        $this->fed($this->feed($organization), ['title' => 'Waiting']);
        $this->actingAs($this->manager($organization))->post(route('my-organization.events.store', $organization), [
            'title' => 'By hand', 'start_at' => now()->addDays(9)->format('Y-m-d\T10:00'), 'timezone' => 'America/Los_Angeles',
        ]);

        $this->get(route('my-organization.index'))->assertInertia(function (Assert $page) {
            $rows = collect($page->toArray()['props']['organizations'][0]['events'])->keyBy('title');
            $this->assertSame(['waiting', true], [$rows['Waiting']['state'], $rows['Waiting']['fed']]);
            $this->assertSame(['waiting', false], [$rows['By hand']['state'], $rows['By hand']['fed']]);
        });
    }

    public function test_the_administrator_sees_the_log_and_the_queue_flag_and_the_editor_still_saves_as_before(): void
    {
        $organization = $this->organization();
        $event = $this->fed($this->feed($organization));
        $this->actingAs($this->manager($organization))->put(route('my-organization.events.update', $event), $this->form($event, ['title' => 'Open mic night']));
        $admin = $this->person('administrator');

        $this->actingAs($admin)->get(route('admin.events.edit', $event))->assertInertia(fn (Assert $page) => $page
            ->where('edit_log.0.action', 'edited')->where('edit_log.0.organization', 'Desert Arts')->where('edit_log.0.fields', ['Title']));
        $this->get('/admin/events')->assertInertia(fn (Assert $page) => $page->where('rows.0.by_manager', true));

        $this->put(route('admin.events.update', $event), [...$this->form($event->fresh(), ['title' => 'Admin title']), 'organizer_id' => $organization->id])->assertSessionHasNoErrors();
        $this->assertSame('Admin title', $event->fresh()->title);
        $this->assertContains('title', $event->fresh()->overridden_fields);
        $this->assertSame(1, EventEditLog::count());
    }

    public function test_the_dashboard_card_counts_upcoming_waiting_and_differing(): void
    {
        $organization = $this->organization();
        $source = $this->feed($organization);
        $this->fed($source);
        $differing = $this->fed($source, ['external_id' => 'b', 'title' => 'Second']);
        $differing->update(['stale_fields' => ['title']]);
        $user = $this->manager($organization);

        $this->actingAs($user)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('organizations.0.name', 'Desert Arts')->where('organizations.0.upcoming', 2)->where('organizations.0.waiting', 2)->where('organizations.0.differs', 1));
        $this->get(route('my-organization.events.edit', $differing))->assertInertia(fn (Assert $page) => $page->where('screen_help', '/manual#help-organization-manager'));
        $this->get('/manual')->assertSee('For organization managers');
        $this->actingAs($this->person('editor'))->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('organizations', null));
    }

    public function test_an_administrator_invites_an_organization_manager_with_organizations_and_the_email_says_so(): void
    {
        Notification::fake();
        $a = $this->organization('Alpha');
        $b = $this->organization('Beta');
        $this->actingAs($this->person('administrator'));

        $this->post(route('admin.users.store'), ['name' => 'Pat', 'email' => 'pat@example.test', 'roles' => ['organization_manager']])->assertSessionHasErrors('organization_ids');
        $this->assertDatabaseMissing('users', ['email' => 'pat@example.test']);

        $this->post(route('admin.users.store'), ['name' => 'Pat', 'email' => 'pat@example.test', 'roles' => ['organization_manager'], 'organization_ids' => [$a->id, $b->id]])
            ->assertSessionHasNoErrors();

        $user = User::where('email', 'pat@example.test')->firstOrFail();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $user->managedOrganizations()->pluck('organizations.id')->all());
        Notification::assertSentTo($user, UserInvitation::class, fn (UserInvitation $mail) => str_contains(implode(' ', $mail->toMail($user)->introLines), 'listings on Mojave River Valley'));

        $this->post(route('admin.users.store'), ['name' => 'Lee', 'email' => 'lee@example.test', 'roles' => ['editor'], 'organization_ids' => [$a->id]])->assertSessionHasNoErrors();
        $this->assertSame(0, OrganizationAssignment::where('user_id', User::where('email', 'lee@example.test')->value('id'))->count());
    }

    public function test_the_users_screen_adds_and_ends_organizations_and_unticking_the_role_ends_them_all(): void
    {
        $a = $this->organization('Alpha');
        $b = $this->organization('Beta');
        $user = $this->manager($a);
        $this->actingAs($this->person('administrator'));

        $this->get(route('admin.users.edit', $user))->assertInertia(fn (Assert $page) => $page
            ->where('organizations', fn ($rows) => collect($rows)->pluck('organization_id')->all() === [$a->id])
            ->where('available_organizations', fn ($rows) => collect($rows)->pluck('id')->all() === [$b->id]));

        $this->post(route('admin.users.organizations.store', $user), ['organization_id' => $b->id])->assertSessionHas('success');
        $this->delete(route('admin.users.organizations.destroy', [$user, $a]))->assertSessionHas('success');
        $this->assertSame([$b->id], $user->managedOrganizations()->pluck('organizations.id')->all());
        $this->post(route('admin.users.organizations.store', $user), ['organization_id' => $a->id])->assertSessionHas('success');
        $this->assertSame(1, OrganizationAssignment::where('user_id', $user->id)->where('organization_id', $a->id)->count());

        $this->get(route('admin.users.index'))->assertInertia(fn (Assert $page) => $page
            ->where('users', fn ($rows) => collect($rows)->firstWhere('id', $user->id)['organizations'] == ['Alpha', 'Beta']));

        $this->put(route('admin.users.update', $user), ['roles' => ['market_manager']])->assertSessionHasNoErrors();
        $this->assertSame(0, OrganizationAssignment::where('user_id', $user->id)->active()->count());
        $this->assertSame(2, OrganizationAssignment::where('user_id', $user->id)->where('status', 'ended')->count());
    }

    public function test_only_administrators_assign_organizations_and_only_to_organization_managers(): void
    {
        $organization = $this->organization();
        $manager = $this->manager();

        foreach (['editor', 'organization_manager', 'market_manager'] as $role) {
            $this->actingAs($this->person($role))->post(route('admin.users.organizations.store', $manager), ['organization_id' => $organization->id])->assertForbidden();
        }

        $this->actingAs($this->person('administrator'));
        $this->post(route('admin.users.organizations.store', $this->person('editor')), ['organization_id' => $organization->id])->assertStatus(422);
        $this->post(route('admin.users.organizations.store', $this->person('administrator')), ['organization_id' => $organization->id])->assertNotFound();
        $this->post(route('admin.users.organizations.store', $manager), ['organization_id' => 999999])->assertSessionHasErrors('organization_id');
        $this->assertSame(0, OrganizationAssignment::count());
    }

    public function test_removing_the_account_removes_its_assignments_and_keeps_the_log_without_a_name(): void
    {
        $organization = $this->organization();
        $event = $this->fed($this->feed($organization, 'auto_publish'));
        $user = $this->manager($organization);
        $this->actingAs($user)->put(route('my-organization.events.update', $event), $this->form($event, ['title' => 'Open mic night']));

        app(AccountRemoval::class)->remove($user);

        $this->assertSame(0, OrganizationAssignment::count());
        $this->assertNotNull(Organization::find($organization->id));
        $this->assertNull(EventEditLog::sole()->user_id);
    }

    public function test_the_migration_is_safe_to_run_twice_and_reverses_without_removing_the_older_role(): void
    {
        $migration = require database_path('migrations/2026_12_15_000003_add_organization_manager_assignments_and_event_edit_log.php');

        $migration->up();
        $this->assertSame(1, Role::where('name', 'organization_manager')->count());
        $this->assertSame(1, Permission::where('name', 'organization-events.edit')->count());
        $this->assertSame(2, Role::whereIn('name', ['administrator', 'organization_manager'])->get()->filter(fn ($role) => $role->hasPermissionTo('organization-events.edit'))->count());

        $migration->down();
        $this->assertFalse(Schema::hasTable('organization_assignments'));
        $this->assertFalse(Schema::hasTable('event_edit_log'));
        $this->assertSame(0, Permission::where('name', 'organization-events.edit')->count());
        $this->assertSame(1, Role::where('name', 'organization_manager')->count());
    }
}
