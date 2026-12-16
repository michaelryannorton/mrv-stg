<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupMembership;
use App\Models\GroupMessage;
use App\Models\GroupNotice;
use App\Models\User;
use App\Support\Groups\Conversations;
use App\Support\Groups\GroupClosing;
use App\Support\Groups\Invitations;
use App\Support\Groups\MemberActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Closing a group with notice, leadership titles and who counts as inactive. */
class GroupClosingTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    private User $coOrganizer;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        Notification::fake();
        Role::findOrCreate('resident');
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        [$this->owner, $this->coOrganizer, $this->member] = [$this->person('owner'), $this->person('co_organizer'), $this->person('member')];
    }

    private function person(string $role): User
    {
        $user = User::factory()->create()->assignRole('resident');
        Invitations::recordTerms($user);
        $this->group->appoint($user, $role);

        return $user;
    }

    private function day(int $ahead): string
    {
        return now('America/Los_Angeles')->addDays($ahead)->toDateString();
    }

    public function test_the_owner_sets_a_closing_day_and_members_are_told(): void
    {
        $this->actingAs($this->owner)->post('/groups/walkers/closing', ['day' => $this->day(20), 'note' => 'Thank you all.'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $group = $this->group->fresh();
        $this->assertNotNull($group->closing_at);
        $message = GroupMessage::sole();
        $this->assertStringContainsString('will close on', $message->subject);
        $this->assertStringContainsString('Thank you all.', $message->body);
        $this->assertSame(2, GroupNotice::where('group_message_id', $message->id)->count());
        $this->actingAs($this->member)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->where('groupFrame.closing', fn ($day) => str_contains($day, (string) now()->addDays(20)->year)));
    }

    public function test_a_day_less_than_two_weeks_ahead_or_too_far_off_is_refused_and_only_the_owner_may_set_it(): void
    {
        $this->actingAs($this->owner)->post('/groups/walkers/closing', ['day' => $this->day(5)])->assertSessionHasErrors('day');
        $this->actingAs($this->owner)->post('/groups/walkers/closing', ['day' => $this->day(400)])->assertSessionHasErrors('day');
        $this->actingAs($this->coOrganizer)->post('/groups/walkers/closing', ['day' => $this->day(20)])->assertForbidden();
        $this->actingAs($this->member)->post('/groups/walkers/closing', ['day' => $this->day(20)])->assertForbidden();

        $this->assertNull($this->group->fresh()->closing_at);
        $this->assertSame(0, GroupMessage::count());
    }

    public function test_keeping_the_group_open_withdraws_the_day_and_says_so(): void
    {
        $this->actingAs($this->owner)->post('/groups/walkers/closing', ['day' => $this->day(20)]);
        $this->actingAs($this->owner)->delete('/groups/walkers/closing')->assertSessionHas('success');

        $this->assertNull($this->group->fresh()->closing_at);
        $this->assertSame(2, GroupMessage::count());
        $this->assertSame('Walkers will stay open', GroupMessage::orderByDesc('id')->first()->subject);
    }

    public function test_a_week_before_and_on_the_day_the_members_are_told_and_the_group_is_archived(): void
    {
        $this->actingAs($this->owner)->post('/groups/walkers/closing', ['day' => $this->day(20)]);
        GroupClosing::run();
        $this->assertSame(1, GroupMessage::count());

        $this->travel(14)->days();
        GroupClosing::run();
        GroupClosing::run();
        $this->assertSame(2, GroupMessage::count());
        $this->assertSame('active', $this->group->fresh()->status);

        $this->travel(7)->days();
        GroupClosing::run();
        GroupClosing::run();
        $this->assertSame('archived', $this->group->fresh()->status);
        $this->assertSame(3, GroupMessage::count());
        $this->assertFalse(Conversations::mayPost($this->group->fresh(), null, $this->member));
    }

    public function test_the_owner_names_a_title_that_gives_no_access(): void
    {
        $membership = GroupMembership::where('user_id', $this->member->id)->firstOrFail();

        $this->actingAs($this->coOrganizer)->put("/groups/walkers/members/{$membership->id}/title", ['title' => 'Treasurer'])->assertForbidden();
        $this->actingAs($this->owner)->put("/groups/walkers/members/{$membership->id}/title", ['title' => str_repeat('x', 61)])->assertSessionHasErrors('title');
        $this->actingAs($this->owner)->put("/groups/walkers/members/{$membership->id}/title", ['title' => ' Treasurer '])->assertSessionHas('success');

        $this->assertSame('Treasurer', $membership->fresh()->title);
        $this->assertSame('member', $membership->fresh()->role);
        $this->actingAs($this->member)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->where('members', fn ($members) => collect($members)->contains('title', 'Treasurer')));

        $this->actingAs($this->owner)->put("/groups/walkers/members/{$membership->id}/title", ['title' => ''])->assertSessionHas('success');
        $this->assertNull($membership->fresh()->title);
    }

    public function test_a_member_who_has_taken_part_in_ninety_days_is_not_inactive(): void
    {
        $quiet = $this->person('member');
        $writer = $this->person('member');
        GroupMembership::whereIn('user_id', [$quiet->id, $writer->id, $this->member->id])->update(['joined_at' => now()->subDays(200)]);
        Conversations::start($this->group, null, $writer, ['title' => 'Parking', 'body' => 'By the library?']);

        $inactive = MemberActivity::inactiveUserIds($this->group);

        $this->assertContains($quiet->id, $inactive);
        $this->assertContains($this->member->id, $inactive);
        $this->assertNotContains($writer->id, $inactive);
        $this->assertNotContains($this->owner->id, $inactive);

        $this->actingAs($this->owner)->get('/groups/walkers/members')->assertInertia(fn (Assert $page) => $page
            ->where('members', fn ($members) => collect($members)->firstWhere('name', $quiet->name)['inactive'] === true
                && collect($members)->firstWhere('name', $writer->name)['inactive'] === false));
    }
}
