<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupNotice;
use App\Models\User;
use App\Notifications\GroupMessageMail;
use App\Support\Groups\GroupNotices;
use App\Support\Groups\Invitations;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** A new member is sent the group's welcome message by email, once. */
class GroupWelcomeTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        CarbonImmutable::setTestNow('2026-12-14 12:00:00');
        Notification::fake();
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active', 'welcome_message' => 'Glad you are here. We meet at the trailhead.']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function person(): User
    {
        $user = User::factory()->create()->assignRole('resident');
        Invitations::recordTerms($user);

        return $user;
    }

    /** @return list<GroupMessageMail> what this person was sent, after one run */
    private function sentTo(User $user): array
    {
        GroupNotices::send();

        return Notification::sent($user, GroupMessageMail::class)->all();
    }

    public function test_a_new_member_is_sent_the_welcome_in_the_leaders_words(): void
    {
        $ana = $this->person();
        $this->group->appoint($ana, 'member');

        $mails = $this->sentTo($ana);

        $this->assertCount(1, $mails);
        $this->assertTrue($mails[0]->welcome);
        $this->assertSame('Glad you are here. We meet at the trailhead.', $mails[0]->body);
        $message = $mails[0]->toMail($ana);
        $this->assertSame('Welcome to Walkers', $message->subject);
        $this->assertStringContainsString('We meet at the trailhead.', (string) $message->render());
        // A second run sends nothing more.
        $this->assertCount(1, $this->sentTo($ana));
        $this->assertSame(1, GroupNotice::where('kind', 'welcome')->where('outcome', 'sent')->count());
    }

    public function test_it_goes_once_even_when_the_member_is_given_a_new_role(): void
    {
        $ana = $this->person();
        $this->group->appoint($ana, 'member');
        $this->group->appoint($ana, 'moderator');

        $this->assertSame(1, GroupNotice::where('kind', 'welcome')->count());
    }

    public function test_leaders_are_not_sent_it(): void
    {
        $owner = $this->person();
        $this->group->appoint($owner, 'owner');

        $this->assertSame(0, GroupNotice::count());
    }

    public function test_no_welcome_is_sent_when_the_group_has_none_or_is_not_open(): void
    {
        $this->group->update(['welcome_message' => null]);
        $this->group->appoint($this->person(), 'member');
        $this->group->update(['welcome_message' => 'Hello', 'status' => 'draft']);
        $this->group->appoint($this->person(), 'member');

        $this->assertSame(0, GroupNotice::count());
    }

    public function test_it_is_not_sent_to_someone_who_turned_off_what_organizers_send_or_who_has_left(): void
    {
        [$quiet, $gone, $off] = [$this->person(), $this->person(), $this->person()];
        foreach ([$quiet, $gone, $off] as $user) {
            $this->group->appoint($user, 'member');
        }
        $this->group->membershipFor($quiet)->update(['announcement_email' => false]);
        $this->group->end($this->group->membershipFor($gone), 'left');
        $off->profile()->create(['event_email' => false]);

        foreach ([$quiet, $gone, $off] as $user) {
            $this->assertSame([], $this->sentTo($user));
        }
    }

    public function test_it_uses_the_words_as_they_stand_when_it_goes_and_is_dropped_when_old(): void
    {
        [$ana, $ben] = [$this->person(), $this->person()];
        $this->group->appoint($ana, 'member');
        $this->group->update(['welcome_message' => 'Updated welcome.']);
        $this->assertSame('Updated welcome.', $this->sentTo($ana)[0]->body);

        $this->group->appoint($ben, 'member');
        CarbonImmutable::setTestNow('2026-12-23 12:00:00');
        $this->assertSame([], $this->sentTo($ben));
    }

    public function test_someone_who_leaves_and_joins_again_is_welcomed_again(): void
    {
        $ana = $this->person();
        $this->group->appoint($ana, 'member');
        $this->group->end($this->group->membershipFor($ana), 'left');
        $this->group->appoint($ana, 'member');

        $this->assertSame(2, GroupNotice::where('kind', 'welcome')->where('user_id', $ana->id)->count());
    }
}
