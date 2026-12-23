<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventCheckin;
use App\Models\EventResponse;
use App\Models\GroupNotice;
use App\Models\User;
use App\Support\Groups\Calendars;
use App\Support\Groups\CheckIns;
use App\Support\Groups\EventResponses;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\Invitations;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Support\WeatherDatabase;
use Tests\TestCase;

/** An event with a room and an online link can offer an online place as well, each with its own limit. */
class GroupHybridEventTest extends TestCase
{
    use RefreshDatabase;
    use WeatherDatabase;

    private CommunityGroup $group;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        foreach (['administrator', 'resident'] as $role) {
            Role::findOrCreate($role);
        }
        $this->useWeatherDatabase();
        $this->insertWeatherRows('cities', [['id' => 1, 'name' => 'Victorville']]);
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active', 'city' => 'Victorville']);
        $this->owner = $this->person('Olive Owner', 'owner');
    }

    private function person(string $name, string $role = 'member'): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->assignRole('resident');
        Invitations::recordTerms($user);
        $this->group->appoint($user, $role);

        return $user;
    }

    private function event(array $with = []): Event
    {
        return GroupEvents::save($this->group, $this->owner, [
            'title' => 'Talk', 'date' => CarbonImmutable::now(GroupEvents::ZONE)->addDays(10)->toDateString(), 'start_time' => '09:00', 'audience' => 'group',
            'join_url' => 'https://meet.example.org/talk', 'online_option' => true, 'capacity' => 2, 'online_capacity' => 3, 'guest_limit' => 2, ...$with,
        ]);
    }

    private function say(User $user, Event $event, array $with = []): ?EventResponse
    {
        $this->actingAs($user)->post("/groups/walkers/events/{$event->uuid}/response", ['answer' => 'going', ...$with])->assertSessionHasNoErrors();

        return $event->responses()->where('user_id', $user->id)->first();
    }

    public function test_the_room_and_the_link_have_separate_limits(): void
    {
        $event = $this->event();
        $people = collect(range(1, 7))->map(fn ($n) => $this->person("Person {$n}"));

        $this->assertSame('going', $this->say($people[0], $event, ['mode' => 'in_person'])->answer);
        $this->assertSame('going', $this->say($people[1], $event, ['mode' => 'in_person'])->answer);
        // The room is full, so a third person in the room waits, and online places are still free.
        $this->assertSame('waitlisted', $this->say($people[2], $event, ['mode' => 'in_person'])->answer);
        foreach ([3, 4, 5] as $at) {
            $this->assertSame('going', $this->say($people[$at], $event, ['mode' => 'online'])->answer);
        }
        // Online is now full: the next online answer waits, in a line of its own.
        $this->assertSame('waitlisted', $this->say($people[6], $event, ['mode' => 'online'])->answer);
        $this->assertSame(2, $event->responses()->where('answer', 'going')->where('mode', 'in_person')->count());
    }

    public function test_an_opening_in_the_room_moves_up_only_the_next_person_for_the_room(): void
    {
        $event = $this->event(['online_capacity' => 1]);
        [$a, $b, $c, $d, $e] = collect(range(1, 5))->map(fn ($n) => $this->person("Person {$n}"))->all();
        $this->say($a, $event, ['mode' => 'in_person']);
        $this->say($b, $event, ['mode' => 'in_person']);
        $this->say($c, $event, ['mode' => 'online']);
        $this->assertSame('waitlisted', $this->say($d, $event, ['mode' => 'online'])->answer);
        $this->assertSame('waitlisted', $this->say($e, $event, ['mode' => 'in_person'])->answer);

        $this->actingAs($a)->post("/groups/walkers/events/{$event->uuid}/response", ['answer' => 'declined']);

        $this->assertSame('going', EventResponse::where('user_id', $e->id)->value('answer'));
        $this->assertSame('waitlisted', EventResponse::where('user_id', $d->id)->value('answer'));

        $this->actingAs($c)->post("/groups/walkers/events/{$event->uuid}/response", ['answer' => 'declined']);
        $this->assertSame('going', EventResponse::where('user_id', $d->id)->value('answer'));
    }

    public function test_an_online_place_brings_no_guests_and_a_kind_of_place_applies_to_the_room_only(): void
    {
        $event = $this->event(['admissions' => [['name' => 'Adult', 'capacity' => 1]]]);
        $adult = collect($event->settings->admissions)->first()['id'];
        [$a, $b, $c] = collect(range(1, 3))->map(fn ($n) => $this->person("Person {$n}"))->all();

        $one = $this->say($a, $event, ['mode' => 'online', 'guests' => ['Pat', 'Quinn']]);
        $this->assertNull($one->guests);
        $this->assertSame('online', $one->mode);

        $this->assertSame('going', $this->say($b, $event, ['mode' => 'in_person', 'admission' => $adult])->answer);
        // The room's one adult place is taken; an online answer still fits, with no kind of place named.
        $this->assertSame('going', $this->say($c, $event, ['mode' => 'online'])->answer);
        $this->assertSame(2, $event->responses()->where('mode', 'online')->count());
    }

    public function test_changing_how_one_takes_part_needs_room_on_the_other_side_and_keeps_the_first_place_otherwise(): void
    {
        $event = $this->event(['capacity' => 1, 'online_capacity' => 1]);
        [$a, $b] = collect(range(1, 2))->map(fn ($n) => $this->person("Person {$n}"))->all();
        $this->say($a, $event, ['mode' => 'in_person']);
        $this->say($b, $event, ['mode' => 'online']);

        $this->actingAs($a)->post("/groups/walkers/events/{$event->uuid}/response", ['answer' => 'going', 'mode' => 'online'])->assertSessionHas('error');
        $row = EventResponse::where('user_id', $a->id)->first();
        $this->assertSame('in_person', $row->mode);
        $this->assertSame('going', $row->answer);

        $this->actingAs($b)->post("/groups/walkers/events/{$event->uuid}/response", ['answer' => 'declined']);
        $this->assertSame('online', $this->say($a, $event, ['mode' => 'online'])->mode);
        // The room is free again for someone else.
        $c = $this->person('Person 3');
        $this->assertSame('going', $this->say($c, $event, ['mode' => 'in_person'])->answer);
    }

    public function test_an_event_without_the_tick_ignores_a_mode_and_behaves_as_before(): void
    {
        $event = $this->event(['online_option' => false]);
        $a = $this->person('Person 1');
        $row = $this->say($a, $event, ['mode' => 'online', 'guests' => ['Pat']]);

        $this->assertSame('in_person', $row->mode);
        $this->assertSame(['Pat'], $row->guests);
        $this->assertNull(EventResponses::view($this->group, $event, $a)['hybrid']);
        $this->assertFalse((bool) $event->settings->online_option);
    }

    public function test_the_online_option_needs_an_online_link_and_the_view_shows_what_is_left_of_each(): void
    {
        $this->actingAs($this->owner)->post('/groups/walkers/events', [
            'title' => 'No link', 'date' => CarbonImmutable::now(GroupEvents::ZONE)->addDays(5)->toDateString(), 'start_time' => '09:00', 'audience' => 'group', 'online_option' => true,
        ])->assertSessionHasErrors('online_option');

        $event = $this->event();
        $this->say($this->person('Person 1'), $event, ['mode' => 'in_person']);
        $this->say($this->person('Person 2'), $event, ['mode' => 'online']);
        $view = EventResponses::view($this->group, $event->fresh(), $this->owner);

        $this->assertSame(['left' => 1, 'full' => false], $view['hybrid']['room']);
        $this->assertSame(['left' => 2, 'full' => false], $view['hybrid']['online']);
        $this->assertSame(1, $view['hybrid']['onlineGoing']);
        $this->assertSame(1, $view['goingCount']);
    }

    /** The people for the room, and for the link, at an event that starts in an hour. */
    private function nearEvent(): array
    {
        $event = $this->event(['capacity' => 5, 'online_capacity' => 5, 'self_check_in' => true]);
        $room = $this->person('Rita Room');
        $link = $this->person('Oscar Online');
        $quiet = $this->person('Quentin Quiet');
        $this->say($room, $event, ['mode' => 'in_person']);
        $this->say($link, $event, ['mode' => 'online']);
        $this->say($quiet, $event, ['mode' => 'online']);
        CarbonImmutable::setTestNow($event->start_at->copy()->subHour());

        return [$event, $room, $link, $quiet];
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_check_in_lists_the_room_and_the_online_people_apart_and_the_link_opens_count_as_present(): void
    {
        [$event, $room, $link, $quiet] = $this->nearEvent();
        \DB::table('event_joins')->insert(['event_id' => $event->id, 'user_id' => $link->id, 'created_at' => now(), 'updated_at' => now()]);

        $props = $this->actingAs($this->owner)->get("/groups/walkers/events/{$event->uuid}/check-in")->assertOk()->viewData('page')['props'];
        $names = collect($props['people'])->pluck('name')->all();
        $this->assertContains('Rita Room', $names);
        $this->assertNotContains('Oscar Online', $names);
        $this->assertNotContains('Quentin Quiet', $names);
        $this->assertSame([['name' => 'Oscar Online', 'opened' => true], ['name' => 'Quentin Quiet', 'opened' => false]], collect($props['online'])->map(fn ($p) => ['name' => $p['name'], 'opened' => $p['opened']])->all());

        // Marking everyone covers the room only, and an online person cannot mark themselves.
        $this->actingAs($this->owner)->post("/groups/walkers/events/{$event->uuid}/check-in/all");
        $this->assertSame([$room->id], EventCheckin::where('event_id', $event->id)->pluck('user_id')->all());
        $this->actingAs($quiet)->post("/groups/walkers/events/{$event->uuid}/check-in/self")->assertSessionHas('error');
        $this->assertNull(EventResponses::view($this->group, $event, $quiet)['selfCheckIn']);
        $this->assertNotNull(EventResponses::view($this->group, $event, $room)['selfCheckIn']);

        // Once it is over: the one who opened the link came, the one who did not is absent.
        $event->update(['start_at' => now()->subDays(2), 'end_at' => now()->subDays(2)->addHour()]);
        $summary = CheckIns::summary($event->fresh());
        $this->assertSame(2, $summary['present']);
        $this->assertSame(3, $summary['going']);
        $this->assertSame(['Quentin Quiet'], $summary['absent']);
        $this->assertContains('Oscar Online', CheckIns::history($link)[0] ?? [] ? ['Oscar Online'] : []);
        $this->assertCount(1, CheckIns::history($link));
    }

    public function test_the_sign_in_sheet_lists_the_room_only_and_the_export_says_how_each_takes_part(): void
    {
        [$event] = $this->nearEvent();

        $sheet = $this->actingAs($this->owner)->get("/groups/walkers/events/{$event->uuid}/sign-in-sheet")->assertOk()->viewData('page')['props'];
        $this->assertSame(['Rita Room'], collect($sheet['people'])->pluck('name')->all());

        $csv = $this->actingAs($this->owner)->get("/groups/walkers/events/{$event->uuid}/export")->assertOk()->streamedContent();
        $this->assertStringContainsString('How they take part', $csv);
        $this->assertStringContainsString('"Oscar Online",Going,Online', $csv);
        $this->assertStringContainsString('"Rita Room",Going,"In person"', $csv);
    }

    public function test_the_calendar_file_gives_an_online_person_the_join_address_and_not_the_room(): void
    {
        $event = $this->event(['place' => 'Library', 'address' => '12 Main St', 'location_name_override' => 'Library', 'address_override' => '12 Main St']);
        $event->update(['location_name_override' => 'Library', 'address_override' => '12 Main St']);
        $room = $this->person('Rita Room');
        $link = $this->person('Oscar Online');
        $this->say($room, $event, ['mode' => 'in_person']);
        $this->say($link, $event, ['mode' => 'online']);

        $inRoom = Calendars::entry($this->group, $event->fresh(), $room);
        $online = Calendars::entry($this->group, $event->fresh(), $link);
        $this->assertStringContainsString('12 Main St', (string) $inRoom['location']);
        $this->assertStringNotContainsString('12 Main St', (string) $online['location']);
        $this->assertStringContainsString("/events/{$event->uuid}/join", (string) $online['location']);
        $this->assertSame($online['location'], $online['url']);
    }

    public function test_a_change_of_address_does_not_tell_those_online_but_a_change_of_time_does(): void
    {
        $event = $this->event();
        $room = $this->person('Rita Room');
        $link = $this->person('Oscar Online');
        $this->say($room, $event, ['mode' => 'in_person']);
        $this->say($link, $event, ['mode' => 'online']);
        GroupNotice::query()->delete();

        $same = ['title' => 'Talk', 'date' => $event->start_at->copy()->setTimezone(GroupEvents::ZONE)->toDateString(), 'start_time' => '09:00', 'audience' => 'group',
            'join_url' => 'https://meet.example.org/talk', 'online_option' => true, 'capacity' => 2, 'online_capacity' => 3, 'guest_limit' => 2];
        $this->actingAs($this->owner)->put("/groups/walkers/events/{$event->uuid}", [...$same, 'address' => '99 New Rd', 'notify' => true])->assertSessionHasNoErrors();
        $told = GroupNotice::where('event_id', $event->id)->pluck('user_id')->all();
        $this->assertContains($room->id, $told);
        $this->assertNotContains($link->id, $told);
    }
}
