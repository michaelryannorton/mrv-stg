<?php

namespace Tests\Feature;

use App\Models\Artist;
use App\Models\Channel;
use App\Models\CommunityGroup;
use App\Models\CuratorAssignment;
use App\Models\Event;
use App\Models\GroupQuestion;
use App\Models\HolidaySubmission;
use App\Models\User;
use App\Support\Groups\Invitations;
use App\Support\Groups\Reports;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['administrator', 'editor', 'curator', 'artist', 'resident'] as $role) {
            Role::findOrCreate($role);
        }
        config(['app.invite_only' => false, 'groups.enabled' => true]);
        CarbonImmutable::setTestNow('2026-12-14 12:00:00');
        Notification::fake();
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        $this->owner = $this->person('owner');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function person(string $role, string $siteRole = 'resident'): User
    {
        $user = User::factory()->create()->assignRole($siteRole);
        Invitations::recordTerms($user);
        $this->group->appoint($user, $role);

        return $user;
    }

    private function schedule(string $title, string $date = '2026-12-18'): Event
    {
        $this->actingAs($this->owner)
            ->post('/groups/walkers/events', ['title' => $title, 'date' => $date, 'start_time' => '09:00', 'audience' => 'group'])
            ->assertSessionHasNoErrors();

        return Event::withoutGlobalScope(Event::PUBLIC_ONLY)->where('title', $title)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function props(User $user): array
    {
        $props = [];
        $this->actingAs($user)->get('/dashboard')->assertOk()->assertInertia(function (Assert $page) use (&$props) {
            $page->component('dashboard');
            $props = $page->toArray()['props'];
        });

        return $props;
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_queues_are_counted_only_for_those_who_work_them(): void
    {
        config(['services.holiday_lights.enabled' => true]);
        HolidaySubmission::create(['kind' => 'display', 'status' => HolidaySubmission::WAITING, 'contact_name' => 'Sample', 'contact_email' => 'a@groups.test', 'data' => []]);

        $admin = $this->props(User::factory()->create()->assignRole('administrator'));
        $this->assertSame(1, $admin['queues']['holiday']);
        $this->assertSame(['events', 'submissions', 'reports', 'held', 'art', 'holiday'], array_keys($admin['queues']));
        // The sidebar is given the same counts.
        $this->assertSame($admin['queues'], $admin['waiting']);

        $editor = $this->props(User::factory()->create()->assignRole('editor'));
        $this->assertSame(['art', 'holiday'], array_keys($editor['queues']));

        $curator = $this->props(User::factory()->create()->assignRole('curator'));
        $this->assertSame([], $curator['queues']);
        $this->assertSame([], $curator['waiting']);
    }

    public function test_a_leader_sees_what_waits_in_their_group_and_a_member_does_not(): void
    {
        $member = $this->person('member');
        $outsider = User::factory()->create()->assignRole('resident');
        Invitations::recordTerms($outsider);
        $this->group->update(['post_approval' => 'all', 'listed_publicly' => true]);

        $this->actingAs($member)->post('/groups/walkers/topics', ['title' => 'Where next?', 'body' => 'Ideas.'])->assertSessionHasNoErrors();
        // A report about an ordinary member is the leaders' to read; one about the group itself is not.
        app(Reports::class)->aboutMember($this->group->membershipFor($this->person('member')), $member, ['category' => 'other']);
        app(Reports::class)->aboutGroup($this->group, $member, ['category' => 'other']);
        GroupQuestion::create(['community_group_id' => $this->group->id, 'user_id' => $outsider->id, 'body' => 'May I come?']);

        $texts = array_column($this->props($this->owner)['groupWork'], 'text');
        $this->assertSame(['1 post is waiting for approval', '1 question from someone outside the group', '1 report to read'], $texts);
        $this->assertSame([], $this->props($member)['groupWork']);
        $this->assertSame([['name' => 'Walkers', 'slug' => 'walkers']], $this->props($this->owner)['leads']);
        $this->assertSame([], $this->props($member)['leads']);
    }

    public function test_next_events_are_those_a_person_answered_or_hosts(): void
    {
        $member = $this->person('member');
        $going = $this->schedule('Ridge walk', '2026-12-19');
        $this->schedule('Not answered', '2026-12-17');
        $cancelled = $this->schedule('Coffee', '2026-12-20');
        foreach ([$going, $cancelled] as $event) {
            $this->actingAs($member)->post("/groups/walkers/events/{$event->uuid}/response", ['answer' => 'going'])->assertSessionHasNoErrors();
        }
        $cancelled->update(['status' => 'cancelled']);

        $next = $this->props($member)['next'];
        $this->assertSame(['Ridge walk', 'Coffee'], array_column($next, 'title'));
        $this->assertSame(['going', 'cancelled'], array_column($next, 'mark'));

        // The same list heads the member's Groups page.
        $this->actingAs($member)->get('/groups')->assertInertia(fn (Assert $page) => $page
            ->component('groups/index')->has('next', 2)->where('next.0.title', 'Ridge walk'));
    }

    public function test_nothing_from_inside_a_group_is_shown_before_the_terms_are_accepted(): void
    {
        $user = User::factory()->create()->assignRole('resident');
        $this->group->appoint($user, 'co_organizer');
        GroupQuestion::create(['community_group_id' => $this->group->id, 'user_id' => User::factory()->create()->id, 'body' => 'May I come?']);

        $props = $this->props($user);
        $this->assertTrue($props['termsNeeded']);
        $this->assertSame([[], [], [], []], [$props['groupWork'], $props['next'], $props['conversations'], $props['leads']]);
    }

    public function test_a_curator_sees_their_channels_and_an_artist_their_page(): void
    {
        $curator = User::factory()->create()->assignRole('curator');
        $mine = Channel::create(['name' => 'Music', 'slug' => 'music', 'status' => 'active']);
        Channel::create(['name' => 'Food', 'slug' => 'food', 'status' => 'active']);
        CuratorAssignment::create(['channel_id' => $mine->id, 'user_id' => $curator->id, 'status' => 'active', 'started_at' => now()]);
        $this->assertSame([['name' => 'Music', 'slug' => 'music', 'upcoming' => 0]], $this->props($curator)['channels']);

        $artist = User::factory()->create()->assignRole('artist');
        $this->assertSame(['linked' => false, 'changes' => false, 'pictures' => 0, 'shows' => 0], $this->props($artist)['artist']);
        Artist::create(['code' => 'T1', 'name' => 'Sample'])->forceFill(['user_id' => $artist->id])->save();
        $this->assertTrue($this->props($artist)['artist']['linked']);
        $this->assertNull($this->props($curator)['artist']);
    }

    public function test_a_community_member_still_goes_to_groups_while_the_site_is_private(): void
    {
        config(['app.invite_only' => true]);

        $this->actingAs($this->person('member'))->get('/dashboard')->assertRedirect('/groups');
    }
}
