<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupApplication;
use App\Models\GroupApplicationEvent;
use App\Models\ModerationLog;
use App\Models\User;
use App\Support\Groups\ApplicationStats;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The administrators' figures on requests to join, each checked against rows made for the test, and the reading of answers. */
class GroupApplicationStatsTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $painters;

    private CommunityGroup $walkers;

    private User $admin;

    private array $people = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => false, 'groups.enabled' => true]);
        // Friday, 12:00 in the time zone of the application.
        CarbonImmutable::setTestNow('2026-12-18 12:00:00');
        foreach (['administrator', 'resident'] as $role) {
            Role::findOrCreate($role);
        }
        $this->painters = CommunityGroup::create(['name' => 'Painters', 'slug' => 'painters', 'status' => 'active', 'visibility' => 'public', 'admission' => 'approval']);
        $this->walkers = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active', 'visibility' => 'public', 'admission' => 'approval']);
        $this->admin = User::factory()->create()->assignRole('administrator');
        foreach (['Ann', 'Ben', 'Cy', 'Dee', 'Eve'] as $name) {
            $this->people[$name] = User::factory()->create(['name' => $name])->assignRole('resident');
        }
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function asking(string $name, CommunityGroup $group, string $status, string $asked, ?string $decided = null, array $over = []): GroupApplication
    {
        $application = new GroupApplication([
            'community_group_id' => $group->id, 'user_id' => $this->people[$name]->id, 'status' => $status,
            'decided_at' => $decided, ...$over,
        ]);
        $application->forceFill(['created_at' => $asked, 'updated_at' => $asked])->save();

        return $application;
    }

    private function event(GroupApplication $application, string $kind, string $at): void
    {
        $event = new GroupApplicationEvent(['group_application_id' => $application->id, 'community_group_id' => $application->community_group_id, 'user_id' => $application->user_id, 'kind' => $kind, 'batch' => false]);
        $event->forceFill(['created_at' => $at])->save();
    }

    /** The rows used by the tests below. */
    private function rows(): void
    {
        // Ann asks Painters three times: declined, declined, waiting.
        $this->asking('Ann', $this->painters, 'declined', '2026-12-01 09:00:00', '2026-12-02 09:00:00');
        $this->asking('Ann', $this->painters, 'declined', '2026-12-05 09:00:00', '2026-12-06 21:00:00');
        $this->asking('Ann', $this->painters, 'pending', '2026-12-10 09:00:00');
        // Ben asks Walkers, takes it back, asks again.
        $taken = $this->asking('Ben', $this->walkers, 'withdrawn', '2026-12-03 09:00:00');
        $this->event($taken, 'withdrawn', '2026-12-04 09:00:00');
        $this->asking('Ben', $this->walkers, 'pending', '2026-12-08 09:00:00');
        // Cy waits.
        $this->asking('Cy', $this->painters, 'pending', '2026-12-16 09:00:00');
        // Eve was approved in six hours.
        $this->asking('Eve', $this->painters, 'approved', '2026-12-10 00:00:00', '2026-12-10 06:00:00');
        // Dee asked twice in September, the first declined.
        $this->asking('Dee', $this->painters, 'declined', '2026-09-01 09:00:00', '2026-09-02 09:00:00');
        $this->asking('Dee', $this->painters, 'withdrawn', '2026-09-05 09:00:00');
    }

    public function test_repeats_are_counted_by_person_and_group_and_after_a_decline_only_where_one_was_declined(): void
    {
        $this->rows();

        $found = ApplicationStats::reapplies(ApplicationStats::since('30'));

        $this->assertSame(2, $found['accountsTotal']);
        $this->assertSame(['Ann', 'Ben'], array_column($found['accounts'], 'user'));
        $this->assertSame([3, 2, 2], [$found['accounts'][0]['total'], $found['accounts'][0]['repeats'], $found['accounts'][0]['afterDecline']]);
        $this->assertSame([2, 1, 0], [$found['accounts'][1]['total'], $found['accounts'][1]['repeats'], $found['accounts'][1]['afterDecline']]);
        $this->assertSame([['group' => 'Painters', 'repeats' => 2, 'afterDecline' => 2, 'people' => 1], ['group' => 'Walkers', 'repeats' => 1, 'afterDecline' => 0, 'people' => 0]], $found['groups']);
        $this->assertSame(3, array_sum(array_column($found['weekly'], 'repeats')));
        $this->assertSame(2, array_sum(array_column($found['weekly'], 'afterDecline')));
    }

    public function test_the_period_limits_repeats_and_all_reaches_back(): void
    {
        $this->rows();

        $this->assertSame(3, ApplicationStats::reapplies(ApplicationStats::since('all'))['accountsTotal']);
        $this->assertSame(2, ApplicationStats::reapplies(ApplicationStats::since('90'))['accountsTotal'], 'September is more than 90 days before 18 December');
        // The week of a request is the Monday on or before it, in Pacific time.
        $weekly = collect(ApplicationStats::reapplies(ApplicationStats::since('30'))['weekly'])->keyBy('week');
        $this->assertSame(2, $weekly['2026-12-07']['repeats'], 'Ann on 10 December and Ben on 8 December');
        $this->assertSame(1, $weekly['2026-11-30']['repeats'], 'Ann on 5 December is in the week of 30 November');
        $this->assertSame(0, $weekly['2026-12-14']['repeats']);
        $this->assertSame('2026-12-14', collect($weekly)->last()['week']);
    }

    public function test_a_request_whose_person_is_gone_is_not_a_repeat(): void
    {
        $this->rows();
        GroupApplication::where('user_id', $this->people['Ann']->id)->update(['user_id' => null]);

        $this->assertSame(['Ben'], array_column(ApplicationStats::reapplies(ApplicationStats::since('30'))['accounts'], 'user'));
    }

    public function test_decision_speed_is_worked_out_from_the_requests_decided_in_the_period(): void
    {
        $this->rows();

        $speed = ApplicationStats::speed(ApplicationStats::since('30'));
        $all = $speed['all'];

        $this->assertSame(3, $all['waiting']);
        $this->assertSame(3, $all['decided']);
        $this->assertSame([1, 2], [$all['approved'], $all['declined']]);
        $this->assertSame([33.3, 66.7], [$all['approvedShare'], $all['declinedShare']]);
        // 6, 24 and 36 hours.
        $this->assertSame(24.0, $all['medianHours']);
        $this->assertSame(22.0, $all['meanHours']);
        $this->assertSame(1, $all['withdrawn']);
        // Ben has waited longest: 8 December 09:00 to 18 December 12:00.
        $this->assertSame(10.1, $all['oldestDays']);
        $this->assertSame('Walkers', $all['oldestGroup']);
        $this->assertSame(7, $all['received'], 'seven requests were made in the last 30 days; Dee’s two are older');
    }

    public function test_decision_speed_by_group_and_the_ages_of_waiting_requests(): void
    {
        $this->rows();

        $speed = ApplicationStats::speed(ApplicationStats::since('30'));
        $painters = collect($speed['groups'])->firstWhere('group', 'Painters');
        $walkers = collect($speed['groups'])->firstWhere('group', 'Walkers');

        $this->assertSame([2, 3, 0], [$painters['waiting'], $painters['decided'], $painters['withdrawn']]);
        $this->assertSame([1, 0, 1], [$walkers['waiting'], $walkers['decided'], $walkers['withdrawn']]);
        $this->assertNull($walkers['medianHours']);
        $this->assertNull($walkers['approvedShare']);
        // Ann 8.1 days, Ben 10.1 days, Cy 2.1 days.
        $this->assertSame([0, 1, 0, 2, 0, 0], array_column($speed['ages'], 'count'));
        $this->assertSame(['Under 1 day', '1 to 3 days', '3 to 7 days', '7 to 14 days', '14 to 30 days', 'Over 30 days'], array_column($speed['ages'], 'label'));
    }

    public function test_an_empty_site_gives_zeros_and_no_errors(): void
    {
        $speed = ApplicationStats::speed(ApplicationStats::since('all'));
        $found = ApplicationStats::reapplies(ApplicationStats::since('all'));

        $this->assertSame(0, $speed['all']['waiting']);
        $this->assertNull($speed['all']['medianHours']);
        $this->assertNull($speed['all']['oldestDays']);
        $this->assertSame([], $found['accounts']);
        $this->assertSame([], $speed['groups']);
    }

    public function test_only_administrators_open_the_screens_and_they_carry_no_answers(): void
    {
        $application = $this->asking('Ann', $this->painters, 'declined', '2026-12-01 09:00:00', '2026-12-02 09:00:00', ['answers' => [['id' => 'x', 'question' => 'What do you paint?', 'answer' => 'Secret skies']], 'note' => 'A private note', 'decline_message' => 'Not now', 'answers_hidden_at' => now()]);
        $this->event($application, 'submitted', '2026-12-01 09:00:00');
        $this->event($application, 'declined', '2026-12-02 09:00:00');

        foreach (['/admin/groups/applications', "/admin/groups/applications/{$application->id}", "/admin/groups/applications/{$application->id}/answers"] as $address) {
            $this->actingAs($this->people['Cy'])->get($address)->assertForbidden();
        }
        $this->assertSame(0, ModerationLog::where('action', 'application_record_read')->count());

        $this->actingAs($this->admin)->get('/admin/groups/applications?period=nonsense')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('admin/groups/applications')->where('period', '30')->has('reapplies')->has('speed')->has('recent', 1))
            ->assertDontSee('Secret skies')->assertDontSee('A private note');
        $this->actingAs($this->admin)->get("/admin/groups/applications/{$application->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('admin/groups/application')->where('application.hasAnswers', true)->where('application.answersHidden', true)->has('events', 2)->missing('application.answers'))
            ->assertDontSee('Secret skies')->assertDontSee('Not now');
        $this->assertSame(0, ModerationLog::where('action', 'application_record_read')->count(), 'looking at the request is not reading its answers');
    }

    public function test_each_reading_of_the_answers_is_written_to_the_groups_moderation_record(): void
    {
        $application = $this->asking('Ann', $this->painters, 'declined', '2026-12-01 09:00:00', '2026-12-02 09:00:00', ['answers' => [['id' => 'x', 'question' => 'What do you paint?', 'answer' => 'Secret skies']], 'note' => 'A private note', 'decline_message' => 'Not now', 'answers_hidden_at' => now()]);

        foreach ([1, 2] as $time) {
            $this->actingAs($this->admin)->get("/admin/groups/applications/{$application->id}/answers")->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('admin/groups/application-answers')
                    ->where('application.answers.0.answer', 'Secret skies')->where('application.note', 'A private note')->where('application.declineMessage', 'Not now'));
        }

        $log = ModerationLog::where('action', 'application_record_read')->get();
        $this->assertCount(2, $log);
        $this->assertSame([$this->admin->id, $this->painters->id, $this->people['Ann']->id], [$log[0]->actor_id, $log[0]->community_group_id, $log[0]->target_user_id]);
        $this->assertSame("request {$application->id}", $log[0]->note);
        $this->assertArrayHasKey('application_record_read', ModerationLog::LABELS);
    }
}
