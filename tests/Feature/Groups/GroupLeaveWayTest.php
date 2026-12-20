<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\User;
use App\Support\Groups\Invitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** What a member is told when they leave depends on how a person gets back into the group. */
class GroupLeaveWayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => false, 'groups.enabled' => true]);
        Role::findOrCreate('resident');
    }

    private function wayFor(array $group): string
    {
        $group = CommunityGroup::create(['name' => 'Painters', 'slug' => 'painters', 'status' => 'active', 'visibility' => 'public', ...$group]);
        $member = User::factory()->create()->assignRole('resident');
        Invitations::recordTerms($member);
        $group->appoint($member, 'member');

        $way = null;
        $this->actingAs($member)->get(route('groups.show', $group->slug))
            ->assertInertia(function (Assert $page) use (&$way) {
                $page->where('canLeave', true);
                $way = $page->toArray()['props']['leaveWay'];
            });

        return $way;
    }

    #[Test]
    public function an_open_group_lets_them_join_again_so_leaving_needs_no_warning(): void
    {
        $this->assertSame('rejoin', $this->wayFor(['admission' => 'open']));
    }

    #[Test]
    public function a_group_that_takes_requests_says_they_would_ask_again(): void
    {
        $this->assertSame('ask', $this->wayFor(['admission' => 'approval']));
    }

    #[Test]
    public function an_invitation_group_says_they_would_need_an_invitation(): void
    {
        $this->assertSame('invite', $this->wayFor(['admission' => 'invitation']));
    }

    #[Test]
    public function an_open_group_that_is_not_listed_publicly_or_is_paused_cannot_be_rejoined_alone(): void
    {
        $this->assertSame('invite', $this->wayFor(['admission' => 'open', 'visibility' => 'listed']));
        $this->assertSame('invite', $this->wayFor(['admission' => 'open', 'slug' => 'paused', 'joins_paused_at' => now()]));
    }
}
