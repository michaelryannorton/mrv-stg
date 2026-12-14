<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Report;
use App\Models\User;
use App\Notifications\ReportReceived;
use App\Support\Groups\GroupEvents;
use App\Support\SubmissionFormGuard;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Reporting a public group or event page without an account. */
class GroupConcernTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => false, 'groups.enabled' => true]);
        foreach (['administrator', 'resident'] as $role) {
            Role::findOrCreate($role);
        }
        Notification::fake();
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        $this->admin = User::factory()->create()->assignRole('administrator');
    }

    /** @param  array<string, mixed>  $more */
    private function send(array $more = [])
    {
        return $this->post('/groups/walkers/concern', [
            'category' => 'wrong_information', 'description' => 'The meeting place is wrong.',
            'form_token' => SubmissionFormGuard::issue(now()->subMinute()), ...$more,
        ]);
    }

    public function test_a_visitor_reports_a_group_and_an_administrator_is_told(): void
    {
        $this->get('/groups/walkers/concern')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('groups/concern')->where('signedIn', false)->where('event', null));

        $this->send(['email' => 'visitor@example.test'])->assertSessionHas('success');

        $report = Report::firstOrFail();
        $this->assertSame(['group', null, 'visitor@example.test', true, true], [$report->subject_type, $report->reporter_id, $report->reporter_email, $report->admin_only, $report->wants_contact]);
        Notification::assertSentTo($this->admin, ReportReceived::class);
        $this->actingAs($this->admin)->get("/admin/reports/{$report->id}")->assertInertia(fn (Assert $page) => $page
            ->where('report.visitor.email', 'visitor@example.test')->where('report.reporter', null));
    }

    public function test_a_public_event_can_be_reported_and_a_members_one_cannot(): void
    {
        $owner = User::factory()->create()->assignRole('resident');
        $this->group->appoint($owner, 'owner');
        $make = fn (string $audience) => GroupEvents::save($this->group, $owner, [
            'title' => 'Walk', 'date' => CarbonImmutable::now(GroupEvents::ZONE)->addWeek()->toDateString(), 'start_time' => '09:00',
            'place' => 'Park', 'audience' => $audience,
        ]);

        $this->send(['event' => $make('public')->uuid])->assertSessionHas('success');
        $this->send(['event' => $make('group')->uuid])->assertNotFound();

        $this->assertSame(['event'], Report::pluck('subject_type')->all());
    }

    public function test_scripts_are_kept_out_and_a_hidden_group_is_not_reportable(): void
    {
        $this->send(['website' => 'https://spam.example.org'])->assertSessionHas('success');
        $this->send(['form_token' => SubmissionFormGuard::issue()])->assertSessionHasErrors('form');
        $this->send(['form_token' => 'made up'])->assertSessionHasErrors('form');
        $this->assertSame(0, Report::count());

        $this->group->update(['visibility' => 'hidden']);
        $this->send()->assertNotFound();
        $this->get('/groups/walkers/concern')->assertNotFound();
    }

    public function test_one_address_is_limited_each_hour(): void
    {
        foreach (range(1, 5) as $number) {
            $this->send()->assertSessionHas('success');
        }
        $this->send();

        $this->assertSame(5, Report::count());
    }

    public function test_a_flood_from_visitors_stops_being_emailed(): void
    {
        foreach (range(1, 12) as $number) {
            $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$number}"]);
            $this->send();
        }

        $this->assertSame(12, Report::count());
        Notification::assertSentToTimes($this->admin, ReportReceived::class, 10);
    }

    public function test_the_private_site_keeps_visitors_out(): void
    {
        config(['app.invite_only' => true]);

        $this->get('/groups/walkers/concern')->assertRedirect('/login');
    }
}
