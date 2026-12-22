<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventCheckin;
use App\Models\EventHost;
use App\Models\EventResponse;
use App\Models\User;
use App\Notifications\GroupEventMail;
use App\Support\Groups\EventAdmissions;
use App\Support\Groups\GroupNotices;
use App\Support\Groups\Invitations;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class GroupHostTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    private User $ana;

    private User $ben;

    private User $cy;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        CarbonImmutable::setTestNow('2026-12-14 12:00:00');
        Notification::fake();
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        [$this->owner, $this->ana, $this->ben, $this->cy] = [$this->person(), $this->person(), $this->person(), $this->person()];
        $this->group->appoint($this->owner, 'owner');
        foreach ([$this->ana, $this->ben, $this->cy] as $member) {
            $this->group->appoint($member, 'member');
        }
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function person(): User
    {
        $user = User::factory()->create()->assignRole('resident');
        Invitations::recordTerms($user);

        return $user;
    }

    private function values(array $changes = []): array
    {
        return ['title' => 'Coffee', 'date' => '2026-12-18', 'start_time' => '09:00', 'audience' => 'group', ...$changes];
    }

    private function event(array $changes = [], ?User $by = null): Event
    {
        $this->actingAs($by ?? $this->owner)->post('/groups/walkers/events', $this->values($changes))->assertSessionHasNoErrors();

        return $this->group->events()->latest('id')->firstOrFail();
    }

    private function url(Event $event, string $more = ''): string
    {
        return "/groups/walkers/events/{$event->uuid}{$more}";
    }

    private function ask(Event $event, User $member, array $more = [], ?User $by = null)
    {
        return $this->actingAs($by ?? $this->owner)->post($this->url($event, '/hosts'), [
            'membership' => $this->group->membershipFor($member)->id, 'role' => 'host', ...$more,
        ]);
    }

    private function accept(Event $event, User $user): void
    {
        $this->actingAs($user)->post($this->url($event, '/hosts/respond'), ['accept' => true])->assertRedirect();
    }

    private function page(Event $event, User $user): array
    {
        return $this->actingAs($user)->get($this->url($event))->assertOk()->viewData('page')['props'];
    }

    private function rsvp(Event $event, User $user, string $answer = 'going'): void
    {
        $this->actingAs($user)->post($this->url($event, '/response'), ['answer' => $answer])->assertRedirect();
    }

    public function test_a_host_takes_no_place_against_the_limit_but_their_guests_do(): void
    {
        $event = $this->event(['capacity' => 1, 'guest_limit' => 2]);
        $this->ask($event, $this->ana)->assertSessionHasNoErrors();
        $this->accept($event, $this->ana);

        // The host answers first and the one place is still free for a member.
        $this->rsvp($event, $this->ana);
        $this->rsvp($event, $this->ben);
        $answers = fn (User $user) => EventResponse::where('event_id', $event->id)->where('user_id', $user->id)->value('answer');
        $this->assertSame(['going', 'going'], [$answers($this->ana), $answers($this->ben)]);

        // The next member finds it full, and the number shown does not include the host.
        $this->rsvp($event, $this->cy);
        $this->assertSame('waitlisted', $answers($this->cy));
        $this->assertSame(1, $this->page($event, $this->owner)['rsvp']['goingCount']);
        $this->assertSame(1, EventAdmissions::taken($event)['total']);

        // A host's guest is a person who comes, so it does take a place: with Ben gone, the guest has the one place.
        $this->rsvp($event, $this->ben, 'declined');
        $this->assertSame('going', $answers($this->cy), 'the free place went to the next person waiting');
        $this->rsvp($event, $this->cy, 'declined');
        $this->actingAs($this->ana)->post($this->url($event, '/response'), ['answer' => 'going', 'guests' => ['Sam']]);
        $this->assertSame(1, EventAdmissions::taken($event)['total']);
        $this->rsvp($event, $this->ben);
        $this->assertSame('waitlisted', $answers($this->ben));
    }

    public function test_a_person_asked_to_host_accepts_and_then_runs_that_event_only(): void
    {
        [$event, $other] = [$this->event(), $this->event(['title' => 'Another'])];
        $this->actingAs($this->ana)->get($this->url($event, '/edit'))->assertForbidden();

        $this->ask($event, $this->ana)->assertSessionHasNoErrors();
        // Asked is not yet hosting.
        $this->assertSame('invited', $this->page($event, $this->ana)['myPart']['status']);
        $this->actingAs($this->ana)->get($this->url($event, '/edit'))->assertForbidden();
        GroupNotices::send();
        Notification::assertSentTo($this->ana, GroupEventMail::class, fn (GroupEventMail $mail) => $mail->kind === 'host_asked');

        $this->accept($event, $this->ana);
        $page = $this->page($event, $this->ana);
        $this->assertTrue($page['canManage']);
        $this->assertNull($page['staff']);
        $this->assertFalse($page['canDuplicate']);
        $this->assertNotNull($page['rsvp']['roster']);
        $this->assertSame([$this->ana->name], array_values((array) $this->page($event, $this->ben)['hosts']));
        $this->actingAs($this->ana)->put($this->url($event), $this->values(['title' => 'Coffee at nine']))->assertSessionHasNoErrors();
        $this->actingAs($this->ana)->post($this->url($event, '/cancel'))->assertRedirect();

        $this->actingAs($this->ana)->get($this->url($other, '/edit'))->assertForbidden();
        $this->actingAs($this->ana)->post($this->url($other, '/cancel'))->assertForbidden();
        $this->actingAs($this->ana)->get('/groups/walkers/events/new')->assertForbidden();
        $this->ask($event, $this->ben, by: $this->ana)->assertForbidden();
    }

    public function test_a_host_does_not_make_an_event_public(): void
    {
        $event = $this->event();
        $this->ask($event, $this->ana);
        $this->accept($event, $this->ana);

        $this->actingAs($this->ana)->put($this->url($event), $this->values(['audience' => 'public']))->assertSessionHasErrors('audience');

        // One a leader made public stays so when its host edits it.
        $public = $this->event(['title' => 'Open', 'audience' => 'public']);
        $this->ask($public, $this->ana);
        $this->accept($public, $this->ana);
        $this->actingAs($this->ana)->put($this->url($public), $this->values(['title' => 'Open', 'audience' => 'public']))->assertSessionHasNoErrors();
    }

    public function test_declining_and_stepping_down_and_leaving_the_group(): void
    {
        $event = $this->event();
        $this->ask($event, $this->ana);
        $this->actingAs($this->ben)->post($this->url($event, '/hosts/respond'), ['accept' => true])->assertForbidden();
        $this->actingAs($this->ana)->post($this->url($event, '/hosts/respond'), ['accept' => false])->assertRedirect();
        $this->assertSame(0, EventHost::count());

        $this->ask($event, $this->ana);
        $this->ask($event, $this->ben);
        $this->accept($event, $this->ana);
        $this->accept($event, $this->ben);
        $mine = EventHost::where('user_id', $this->ana->id)->value('id');
        $this->actingAs($this->cy)->delete($this->url($event, "/hosts/{$mine}"))->assertForbidden();
        $this->actingAs($this->ana)->delete($this->url($event, "/hosts/{$mine}"))->assertRedirect();
        $this->assertFalse($this->page($event, $this->ana)['canManage']);

        $this->group->end($this->group->membershipFor($this->ben), 'left');
        $this->assertSame(0, EventHost::count());
    }

    public function test_a_host_of_every_date_runs_the_series(): void
    {
        $first = $this->event(['repeat' => 'weekly']);
        $later = $this->group->events()->where('series_index', 3)->firstOrFail();

        $this->ask($first, $this->ana, ['every_date' => true]);
        $this->ask($first, $this->ben);
        $this->accept($first, $this->ana);
        $this->accept($first, $this->ben);

        $this->assertTrue($this->page($later, $this->ana)['canManage']);
        $this->assertTrue($this->page($later, $this->ana)['canEndSeries']);
        $this->assertFalse($this->page($later, $this->ben)['canManage']);
        // A host of one date changes that date and no other.
        $this->assertFalse($this->page($first, $this->ben)['canEndSeries']);
        $this->actingAs($this->ben)->post($this->url($first, '/end-series'))->assertForbidden();
        $this->actingAs($this->ben)->put($this->url($first), $this->values(['scope' => 'following']))->assertForbidden();
    }

    public function test_members_schedule_only_where_the_group_allows_it(): void
    {
        $this->actingAs($this->ana)->post('/groups/walkers/events', $this->values())->assertForbidden();

        $this->group->update(['members_can_schedule' => true]);
        $this->actingAs($this->ana)->post('/groups/walkers/events', $this->values(['audience' => 'public']))->assertSessionHasErrors('audience');
        $event = $this->event(['draft' => true], $this->ana);

        // They host what they schedule, and its draft is theirs to see.
        $this->assertTrue($this->page($event, $this->ana)['canManage']);
        $this->actingAs($this->ben)->get($this->url($event))->assertNotFound();
        $this->actingAs($this->ben)->get('/groups/walkers/events/new?from='.$event->uuid)->assertNotFound();
        $this->actingAs($this->ana)->put($this->url($event), $this->values())->assertSessionHasNoErrors();
        $this->assertSame('scheduled', $event->refresh()->status);
        $this->actingAs($this->ben)->get($this->url($event, '/edit'))->assertForbidden();
    }

    public function test_checking_in_is_for_leaders_hosts_and_helpers_and_only_around_the_event(): void
    {
        $event = $this->event();
        $this->rsvp($event, $this->ana);
        $this->ask($event, $this->ben, ['role' => 'helper'])->assertSessionHasNoErrors();
        $this->actingAs($this->ben)->get($this->url($event, '/check-in'))->assertForbidden();

        CarbonImmutable::setTestNow('2026-12-18 16:00:00'); // an hour before 9:00 Pacific
        $this->actingAs($this->cy)->get($this->url($event, '/check-in'))->assertForbidden();
        $people = $this->actingAs($this->ben)->get($this->url($event, '/check-in'))->assertOk()->viewData('page')['props']['people'];
        // A helper is given names: not what people answered, and not the whole member list.
        $this->assertSame([[$this->ana->name, null]], array_map(fn ($p) => [$p['name'], $p['answer']], $people));
        $this->actingAs($this->ben)->post($this->url($event, '/check-in'), ['person' => $this->cy->id, 'present' => true])->assertNotFound();
        $this->actingAs($this->ben)->post($this->url($event, '/check-in'), ['person' => $this->ana->id, 'present' => true])->assertRedirect();
        $this->assertSame($this->ben->id, EventCheckin::firstOrFail()->checked_by);

        // A leader also sees members who did not answer.
        $people = $this->actingAs($this->owner)->get($this->url($event, '/check-in'))->viewData('page')['props']['people'];
        $this->assertCount(4, $people);
        $this->assertSame($this->ben->name, $people[0]['recorded']['by']);
        $this->actingAs($this->owner)->post($this->url($event, '/check-in'), ['person' => $this->ana->id, 'present' => false]);
        $this->assertSame(0, EventCheckin::count());

        CarbonImmutable::setTestNow('2026-12-26 18:00:00');
        $this->actingAs($this->owner)->get($this->url($event, '/check-in'))->assertForbidden();
    }

    public function test_attendance_is_the_persons_own_and_the_event_leaders(): void
    {
        $event = $this->event();
        CarbonImmutable::setTestNow('2026-12-18 17:00:00');
        $this->actingAs($this->owner)->post($this->url($event, '/check-in'), ['person' => $this->ana->id, 'present' => true])->assertRedirect();

        CarbonImmutable::setTestNow('2026-12-30 17:00:00');
        $mine = fn (User $user) => $this->actingAs($user)->get('/groups/attendance')->assertOk()->viewData('page')['props']['events'];
        $this->assertSame(['Coffee'], array_column($mine($this->ana), 'title'));
        $this->assertCount(0, $mine($this->ben));
        $this->assertSame([$this->ana->name], array_values((array) $this->page($event, $this->owner)['attended']));
        $this->assertNull($this->page($event, $this->ana)['attended']);

        // It stays theirs after they leave, without a way back into the group's page.
        $this->group->end($this->group->membershipFor($this->ana), 'left');
        $this->assertNull($mine($this->ana)[0]['slug']);
    }

    public function test_opening_the_online_link_goes_through_the_site(): void
    {
        $event = $this->event(['join_url' => 'https://meet.example.org/walk', 'hide_location' => true, 'capacity' => 5]);
        $this->actingAs($this->ana)->get($this->url($event, '/join'))->assertNotFound();

        $this->rsvp($event, $this->ana);
        $this->assertSame('meet.example.org', $this->page($event, $this->ana)['event']['joinSite']);
        $this->actingAs($this->ana)->get($this->url($event, '/join'))->assertRedirect('https://meet.example.org/walk');
        $this->actingAs($this->ana)->get($this->url($event, '/join'));
        $this->assertSame(1, DB::table('event_joins')->count());

        $this->actingAs($this->person())->get($this->url($event, '/join'))->assertNotFound();
    }
}
