<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\User;
use App\Models\Venue;
use App\Support\Groups\EventHosts;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\Invitations;
use App\Support\Groups\PublicHosts;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The public page of a group event, who is named on public pages, and what the group page adds. */
class GroupPublicViewTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        // The gate is off, as it will be once the site opens, unless a test turns it on.
        config(['app.invite_only' => false, 'groups.enabled' => true]);
        foreach (['administrator', 'resident', 'editor'] as $role) {
            Role::findOrCreate($role);
        }
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active', 'city' => 'Victorville']);
        $this->owner = $this->person('Olive Owner', 'owner');
    }

    private function person(string $name, ?string $role = 'member'): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->assignRole('resident');
        Invitations::recordTerms($user);
        if ($role !== null) {
            $this->group->appoint($user, $role);
        }

        return $user;
    }

    /** @param  array<string, mixed>  $more */
    private function event(string $title = 'Ridge walk', array $more = [], int $days = 10): Event
    {
        return GroupEvents::save($this->group, $this->owner, [
            'title' => $title, 'date' => CarbonImmutable::now(GroupEvents::ZONE)->addDays($days)->toDateString(), 'start_time' => '09:00',
            'audience' => 'public', 'place' => 'Town park', 'address' => '12 Hidden Lane', 'join_url' => 'https://video.example.org/room',
            ...$more,
        ]);
    }

    private function path(Event $event, string $more = ''): string
    {
        return "/groups/walkers/events/{$event->uuid}{$more}";
    }

    private function going(Event $event, string $name, int $guests = 0): void
    {
        $event->responses()->create(['user_id' => $this->person($name)->id, 'answer' => 'going', 'guests' => array_fill(0, $guests, 'A friend')]);
    }

    public function test_a_visitor_sees_a_public_event_and_nobody_elses_details(): void
    {
        $event = $this->event();
        $this->going($event, 'Gina Going', 1);

        $response = $this->get($this->path($event))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('groups/events/public')
            ->where('event.title', 'Ridge walk')
            ->where('event.place', 'Town park')
            ->where('event.online', true)
            ->where('event.venue', null)
            ->where('event.going', 2)
            ->where('hosts', [])
            ->where('groupLinked', true)
            ->missing('event.address')
            ->missing('rsvp'));

        foreach (['12 Hidden Lane', 'video.example.org', 'Gina Going', 'Olive Owner', 'A friend'] as $never) {
            $response->assertDontSee($never, false);
        }
        $response->assertSee('property="og:title" content="Ridge walk', false);
    }

    public function test_an_account_that_is_no_member_gets_the_public_page_and_a_member_their_own_screen(): void
    {
        $event = $this->event();
        $outsider = $this->person('Nora New', null);

        $this->actingAs($outsider)->get($this->path($event))->assertInertia(fn (Assert $page) => $page->component('groups/events/public'));
        $this->actingAs($this->person('Mina Member'))->get($this->path($event))->assertInertia(fn (Assert $page) => $page
            ->component('groups/events/show')
            ->where('publicUrl', route('groups.events.show', ['walkers', $event->uuid, 'view' => 'public'])));
        $this->actingAs($this->owner)->get($this->path($event, '?view=public'))->assertInertia(fn (Assert $page) => $page
            ->component('groups/events/public')
            ->where('preview.shown', true));
    }

    public function test_only_public_events_of_a_group_that_is_not_hidden_have_a_page(): void
    {
        $private = $this->event('Planning night', ['audience' => 'group']);
        $draft = $this->event('Not yet', ['draft' => true]);
        $public = $this->event();

        $this->get($this->path($private))->assertNotFound();
        $this->get($this->path($draft))->assertNotFound();
        $this->get('/groups/walkers/events/'.fake()->uuid())->assertNotFound();

        $public->update(['status' => 'cancelled']);
        $this->get($this->path($public))->assertOk()->assertInertia(fn (Assert $page) => $page->where('event.cancelled', true)->where('calendarUrl', null));

        $public->update(['status' => 'scheduled']);
        $this->group->update(['visibility' => 'listed']);
        $this->get($this->path($public))->assertOk()->assertInertia(fn (Assert $page) => $page->where('groupLinked', true));

        $this->group->update(['visibility' => 'hidden']);
        $this->get($this->path($public))->assertNotFound();
        $this->get($this->path($public, '/public.ics'))->assertNotFound();
    }

    public function test_the_events_page_names_the_group_and_leaves_a_hidden_groups_events_out(): void
    {
        $event = $this->event();

        $this->get('/events')->assertInertia(fn (Assert $page) => $page
            ->has('events', 1)
            ->where('events.0.group.name', 'Walkers')
            ->where('events.0.group.url', '/groups/walkers')
            ->where('events.0.group.event_url', $this->path($event)));

        $this->group->update(['visibility' => 'hidden']);
        $this->get('/events')->assertInertia(fn (Assert $page) => $page->has('events', 0));
        $this->get("/events/{$event->uuid}/calendar.ics")->assertNotFound();
    }

    public function test_a_venue_record_shows_its_address_unless_the_location_is_kept_back(): void
    {
        $venue = Venue::create(['name' => 'Town park', 'slug' => 'town-park', 'address_line_1' => '5 Park Road', 'city' => 'Victorville', 'state' => 'CA']);
        $event = $this->event(more: ['venue_id' => $venue->id]);

        $this->get($this->path($event))->assertInertia(fn (Assert $page) => $page->where('event.venue.address', '5 Park Road, Victorville, CA'));

        $event->settings()->update(['hide_location' => true]);
        $this->get($this->path($event))->assertInertia(fn (Assert $page) => $page->where('event.venue', null))->assertDontSee('5 Park Road', false);
    }

    public function test_a_guest_list_kept_to_leaders_keeps_its_number_too(): void
    {
        $event = $this->event(more: ['guest_list' => 'leaders']);
        $this->going($event, 'Gina Going');

        $this->get($this->path($event))->assertInertia(fn (Assert $page) => $page->where('event.going', null));
    }

    public function test_a_host_is_named_only_after_agreeing_and_may_change_that(): void
    {
        $event = $this->event();
        $host = $this->person('Hana Host');
        EventHosts::ask($event, $this->owner, $host, 'host', false);
        $named = fn (array $names) => $this->get($this->path($event))->assertInertia(fn (Assert $page) => $page
            ->where('hosts', array_map(fn (string $name) => ['key' => PublicHosts::key($host), 'name' => $name, 'picture' => null, 'role' => null], $names)));

        $named([]);
        auth()->logout();
        $this->actingAs($host)->post($this->path($event, '/hosts/respond'), ['accept' => true])->assertRedirect();
        auth()->logout();
        $named(['Hana Host']);

        $this->actingAs($host)->put('/groups/walkers/naming', ['named' => false])->assertSessionHasNoErrors();
        auth()->logout();
        $named([]);
    }

    public function test_a_member_who_neither_leads_nor_hosts_has_no_naming_choice(): void
    {
        $member = $this->person('Mina Member');

        $this->actingAs($member)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->where('naming', null));
        $this->actingAs($member)->put('/groups/walkers/naming', ['named' => true])->assertForbidden();
    }

    public function test_a_leader_is_named_on_the_group_page_only_after_saying_yes(): void
    {
        $this->actingAs($this->owner)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->where('naming.answer', null));
        auth()->logout();
        $this->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->where('group.hosts', []));

        $this->actingAs($this->owner)->put('/groups/walkers/naming', ['named' => true])->assertRedirect();
        auth()->logout();
        $this->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page
            ->has('group.hosts', 1)
            ->where('group.hosts.0.name', 'Olive Owner'));
    }

    public function test_taking_ownership_names_the_new_owner_and_leaving_forgets_the_choice(): void
    {
        $next = $this->person('Nell Next');
        $this->group->update(['ownership_offered_to' => $next->id]);

        $this->actingAs($next)->post('/groups/walkers/ownership', ['accept' => true])->assertSessionHasNoErrors();
        $this->assertTrue($this->group->membershipFor($next)->named_publicly);

        $membership = $this->group->membershipFor($this->owner->fresh());
        $this->group->end($membership, 'left');
        $this->assertNull($membership->fresh()->named_publicly);
    }

    public function test_the_group_page_gives_past_events_what_to_expect_and_a_member_count(): void
    {
        $this->group->update(['who_for' => 'Anyone who can walk two miles', 'cost_note' => 'Free']);
        $this->event('Ridge walk');
        $past = $this->event('Old walk', days: 10);
        $past->update(['start_at' => now()->subDays(5), 'end_at' => now()->subDays(5)->addHour()]);

        $this->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page
            ->has('group.events', 1)
            ->where('group.pastEvents.0.title', 'Old walk')
            ->where('group.members', 1)
            ->where('group.about', ['who_for' => 'Anyone who can walk two miles', 'cost' => 'Free'])
            ->where('calendarUrl', route('groups.public-calendar', 'walkers')));

        $this->group->update(['show_member_count' => false]);
        $this->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->where('group.members', null));
    }

    public function test_the_calendar_files_hold_public_events_and_no_private_detail(): void
    {
        $event = $this->event();
        $this->event('Planning night', ['audience' => 'group']);

        foreach ([$this->path($event, '/public.ics'), '/groups/walkers/calendar.ics'] as $address) {
            $body = $this->get($address)->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->getContent();
            $body = str_replace("\r\n ", '', $body);
            $this->assertStringContainsString('SUMMARY:Ridge walk', $body);
            foreach (['Planning night', 'Hidden Lane', 'video.example.org', 'Olive'] as $never) {
                $this->assertStringNotContainsString($never, $body);
            }
        }

        $this->group->update(['visibility' => 'listed']);
        $this->get('/groups/walkers/calendar.ics')->assertNotFound();
    }

    public function test_behind_the_gate_visitors_sign_in_and_no_subscription_is_offered(): void
    {
        $event = $this->event();
        config(['app.invite_only' => true]);

        $this->get($this->path($event))->assertRedirect('/login');
        $this->get('/groups/walkers/calendar.ics')->assertRedirect('/login');

        $outsider = $this->person('Nora New', null);
        $this->actingAs($outsider)->get($this->path($event))->assertOk();
        $this->actingAs($outsider)->get($this->path($event, '/public.ics'))->assertOk();
        $this->actingAs($outsider)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->where('calendarUrl', null));
    }

    public function test_search_engines_are_given_what_the_public_page_shows_and_no_more(): void
    {
        $event = $this->event('Walk </script><b>');

        $html = $this->get($this->path($event))->assertOk()->getContent();
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $found);
        $record = json_decode($found[1] ?? '', true);

        $this->assertSame(['Event', 'Walk </script><b>', 'https://schema.org/EventScheduled'], [$record['@type'], $record['name'], $record['eventStatus']]);
        $this->assertSame('https://schema.org/MixedEventAttendanceMode', $record['eventAttendanceMode']);
        $this->assertSame('Walkers', $record['organizer']['name']);
        $this->assertStringNotContainsString('Hidden Lane', $found[1]);
        $this->assertStringNotContainsString('video.example.org', $found[1]);

        $this->get('/groups/walkers')->assertSee('"@type":"Organization"', false);
        $this->group->update(['visibility' => 'listed']);
        $this->get('/groups/walkers')->assertDontSee('application/ld+json', false);
    }

    public function test_a_hybrid_event_tells_a_visitor_how_many_take_part_online_and_a_plain_one_does_not(): void
    {
        $event = GroupEvents::save($this->group, $this->owner, [
            'title' => 'Talk', 'date' => CarbonImmutable::now(GroupEvents::ZONE)->addDays(10)->toDateString(), 'start_time' => '09:00', 'audience' => 'public',
            'place' => 'Town park', 'join_url' => 'https://video.example.org/room', 'online_option' => true, 'capacity' => 5, 'online_capacity' => 5,
        ]);
        $event->responses()->create(['user_id' => $this->person('Rita Room')->id, 'answer' => 'going', 'mode' => 'in_person']);
        foreach (['Oscar Online', 'Olga Online'] as $name) {
            $event->responses()->create(['user_id' => $this->person($name)->id, 'answer' => 'going', 'mode' => 'online']);
        }

        $this->get($this->path($event))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('event.going', 1)->where('event.goingOnline', 2));

        $plain = $this->event();
        $this->going($plain, 'Gina Going');
        $this->get($this->path($plain))->assertOk()->assertInertia(fn (Assert $page) => $page->where('event.goingOnline', null));
    }
}
