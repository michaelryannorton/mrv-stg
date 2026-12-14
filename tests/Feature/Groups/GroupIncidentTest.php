<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupMessage;
use App\Models\GroupNotice;
use App\Models\ModerationLog;
use App\Models\Report;
use App\Models\User;
use App\Support\Account\Suspension;
use App\Support\Groups\Invitations;
use App\Support\Groups\PublicHosts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GroupIncidentTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $admin;

    private User $owner;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['administrator', 'resident'] as $role) {
            Role::findOrCreate($role);
        }
        config(['app.invite_only' => false, 'groups.enabled' => true]);
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        $this->admin = User::factory()->create()->assignRole('administrator');
        $this->owner = $this->person('owner');
        $this->member = $this->person('member');
    }

    private function person(string $role): User
    {
        $user = User::factory()->create()->assignRole('resident');
        Invitations::recordTerms($user);
        $this->group->appoint($user, $role);

        return $user;
    }

    private function announce(User $as)
    {
        return $this->actingAs($as)->post('/groups/walkers/announce', ['subject' => 'Walk moved', 'body' => 'Meet at the other gate.']);
    }

    public function test_a_suspended_account_is_kept_but_cannot_be_used_until_it_is_lifted(): void
    {
        $this->actingAs($this->member)->get('/groups/walkers')->assertOk();

        $this->actingAs($this->admin)->post("/admin/users/{$this->member->id}/suspend", ['reason' => 'Looking into a report'])
            ->assertSessionHas('success');

        $member = $this->member->fresh();
        $this->assertTrue($member->isSuspended());
        $this->assertNotNull($this->group->membershipFor($member), 'Nothing of theirs is deleted.');
        $this->assertTrue(ModerationLog::where('action', 'account_suspended')->where('target_user_id', $member->id)->exists());

        // A session that was already open ends on its next request.
        $this->actingAs($member)->get('/groups/walkers')->assertRedirect('/login');
        $this->assertGuest();
        $this->post('/login', ['email' => $member->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($this->admin)->delete("/admin/users/{$member->id}/suspend")->assertSessionHas('success');
        auth()->logout();
        $this->post('/login', ['email' => $member->email, 'password' => 'password'])->assertSessionHasNoErrors();
        $this->assertAuthenticated();
    }

    public function test_their_codes_name_and_messages_stop_and_administrators_cannot_be_suspended(): void
    {
        $code = app(Invitations::class)->code($this->group, $this->owner, 5, 7, 'member');
        $invitation = $this->group->invitations()->latest('id')->firstOrFail();
        $this->group->activeMemberships()->where('user_id', $this->owner->id)->update(['named_publicly' => true]);
        $this->announce($this->owner)->assertSessionHas('success');
        $this->assertNotEmpty($code);
        $this->assertCount(1, PublicHosts::ofGroup($this->group));

        Suspension::suspend($this->owner, $this->admin);

        $this->assertFalse($invitation->fresh()->isUsable());
        $this->assertSame([], PublicHosts::ofGroup($this->group));
        $this->assertSame(0, GroupNotice::whereNull('outcome')->count());

        Suspension::lift($this->owner->fresh(), $this->admin);
        $this->assertTrue($invitation->fresh()->isUsable());

        $this->actingAs($this->admin)->post("/admin/users/{$this->admin->id}/suspend")->assertNotFound();
        $this->actingAs($this->member)->post("/admin/users/{$this->owner->id}/suspend")->assertForbidden();
    }

    public function test_pausing_announcements_refuses_new_ones_and_drops_email_not_yet_sent(): void
    {
        $this->announce($this->owner)->assertSessionHas('success');
        $this->assertGreaterThan(0, GroupNotice::whereNull('outcome')->count());

        $this->actingAs($this->member)->put('/groups/walkers/moderation/pause', ['what' => 'messages', 'on' => true])->assertForbidden();
        $this->actingAs($this->owner)->put('/groups/walkers/moderation/pause', ['what' => 'messages', 'on' => true])->assertSessionHasNoErrors();

        $this->assertSame(0, GroupNotice::whereNull('outcome')->count());
        $this->announce($this->owner)->assertSessionHasErrors('body');
        $this->announce($this->admin)->assertSessionHasErrors('body');
        $this->assertSame(1, GroupMessage::count());
        $this->actingAs($this->owner)->get('/groups/walkers/announce')->assertRedirect('/groups/walkers')->assertSessionHas('error');

        $this->actingAs($this->owner)->put('/groups/walkers/moderation/pause', ['what' => 'messages', 'on' => false]);
        $this->announce($this->owner)->assertSessionHas('success');
    }

    public function test_an_administrator_can_suspend_the_person_a_report_is_about(): void
    {
        $report = Report::create([
            'community_group_id' => $this->group->id, 'reporter_id' => $this->owner->id, 'subject_user_id' => $this->member->id,
            'subject_type' => 'member', 'subject_id' => $this->member->id, 'category' => 'harassment', 'status' => 'open',
            'admin_only' => false, 'snapshot' => [],
        ]);
        $this->actingAs($this->admin)->get("/admin/reports/{$report->id}")->assertInertia(fn (Assert $page) => $page->where('canSuspend', true));

        $this->actingAs($this->admin)->put("/admin/reports/{$report->id}", ['status' => 'under_review', 'action' => 'suspend', 'note' => 'While I look'])
            ->assertSessionHasNoErrors();

        $this->assertSame('While I look', $this->member->fresh()->suspended_reason);
        $this->assertSame('actioned', $report->fresh()->status);
        $this->actingAs($this->admin)->get("/admin/reports/{$report->id}")->assertInertia(fn (Assert $page) => $page->where('canSuspend', false));
    }
}
