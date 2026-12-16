<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupMembership;
use App\Models\Report;
use App\Models\User;
use App\Support\Groups\Invitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** What a member says about themselves inside one group. */
class GroupProfileTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    private User $ana;

    private User $ben;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        Notification::fake();
        Role::findOrCreate('resident');
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active', 'visibility' => 'public']);
        [$this->owner, $this->ana, $this->ben] = [$this->person('owner'), $this->person('member'), $this->person('member')];
    }

    private function person(string $role): User
    {
        $user = User::factory()->create()->assignRole('resident');
        Invitations::recordTerms($user);
        $this->group->appoint($user, $role);

        return $user;
    }

    public function test_a_member_saves_a_name_a_tag_and_an_introduction_and_other_members_see_them(): void
    {
        $this->actingAs($this->ana)->get('/groups/walkers/profile')->assertOk();
        $this->actingAs($this->ana)->put('/groups/walkers/profile', ['nickname' => ' Mimi ', 'member_tag' => 'new to hiking', 'introduction' => "Hello,\nI am new."])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $mine = GroupMembership::where('user_id', $this->ana->id)->firstOrFail();
        $this->assertSame('Mimi', $mine->nickname);

        $this->actingAs($this->ben)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->where('members', function ($members) {
            $row = collect($members)->firstWhere('name', $this->ana->name);

            return $row['nickname'] === 'Mimi' && $row['tag'] === 'new to hiking' && $row['introduction'] === "Hello,\nI am new.";
        }));
    }

    public function test_the_fields_are_limited_and_empty_ones_are_cleared(): void
    {
        $this->actingAs($this->ana)->put('/groups/walkers/profile', ['nickname' => str_repeat('n', 41)])->assertSessionHasErrors('nickname');
        $this->actingAs($this->ana)->put('/groups/walkers/profile', ['introduction' => str_repeat('i', 501)])->assertSessionHasErrors('introduction');
        $this->actingAs($this->ana)->put('/groups/walkers/profile', ['member_tag' => str_repeat('t', 31)])->assertSessionHasErrors('member_tag');

        $this->actingAs($this->ana)->put('/groups/walkers/profile', ['nickname' => 'Mimi']);
        $this->actingAs($this->ana)->put('/groups/walkers/profile', ['nickname' => '  ', 'introduction' => '', 'member_tag' => ''])->assertSessionHasNoErrors();
        $this->assertNull(GroupMembership::where('user_id', $this->ana->id)->firstOrFail()->nickname);
    }

    public function test_only_a_member_has_a_profile_and_it_is_not_in_the_public_pages(): void
    {
        $outsider = User::factory()->create()->assignRole('resident');
        Invitations::recordTerms($outsider);

        $this->actingAs($outsider)->get('/groups/walkers/profile')->assertNotFound();
        $this->actingAs($outsider)->put('/groups/walkers/profile', ['nickname' => 'x'])->assertNotFound();

        $this->actingAs($this->ana)->put('/groups/walkers/profile', ['nickname' => 'SecretNick', 'introduction' => 'SecretWords', 'member_tag' => 'SecretTag']);
        foreach (['/groups/walkers?view=public', '/groups'] as $address) {
            $content = $this->actingAs($outsider)->get($address)->getContent();
            foreach (['SecretNick', 'SecretWords', 'SecretTag'] as $text) {
                $this->assertStringNotContainsString($text, $content, $address);
            }
        }
    }

    public function test_leaving_clears_what_was_said_and_a_report_keeps_a_copy(): void
    {
        $this->actingAs($this->ana)->put('/groups/walkers/profile', ['nickname' => 'Mimi', 'introduction' => 'Hello', 'member_tag' => 'tag']);
        $membership = GroupMembership::where('user_id', $this->ana->id)->firstOrFail();
        $this->actingAs($this->ben)->post("/groups/walkers/members/{$membership->id}/report", ['category' => 'spam'])->assertSessionHas('success');
        $snapshot = Report::firstOrFail()->snapshot;
        $this->assertSame('Mimi', $snapshot['nickname']);
        $this->assertSame('Hello', $snapshot['introduction']);

        $this->actingAs($this->ana)->post('/groups/walkers/leave');

        $left = $membership->fresh();
        $this->assertNull($left->nickname);
        $this->assertNull($left->introduction);
        $this->assertNull($left->member_tag);
        $this->assertSame('Mimi', Report::firstOrFail()->snapshot['nickname']);
    }

    public function test_an_administrators_clearing_of_a_reported_profile_clears_the_group_profile_too(): void
    {
        Role::findOrCreate('administrator');
        $admin = User::factory()->create()->assignRole('administrator');
        $this->ana->profile()->firstOrCreate(['user_id' => $this->ana->id], ['bio' => 'About me']);
        $this->actingAs($this->ana)->put('/groups/walkers/profile', ['nickname' => 'Mimi', 'introduction' => 'Hello', 'member_tag' => 'tag']);
        $membership = GroupMembership::where('user_id', $this->ana->id)->firstOrFail();
        $this->actingAs($this->ben)->post("/groups/walkers/members/{$membership->id}/report", ['category' => 'spam']);
        $report = Report::firstOrFail();

        $this->actingAs($admin)->put("/admin/reports/{$report->id}", ['status' => 'actioned', 'action' => 'clear_profile'])->assertSessionHasNoErrors();

        $this->assertNull($membership->fresh()->nickname);
        $this->assertNull($membership->fresh()->introduction);
    }

    public function test_the_persons_own_file_holds_what_they_said(): void
    {
        $this->actingAs($this->ana)->put('/groups/walkers/profile', ['nickname' => 'Mimi', 'introduction' => 'Hello there', 'member_tag' => 'tagged']);
        $this->actingAs($this->ana)->post('/settings/data', ['current_password' => 'password'])->assertSessionHasNoErrors();

        $data = json_decode($this->actingAs($this->ana)->get('/settings/data')->assertOk()->getContent(), true);
        $this->assertSame('Mimi', $data['group_memberships'][0]['nickname']);
        $this->assertSame('Hello there', $data['group_memberships'][0]['introduction']);
        $this->assertSame('tagged', $data['group_memberships'][0]['member_tag']);
    }
}
