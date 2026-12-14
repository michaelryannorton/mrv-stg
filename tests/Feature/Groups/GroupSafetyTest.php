<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupMembership;
use App\Models\Report;
use App\Models\User;
use App\Notifications\OpenReportsDigest;
use App\Notifications\ReportReceived;
use App\Support\Groups\Invitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GroupSafetyTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $admin;

    private User $owner;

    private User $moderator;

    private User $member;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        Notification::fake();
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        $this->admin = $this->person('administrator');
        [$this->owner, $this->moderator, $this->member, $this->other] = [$this->person(), $this->person(), $this->person(), $this->person()];
        $this->group->appoint($this->owner, 'owner');
        $this->group->appoint($this->moderator, 'moderator');
        $this->group->appoint($this->member, 'member');
        $this->group->appoint($this->other, 'member');
    }

    private function person(string $role = 'resident'): User
    {
        $user = User::factory()->create()->assignRole($role);
        Invitations::recordTerms($user);

        return $user;
    }

    private function seat(User $user): GroupMembership
    {
        return $this->group->memberships()->where('user_id', $user->id)->firstOrFail();
    }

    private function report(User $by, User $about, array $data = []): Report
    {
        $this->actingAs($by)->post(route('groups.members.report', ['walkers', $this->seat($about)->id]), ['category' => 'harassment', ...$data])
            ->assertRedirect()->assertSessionHas('success');

        return Report::query()->latest('id')->firstOrFail();
    }

    public function test_a_report_about_a_member_keeps_a_copy_and_tells_the_administrators(): void
    {
        $report = $this->report($this->member, $this->other, ['description' => 'Rude.']);

        $this->assertFalse($report->urgent);
        $this->assertFalse($report->admin_only);
        $this->assertSame($this->other->name, $report->snapshot['name']);
        Notification::assertSentTo($this->admin, ReportReceived::class, fn (ReportReceived $mail) => ! $mail->urgent);
        Notification::assertNotSentTo($this->owner, ReportReceived::class);
    }

    public function test_safety_reports_and_reports_about_leaders_go_to_administrators_only(): void
    {
        $safety = $this->report($this->member, $this->other, ['category' => 'child_safety']);
        $aboutLeader = $this->report($this->member, $this->moderator);

        foreach ([$safety, $aboutLeader] as $report) {
            $this->assertTrue($report->urgent);
            $this->assertTrue($report->admin_only);
        }
        $this->actingAs($this->owner)->get(route('groups.reports.index', 'walkers'))
            ->assertInertia(fn (Assert $page) => $page->has('reports', 0));
        $this->actingAs($this->owner)->put(route('groups.reports.update', ['walkers', $safety->id]), ['status' => 'dismissed'])->assertNotFound();
        $this->actingAs($this->admin)->get(route('admin.reports.index'))->assertInertia(fn (Assert $page) => $page->has('reports', 2));
    }

    public function test_a_report_about_the_group_goes_to_administrators_with_the_page_as_it_was(): void
    {
        $this->group->update(['summary' => 'Buy things here']);
        $this->actingAs($this->member)->post(route('groups.report', 'walkers'), ['category' => 'spam'])->assertRedirect();
        $this->group->update(['summary' => 'Changed afterwards']);

        $report = Report::query()->firstOrFail();
        $this->assertTrue($report->admin_only);
        $this->assertSame('Buy things here', $report->snapshot['summary']);
    }

    public function test_leaders_handle_member_reports_without_learning_who_sent_them(): void
    {
        $report = $this->report($this->member, $this->other);

        $this->actingAs($this->moderator)->get(route('groups.reports.index', 'walkers'))
            ->assertInertia(fn (Assert $page) => $page->has('reports', 1)->missing('reports.0.reporter')->where('reports.0.about', 'A member: '.$this->other->name));
        $this->actingAs($this->moderator)->put(route('groups.reports.update', ['walkers', $report->id]), ['status' => 'dismissed'])->assertRedirect();

        $this->assertSame('dismissed', $report->fresh()->status);
        $this->assertNotNull($report->fresh()->resolved_at);
        $this->assertDatabaseHas('moderation_log', ['report_id' => $report->id, 'actor_id' => $this->moderator->id]);
    }

    public function test_nobody_handles_a_report_about_themselves_and_members_see_no_queue(): void
    {
        $report = $this->report($this->member, $this->other);
        $this->group->appoint($this->other, 'moderator');

        $this->actingAs($this->other)->put(route('groups.reports.update', ['walkers', $report->id]), ['status' => 'dismissed'])->assertForbidden();
        $this->actingAs($this->member)->get(route('groups.reports.index', 'walkers'))->assertForbidden();
        // A resident is turned back to their groups; a staff member without the role is refused.
        $this->actingAs($this->owner)->get(route('admin.reports.index'))->assertRedirect(route('groups.index'));
        $this->actingAs($this->person('editor'))->get(route('admin.reports.index'))->assertForbidden();
    }

    public function test_a_stranger_cannot_report_and_nobody_reports_themselves(): void
    {
        $this->actingAs($this->person())->post(route('groups.report', 'walkers'), ['category' => 'spam'])->assertNotFound();
        $this->actingAs($this->member)->post(route('groups.members.report', ['walkers', $this->seat($this->member)->id]), ['category' => 'other'])->assertForbidden();
        $this->assertDatabaseCount('reports', 0);
    }

    public function test_blocking_hides_each_from_the_other(): void
    {
        $this->actingAs($this->member)->post(route('groups.members.block', ['walkers', $this->seat($this->other)->id]))->assertRedirect();

        foreach ([[$this->member, $this->other], [$this->other, $this->member]] as [$viewer, $hidden]) {
            $this->actingAs($viewer)->get(route('groups.show', 'walkers'))
                ->assertInertia(fn (Assert $page) => $page->where('members', fn ($members) => ! collect($members)->pluck('name')->contains($hidden->name)));
        }
    }

    public function test_a_report_can_block_at_the_same_time_and_a_block_is_undone_only_by_its_maker(): void
    {
        $this->report($this->member, $this->other, ['block' => true]);
        $block = \DB::table('user_blocks')->where('blocker_id', $this->member->id)->value('id');

        $this->actingAs($this->other)->delete(route('groups.blocked.destroy', $block));
        $this->assertDatabaseHas('user_blocks', ['id' => $block]);
        $this->actingAs($this->member)->get(route('groups.blocked.index'))->assertInertia(fn (Assert $page) => $page->has('blocked', 1));
        $this->actingAs($this->member)->delete(route('groups.blocked.destroy', $block));
        $this->assertDatabaseMissing('user_blocks', ['id' => $block]);
    }

    public function test_an_administrator_bans_from_a_report_and_it_is_recorded(): void
    {
        $report = $this->report($this->member, $this->other);

        $this->actingAs($this->admin)->put(route('admin.reports.update', $report->id), ['status' => 'open', 'action' => 'ban', 'note' => 'Repeated.'])->assertRedirect();

        $this->assertSame('banned', $this->seat($this->other)->status);
        $this->assertSame('actioned', $report->fresh()->status);
        $this->assertDatabaseHas('moderation_log', ['report_id' => $report->id, 'action' => 'banned', 'actor_id' => $this->admin->id]);
        $this->actingAs($this->admin)->get(route('admin.reports.show', $report->id))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('history', 2)->where('canRemove', false));
    }

    public function test_an_administrator_archives_a_reported_group(): void
    {
        $this->actingAs($this->member)->post(route('groups.report', 'walkers'), ['category' => 'spam']);
        $report = Report::query()->firstOrFail();

        $this->actingAs($this->admin)->put(route('admin.reports.update', $report->id), ['status' => 'actioned', 'action' => 'archive'])->assertRedirect();

        $this->assertSame('archived', $this->group->fresh()->status);
    }

    public function test_the_daily_list_is_sent_only_while_something_waits(): void
    {
        $this->artisan('groups:notify-open-reports')->assertSuccessful();
        Notification::assertNothingSent();

        $report = $this->report($this->member, $this->other);
        $this->artisan('groups:notify-open-reports')->assertSuccessful();
        Notification::assertSentTo($this->admin, OpenReportsDigest::class, fn (OpenReportsDigest $mail) => count($mail->lines) === 1);

        Notification::fake();
        $report->moveTo('closed', $this->admin);
        $this->artisan('groups:notify-open-reports')->assertSuccessful();
        Notification::assertNothingSent();
    }

    public function test_reports_are_limited_in_number(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->actingAs($this->member)->post(route('groups.report', 'walkers'), ['category' => 'spam']);
        }
        $this->actingAs($this->member)->post(route('groups.report', 'walkers'), ['category' => 'spam']);

        $this->assertDatabaseCount('reports', 20);
    }
}
