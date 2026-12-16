<?php

namespace Tests\Feature\Groups;

use App\Models\Category;
use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\User;
use App\Models\Venue;
use App\Services\Places\Geocoder;
use App\Support\Groups\EventHosts;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\Invitations;
use App\Support\Groups\PublicHosts;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Search, the short address, the sitemap, share links, host pages, access details of places and map points. */
class GroupDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => false, 'groups.enabled' => true]);
        foreach (['administrator', 'resident', 'editor'] as $role) {
            Role::findOrCreate($role);
        }
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active', 'city' => 'Victorville', 'visibility' => 'public', 'summary' => 'We walk by the river.']);
        $this->owner = $this->person('Olive Owner', 'owner');
    }

    private function person(string $name, ?string $role = 'member', ?CommunityGroup $group = null): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->assignRole('resident');
        Invitations::recordTerms($user);
        if ($role !== null) {
            ($group ?? $this->group)->appoint($user, $role);
        }

        return $user;
    }

    private function event(string $title, string $audience = 'public', array $more = [], ?CommunityGroup $group = null): Event
    {
        return GroupEvents::save($group ?? $this->group, $this->owner, [
            'title' => $title, 'date' => CarbonImmutable::now(GroupEvents::ZONE)->addDays(10)->toDateString(), 'start_time' => '09:00',
            'audience' => $audience, 'place' => 'Town park', ...$more,
        ]);
    }

    public function test_the_directory_is_searched_by_what_it_shows(): void
    {
        $hiking = Category::create(['name' => 'Hiking', 'slug' => 'hiking']);
        $this->group->categories()->attach($hiking);
        CommunityGroup::create(['name' => 'Quilters', 'slug' => 'quilters', 'status' => 'active', 'visibility' => 'listed', 'summary' => 'We quilt on Tuesdays.', 'city' => 'Hesperia']);
        CommunityGroup::create(['name' => 'Secret Club', 'slug' => 'secret', 'status' => 'active', 'visibility' => 'hidden', 'summary' => 'We walk quietly.']);

        $names = fn (array $query) => collect($this->get('/groups?'.http_build_query($query))->assertOk()->original->getData()['page']['props']['directory'])->pluck('name')->all();

        $this->assertSame(['Quilters', 'Walkers'], $names([]));
        $this->assertSame(['Walkers'], $names(['q' => 'walk']), 'name, summary; a hidden group never');
        $this->assertSame(['Quilters'], $names(['q' => 'hesperia']), 'the town');
        $this->assertSame(['Walkers'], $names(['q' => 'hiking']), 'the topic of a public group');
        $this->assertSame(['Walkers'], $names(['topic' => 'Hiking']));
        $this->assertSame([], $names(['q' => '%']), 'a wildcard is only a character');
        $this->assertSame([], $names(['q' => 'walk', 'topic' => 'Gardening']));

        $this->get('/groups?q=walk')->assertInertia(fn (Assert $page) => $page->where('search.q', 'walk')->where('topics', ['Hiking']));
    }

    public function test_a_listed_group_is_not_found_by_a_topic_it_does_not_show(): void
    {
        $listed = CommunityGroup::create(['name' => 'Quilters', 'slug' => 'quilters', 'status' => 'active', 'visibility' => 'listed']);
        $listed->categories()->attach(Category::create(['name' => 'Crafts', 'slug' => 'crafts']));

        $this->get('/groups?q=crafts')->assertInertia(fn (Assert $page) => $page->has('directory', 0)->where('topics', []));
    }

    public function test_the_short_address_leads_to_the_group_page(): void
    {
        $this->get('/g/walkers')->assertRedirect('/groups/walkers');
        $this->get('/g/walkers')->assertRedirect();
        $this->followingRedirects()->get('/g/nothing-here')->assertNotFound();

        $this->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->where('group.shareUrl', url('/g/walkers')));
    }

    public function test_the_sitemap_names_public_pages_and_nothing_else(): void
    {
        $this->event('Ridge walk', 'public', ['address' => '12 Hidden Lane']);
        $this->event('Planning night', 'group');
        CommunityGroup::create(['name' => 'Quilters', 'slug' => 'quilters', 'status' => 'active', 'visibility' => 'listed']);
        CommunityGroup::create(['name' => 'Secret Club', 'slug' => 'secret', 'status' => 'active', 'visibility' => 'hidden']);

        $response = $this->get('/sitemap-groups.xml')->assertOk();
        $this->assertStringContainsString('application/xml', $response->headers->get('Content-Type'));
        $xml = $response->getContent();
        $this->assertStringContainsString('<loc>'.url('/groups/walkers').'</loc>', $xml);
        $this->assertStringContainsString('/groups/walkers/events/', $xml);
        $this->assertSame(1, substr_count($xml, '/groups/walkers/events/'), 'the public event only');
        foreach (['quilters', 'secret', 'Hidden Lane', 'Planning', 'Olive'] as $never) {
            $this->assertStringNotContainsString($never, $xml);
        }
        $this->assertNotFalse(simplexml_load_string($xml), 'well formed');

        config(['groups.enabled' => false]);
        $this->get('/sitemap-groups.xml')->assertNotFound();
    }

    public function test_a_public_event_page_carries_its_share_address(): void
    {
        $event = $this->event('Ridge walk');

        $this->get("/groups/walkers/events/{$event->uuid}")->assertInertia(fn (Assert $page) => $page->where('shareUrl', route('groups.events.show', ['walkers', $event->uuid])));
    }

    public function test_a_host_page_shows_only_those_who_agreed_to_be_named(): void
    {
        $event = $this->event('Ridge walk');
        EventHosts::ask($event, $this->owner, $this->owner, 'host', false);
        $this->owner->profile()->create(['bio' => 'Private note about me.', 'city' => 'Elsewhere']);
        $unnamed = PublicHosts::key($this->owner);

        $this->get('/hosts/'.$unnamed)->assertNotFound();

        $this->group->membershipFor($this->owner)->update(['named_publicly' => true]);
        $this->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->where('group.hosts.0.key', $unnamed));

        $response = $this->get('/hosts/'.$unnamed)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('groups/host')
            ->where('host.name', 'Olive Owner')
            ->where('host.groups.0.slug', 'walkers')
            ->where('host.groups.0.role', 'Owner')
            ->has('host.events', 1)
            ->where('host.events.0.title', 'Ridge walk'));
        foreach (['Private note', 'Elsewhere', $this->owner->email] as $never) {
            $response->assertDontSee($never, false);
        }

        $this->get('/hosts/'.str_repeat('a', 20))->assertNotFound();
        $this->get('/hosts/short')->assertNotFound();

        $this->owner->forceFill(['suspended_at' => now()])->save();
        $this->get('/hosts/'.$unnamed)->assertNotFound();
    }

    public function test_a_host_of_an_event_is_found_by_their_page_and_a_listed_group_gives_no_page(): void
    {
        $event = $this->event('Ridge walk');
        $ben = $this->person('Ben Host');
        EventHosts::ask($event, $ben, $ben, 'host', false);
        $this->group->membershipFor($ben)->update(['named_publicly' => true]);

        $this->get('/hosts/'.PublicHosts::key($ben))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('host.groups.0.role', null)->where('host.events.0.title', 'Ridge walk'));

        $this->group->update(['visibility' => 'listed']);
        $this->get('/hosts/'.PublicHosts::key($ben))->assertNotFound();
    }

    public function test_a_place_tells_its_access_to_an_event_that_says_nothing(): void
    {
        $venue = Venue::create(['name' => 'Town park', 'slug' => 'town-park', 'city' => 'Victorville', 'access' => ['step_free' => 'yes', 'notes' => 'Gate on the east side.']]);
        $event = $this->event('Ridge walk', 'public', ['venue_id' => $venue->id]);

        $this->assertSame($venue->id, $event->settings->venue_id);
        $this->get("/groups/walkers/events/{$event->uuid}")->assertInertia(fn (Assert $page) => $page
            ->where('event.access.step_free', 'yes')->where('event.access.notes', 'Gate on the east side.'));

        $own = $this->event('Own words', 'public', ['venue_id' => $venue->id, 'access' => ['restroom' => 'no']]);
        $this->get("/groups/walkers/events/{$own->uuid}")->assertInertia(fn (Assert $page) => $page
            ->where('event.access.restroom', 'no')->missing('event.access.step_free'));

        $kept = $this->event('Kept back', 'public', ['venue_id' => $venue->id, 'hide_location' => true]);
        $this->get("/groups/walkers/events/{$kept->uuid}")->assertInertia(fn (Assert $page) => $page->where('event.access', []));
    }

    public function test_the_places_screen_lists_the_venues_a_groups_events_use(): void
    {
        $used = Venue::create(['name' => 'Town park', 'slug' => 'town-park', 'city' => 'Victorville']);
        $spoken = Venue::create(['name' => 'Old hall', 'slug' => 'old-hall', 'city' => 'Hesperia', 'access' => ['parking' => 'yes']]);
        Venue::create(['name' => 'Unused room', 'slug' => 'unused', 'city' => 'Adelanto']);
        $this->event('Ridge walk', 'group', ['venue_id' => $used->id]);
        $admin = User::factory()->create()->assignRole('administrator');
        $names = fn (string $query) => collect($this->actingAs($admin)->get('/admin/places'.$query)->original->getData()['page']['props']['places'])->pluck('name')->sort()->values()->all();

        $this->assertSame(['Old hall', 'Town park'], $names(''));
        $this->assertSame(['Old hall', 'Town park', 'Unused room'], $names('?all=1'));
        $this->assertNotNull($spoken);
    }

    public function test_an_administrator_sets_what_is_known_of_a_place(): void
    {
        $venue = Venue::create(['name' => 'Town park', 'slug' => 'town-park', 'address_line_1' => '1 Main St', 'city' => 'Victorville', 'state' => 'CA']);
        $admin = User::factory()->create()->assignRole('administrator');
        $form = ['street' => '1 Main St', 'city' => 'Victorville', 'state' => 'CA', 'postal_code' => '', 'latitude' => '', 'longitude' => ''];

        $this->actingAs($admin)->put(route('admin.places.update', $venue), [...$form, 'access' => ['parking' => 'yes', 'seating' => 'maybe']])->assertSessionHasErrors('access.seating');
        $this->actingAs($admin)->put(route('admin.places.update', $venue), [...$form, 'access' => ['parking' => 'yes', 'noise' => 'Quiet', 'shade' => '']])->assertSessionHasNoErrors();
        $this->assertSame(['parking' => 'yes', 'noise' => 'Quiet'], $venue->refresh()->access);

        // A form that sends no access leaves what was said.
        $this->actingAs($admin)->put(route('admin.places.update', $venue), $form)->assertSessionHasNoErrors();
        $this->assertSame(['parking' => 'yes', 'noise' => 'Quiet'], $venue->refresh()->access);
    }

    private function geocoder(): void
    {
        $this->app->bind(Geocoder::class, fn () => new class implements Geocoder
        {
            public function name(): string
            {
                return 'fake';
            }

            public function locate(string $address): ?array
            {
                return str_contains($address, 'Nowhere') ? null : ['latitude' => 34.5, 'longitude' => -117.3, 'matched_address' => $address];
            }
        });
    }

    public function test_typed_places_are_not_looked_up_unless_the_site_is_set_to(): void
    {
        $this->geocoder();
        $event = $this->event('Ridge walk', 'group', ['address' => '12 Hidden Lane, Victorville']);

        $this->artisan('groups:locate-events')->assertSuccessful();
        $this->assertNull($event->refresh()->latitude);
    }

    public function test_a_typed_place_gets_a_point_that_only_those_told_the_address_see(): void
    {
        config(['groups.locate_typed_places' => true]);
        $this->geocoder();
        $open = $this->event('Ridge walk', 'public', ['address' => '12 Hidden Lane, Victorville']);
        $kept = $this->event('Home night', 'group', ['address' => '9 Private Court, Victorville', 'hide_location' => true]);
        $lost = $this->event('Lost walk', 'group', ['address' => '77 Nowhere Road, Victorville']);
        $none = $this->event('No number', 'group', ['address' => 'By the river']);

        $this->artisan('groups:locate-events')->assertSuccessful();

        $this->assertEqualsWithDelta(34.5, (float) $open->refresh()->latitude, 0.0001);
        foreach ([$kept, $lost, $none] as $event) {
            $this->assertNull($event->refresh()->latitude);
        }

        $ana = $this->person('Ana Member');
        $this->actingAs($ana)->get("/groups/walkers/events/{$open->uuid}")->assertInertia(fn (Assert $page) => $page->where('details.point', [34.5, -117.3]));

        $this->flushSession();
        auth()->logout();
        $response = $this->get("/groups/walkers/events/{$open->uuid}")->assertOk();
        $response->assertDontSee('34.5', false)->assertDontSee('-117.3', false)->assertDontSee('Hidden Lane', false);

        // An address that is taken away, or kept back later, loses its point.
        $open->settings->update(['hide_location' => true]);
        $this->artisan('groups:locate-events')->assertSuccessful();
        $this->assertNull($open->refresh()->latitude);
    }
}
