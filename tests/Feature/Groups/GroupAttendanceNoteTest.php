<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventAttendanceMark;
use App\Models\EventAttendanceNote;
use App\Models\EventCheckin;
use App\Models\ModerationLog;
use App\Models\User;
use App\Support\Account\AccountRemoval;
use App\Support\Groups\AttendanceNotes;
use App\Support\Groups\GrantablePermissions;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\GroupRules;
use App\Support\Groups\Invitations;
use App\Support\Groups\LeaderWaiting;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\WeatherDatabase;
use Tests\TestCase;

/** After an event, those who run it are asked who came; only administrators read the answer. */
class GroupAttendanceNoteTest extends TestCase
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
        Permission::findOrCreate(GroupRules::NOTE_ATTENDANCE, 'web');
        $this->useWeatherDatabase();
        $this->insertWeatherRows('cities', [['id' => 1, 'name' => 'Victorville']]);
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active', 'city' => 'Victorville']);
        $this->owner = $this->person('Olive Owner', 'owner');
    }

    private function person(string $name, ?string $role = 'member', bool $admin = false): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->assignRole($admin ? 'administrator' : 'resident');
        Invitations::recordTerms($user);
        if ($role !== null) {
            $this->group->appoint($user, $role);
        }

        return $user;
    }

    /** An event that ended two days ago, which these people said they would go to. */
    private function over(User ...$going): Event
    {
        $event = GroupEvents::save($this->group, $this->owner, [
            'title' => 'Ridge walk', 'date' => CarbonImmutable::now(GroupEvents::ZONE)->addDays(10)->toDateString(), 'start_time' => '09:00', 'audience' => 'group',
        ]);
        foreach ($going as $user) {
            $event->responses()->create(['user_id' => $user->id, 'answer' => 'going']);
        }
        $event->update(['start_at' => now()->subDays(2), 'end_at' => now()->subDays(2)->addHour()]);

        return $event->fresh();
    }

    private function asked(User $user, Event $event): ?array
    {
        return $this->actingAs($user)->get("/groups/walkers/events/{$event->uuid}")->assertOk()->viewData('page')['props']['attendanceNote'];
    }

    private function allow(): void
    {
        $this->owner->givePermissionTo(GroupRules::NOTE_ATTENDANCE);
    }

    public function test_nobody_is_asked_until_an_administrator_has_given_the_owner_the_permission(): void
    {
        $event = $this->over($this->person('Walker One'));

        $this->assertNull($this->asked($this->owner, $event));
        $this->allow();
        $this->assertCount(1, $this->asked($this->owner, $event)['people']);
    }

    public function test_only_those_who_run_the_event_are_asked_and_only_after_it_and_only_for_two_weeks(): void
    {
        $this->allow();
        $member = $this->person('Walker One');
        $event = $this->over($member);

        $this->assertNull($this->asked($member, $event));
        $this->assertNotNull($this->asked($this->owner, $event));

        $event->update(['start_at' => now()->addDay(), 'end_at' => now()->addDay()->addHour()]);
        $this->assertNull($this->asked($this->owner, $event));

        $event->update(['start_at' => now()->subDays(AttendanceNotes::DAYS + 2), 'end_at' => now()->subDays(AttendanceNotes::DAYS + 2)->addHour()]);
        $this->assertNull($this->asked($this->owner, $event->fresh()));
    }

    public function test_the_list_starts_from_those_already_checked_in_and_holds_only_people_who_said_going(): void
    {
        $this->allow();
        $here = $this->person('Anna Here');
        $away = $this->person('Ben Away');
        $maybe = $this->person('Cora Maybe');
        $event = $this->over($here, $away);
        $event->responses()->create(['user_id' => $maybe->id, 'answer' => 'interested']);
        EventCheckin::create(['event_id' => $event->id, 'user_id' => $here->id, 'checked_by' => $this->owner->id]);

        $people = collect($this->asked($this->owner, $event)['people'])->keyBy('name');
        $this->assertSame(['Anna Here', 'Ben Away'], $people->keys()->sort()->values()->all());
        $this->assertTrue($people['Anna Here']['came']);
        $this->assertFalse($people['Ben Away']['came']);
    }

    public function test_sending_it_is_recorded_once_for_everyone_and_the_second_try_changes_nothing(): void
    {
        $this->allow();
        $here = $this->person('Anna Here');
        $away = $this->person('Ben Away');
        $event = $this->over($here, $away);
        $coHost = $this->person('Cal Co', 'co_organizer');

        $this->actingAs($this->owner)->post("/groups/walkers/events/{$event->uuid}/attendance-note", ['came' => [$here->id, 9999], 'others' => 3])->assertRedirect()->assertSessionHas('success');
        $this->assertSame(1, EventAttendanceNote::where('event_id', $event->id)->count());
        $this->assertTrue(EventAttendanceMark::where(['event_id' => $event->id, 'user_id' => $here->id])->value('came'));
        $this->assertFalse(EventAttendanceMark::where(['event_id' => $event->id, 'user_id' => $away->id])->value('came'));
        $this->assertSame(2, EventAttendanceMark::where('event_id', $event->id)->count());
        $this->assertSame(3, EventAttendanceNote::where('event_id', $event->id)->value('others_came'));

        $this->assertNull($this->asked($coHost, $event));
        $this->actingAs($coHost)->post("/groups/walkers/events/{$event->uuid}/attendance-note", ['came' => []])->assertNotFound();
        $this->assertTrue(EventAttendanceMark::where(['event_id' => $event->id, 'user_id' => $here->id])->value('came'));
    }

    public function test_a_member_cannot_send_it_and_not_now_writes_nothing(): void
    {
        $this->allow();
        $member = $this->person('Walker One');
        $event = $this->over($member);

        $this->actingAs($member)->post("/groups/walkers/events/{$event->uuid}/attendance-note", ['came' => [$member->id]])->assertForbidden();
        $this->assertSame(0, EventAttendanceNote::count());

        $this->actingAs($this->owner)->post("/groups/walkers/events/{$event->uuid}/attendance-note/later")->assertRedirect();
        $this->assertSame(0, EventAttendanceNote::count());
        $this->assertNull($this->asked($this->owner, $event));
    }

    public function test_the_dashboard_lists_it_for_the_owner_until_it_is_sent(): void
    {
        $this->allow();
        $event = $this->over($this->person('Walker One'));

        $this->assertStringContainsString('Ridge walk', collect(LeaderWaiting::for($this->owner))->firstWhere('action', 'Note')['text']);
        $this->actingAs($this->owner)->post("/groups/walkers/events/{$event->uuid}/attendance-note", ['came' => []]);
        $this->assertNull(collect(LeaderWaiting::for($this->owner))->firstWhere('action', 'Note'));
    }

    public function test_only_an_administrator_reads_the_notes_and_leaders_are_sent_none_of_it(): void
    {
        $this->allow();
        $here = $this->person('Anna Here');
        $away = $this->person('Ben Away');
        $event = $this->over($here, $away);
        $this->actingAs($this->owner)->post("/groups/walkers/events/{$event->uuid}/attendance-note", ['came' => [$here->id], 'others' => 2]);
        $admin = $this->person('Ada Admin', null, true);

        foreach (['/admin/attendance', "/admin/attendance/event/{$event->id}", '/admin/attendance/events.csv', '/admin/attendance/marks.csv'] as $url) {
            $this->actingAs($this->owner)->get($url)->assertRedirect();
        }
        $this->actingAs($this->owner)->post("/admin/attendance/event/{$event->id}/delete")->assertForbidden();

        // What a leader is sent about the event does not carry the marks.
        $props = $this->actingAs($this->owner)->get("/groups/walkers/events/{$event->uuid}")->assertOk()->viewData('page')['props'];
        $this->assertNull($props['attendanceNote']);
        $this->assertStringNotContainsString('Ben Away', json_encode($props['attended']));

        $this->actingAs($admin)->get('/admin/attendance?from='.now()->subDays(10)->toDateString().'&to='.now()->toDateString())->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/attendance/index')
                ->where('total.events', 1)->where('total.going', 2)->where('total.came', 1)->where('total.others', 2)->where('total.share', 50)
                ->where('events.0.title', 'Ridge walk'));
        $this->actingAs($admin)->get("/admin/attendance/event/{$event->id}")->assertOk()
            ->assertInertia(fn ($page) => $page->where('came', ['Anna Here'])->where('did_not_come', ['Ben Away']));
    }

    public function test_the_csv_files_hold_counts_and_names_and_a_formula_is_not_run(): void
    {
        $this->allow();
        $odd = $this->person('=SUM(A1)');
        $event = $this->over($odd);
        $this->actingAs($this->owner)->post("/groups/walkers/events/{$event->uuid}/attendance-note", ['came' => [$odd->id]]);
        $admin = $this->person('Ada Admin', null, true);
        $range = '?from='.now()->subDays(10)->toDateString().'&to='.now()->toDateString();

        $counts = $this->actingAs($admin)->get('/admin/attendance/events.csv'.$range)->assertOk()->streamedContent();
        $this->assertStringContainsString('Ridge walk', $counts);
        $this->assertStringNotContainsString('SUM', $counts);
        $marks = $this->actingAs($admin)->get('/admin/attendance/marks.csv'.$range)->assertOk();
        $this->assertStringContainsString("'=SUM(A1)", $marks->streamedContent());
    }

    public function test_an_administrator_deletes_one_events_notes_or_a_groups_and_it_is_logged_outside_the_group(): void
    {
        $this->allow();
        $one = $this->over($this->person('Anna Here'));
        $this->actingAs($this->owner)->post("/groups/walkers/events/{$one->uuid}/attendance-note", ['came' => []]);
        $admin = $this->person('Ada Admin', null, true);

        $this->actingAs($admin)->post("/admin/attendance/event/{$one->id}/delete")->assertRedirect('/admin/attendance');
        $this->assertSame(0, EventAttendanceNote::count());
        $this->assertSame(0, EventAttendanceMark::count());
        $this->assertSame(1, ModerationLog::where('action', 'attendance_deleted')->whereNull('community_group_id')->count());

        $two = $this->over($this->person('Beth Here'));
        $this->actingAs($this->owner)->post("/groups/walkers/events/{$two->uuid}/attendance-note", ['came' => []]);
        $this->actingAs($admin)->post("/admin/attendance/group/{$this->group->id}/delete")->assertRedirect('/admin/attendance');
        $this->assertSame(0, EventAttendanceNote::count());
        $this->actingAs($admin)->post("/admin/attendance/event/{$two->id}/delete")->assertNotFound();
    }

    public function test_the_permission_is_granted_from_the_users_screen_list(): void
    {
        $this->assertContains(GroupRules::NOTE_ATTENDANCE, GrantablePermissions::NAMES);
    }

    public function test_a_person_who_deletes_their_account_stays_in_the_counts_without_a_name(): void
    {
        $this->allow();
        $gone = $this->person('Gus Gone');
        $stays = $this->person('Sam Stays');
        $event = $this->over($gone, $stays);
        $this->actingAs($this->owner)->post("/groups/walkers/events/{$event->uuid}/attendance-note", ['came' => [$gone->id, $stays->id]]);
        app(AccountRemoval::class)->remove($gone);
        $admin = $this->person('Ada Admin', null, true);

        $this->actingAs($admin)->get("/admin/attendance/event/{$event->id}")->assertOk()
            ->assertInertia(fn ($page) => $page->where('came', ['Deleted account', 'Sam Stays']));
        $this->assertSame(2, EventAttendanceMark::where('event_id', $event->id)->count());
    }

    public function test_the_administrator_screen_counts_every_person_who_came_not_only_whether_anyone_did(): void
    {
        $this->allow();
        [$one, $two, $three] = [$this->person('Anna Here'), $this->person('Cy Here'), $this->person('Ben Away')];
        $event = $this->over($one, $two, $three);
        $this->actingAs($this->owner)->post("/groups/walkers/events/{$event->uuid}/attendance-note", ['came' => [$one->id, $two->id], 'others' => 1]);
        $admin = $this->person('Ada Admin', null, true);

        $this->actingAs($admin)->get('/admin/attendance?from='.now()->subDays(10)->toDateString().'&to='.now()->toDateString())->assertOk()
            ->assertInertia(fn ($page) => $page->where('total.going', 3)->where('total.came', 2)->where('total.notCame', 1)->where('total.share', 67)
                ->where('events.0.came', 2)->where('events.0.notCame', 1));
    }
}
