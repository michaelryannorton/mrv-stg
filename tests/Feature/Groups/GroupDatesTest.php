<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\User;
use App\Notifications\GroupInvitationMail;
use App\Support\Groups\Invitations;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Stored times are UTC. A date shown to a person is the Pacific date, also in the evening, when the two differ. */
class GroupDatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_dates_are_pacific_dates_in_the_evening(): void
    {
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        // 11 pm on December 13 in the Mojave.
        CarbonImmutable::setTestNow('2026-12-14 07:00:00');
        Notification::fake();
        $group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        [$admin, $owner, $member, $other] = [$this->person('administrator'), $this->person(), $this->person(), $this->person()];
        $group->appoint($owner, 'owner');
        $group->appoint($member, 'member');
        $group->appoint($other, 'member');

        // About another member, so the group's leaders see it as well as the administrators.
        $seat = $group->membershipFor($other)->id;
        $this->actingAs($member)->post(route('groups.members.report', ['walkers', $seat]), ['category' => 'harassment'])->assertSessionHas('success');
        $this->actingAs($owner)->post('/groups/walkers/invitations', ['kind' => 'email', 'email' => 'friend@example.org', 'role' => 'member'])->assertSessionHasNoErrors();

        $this->actingAs($owner)->get('/groups/walkers/invitations')
            ->assertInertia(fn (Assert $page) => $page->where('invitations.0.expires', 'Dec 20, 2026'));
        $this->actingAs($owner)->get('/groups/walkers/members')
            ->assertInertia(fn (Assert $page) => $page->where('members.0.joined', 'Dec 13, 2026'));
        $this->actingAs($owner)->get('/groups/walkers/reports')
            ->assertInertia(fn (Assert $page) => $page->where('reports.0.made', 'Dec 13, 2026'));
        $this->actingAs($admin)->get(route('admin.reports.index'))
            ->assertInertia(fn (Assert $page) => $page->where('reports.0.made', 'Dec 13, 2026'));
        Notification::assertSentOnDemand(GroupInvitationMail::class, function (GroupInvitationMail $mail, array $channels, object $to) {
            return str_contains(implode(' ', $mail->toMail($to)->outroLines), 'December 20, 2026');
        });
        CarbonImmutable::setTestNow();
    }

    private function person(string $role = 'resident'): User
    {
        $user = User::factory()->create()->assignRole($role);
        Invitations::recordTerms($user);

        return $user;
    }
}
