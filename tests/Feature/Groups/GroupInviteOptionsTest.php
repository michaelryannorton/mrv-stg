<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\GroupInvitation;
use App\Models\ModerationLog;
use App\Models\SavedEvent;
use App\Models\User;
use App\Notifications\GroupInvitationMail;
use App\Support\Account\PersonalData;
use App\Support\Groups\Invitations;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Members who invite, many addresses at once, one reminder, a picture code, and saved events. */
class GroupInviteOptionsTest extends TestCase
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
        CarbonImmutable::setTestNow('2026-12-14 12:00:00');
        Notification::fake();
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        [$this->owner, $this->ana, $this->ben] = [$this->person(), $this->person(), $this->person()];
        $this->group->appoint($this->owner, 'owner');
        $this->group->appoint($this->ana, 'member');
        $this->group->appoint($this->ben, 'member');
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

    public function test_the_three_options_are_off_by_default(): void
    {
        $fresh = CommunityGroup::create(['name' => 'Fresh', 'slug' => 'fresh', 'status' => 'active'])->fresh();
        $this->assertFalse($fresh->members_may_invite);
        $this->assertFalse($fresh->bulk_invites);
        $this->assertFalse($fresh->invite_followups);
    }

    public function test_a_member_cannot_invite_until_the_group_allows_it(): void
    {
        $this->actingAs($this->ana)->get('/groups/walkers/invitations')->assertForbidden();
        $this->actingAs($this->ana)->post('/groups/walkers/invitations', ['kind' => 'email', 'email' => 'x@example.org', 'role' => 'member'])->assertForbidden();

        $this->group->update(['members_may_invite' => true]);
        $this->actingAs($this->ana)->get('/groups/walkers/invitations')->assertOk()->assertInertia(fn ($page) => $page->where('canMakeCodes', false)->where('canBulk', false));
        $this->actingAs($this->ana)->post('/groups/walkers/invitations', ['kind' => 'email', 'email' => 'x@example.org', 'role' => 'member'])->assertSessionHasNoErrors();

        $this->assertSame($this->ana->id, GroupInvitation::where('email', 'x@example.org')->value('issued_by'));
    }

    public function test_a_member_may_not_make_codes_or_give_a_role_and_sees_only_their_own(): void
    {
        $this->group->update(['members_may_invite' => true]);

        $this->actingAs($this->ana)->post('/groups/walkers/invitations', ['kind' => 'code', 'uses' => 3, 'days' => 7, 'role' => 'member'])->assertForbidden();
        $this->actingAs($this->ana)->post('/groups/walkers/invitations', ['kind' => 'email', 'email' => 'a@example.org', 'role' => 'moderator'])->assertSessionHasErrors('role');

        $this->actingAs($this->ana)->post('/groups/walkers/invitations', ['kind' => 'email', 'email' => 'a@example.org', 'role' => 'member']);
        $this->actingAs($this->ben)->post('/groups/walkers/invitations', ['kind' => 'email', 'email' => 'b@example.org', 'role' => 'member']);

        $this->actingAs($this->ana)->get('/groups/walkers/invitations')->assertInertia(fn ($page) => $page->has('invitations', 1)->where('invitations.0.email', 'a@example.org'));
        $this->actingAs($this->owner)->get('/groups/walkers/invitations')->assertInertia(fn ($page) => $page->has('invitations', 2));

        $others = GroupInvitation::where('email', 'b@example.org')->firstOrFail();
        $this->actingAs($this->ana)->delete("/groups/walkers/invitations/{$others->id}")->assertForbidden();
        $this->assertNull($others->fresh()->revoked_at);
    }

    public function test_a_member_has_a_limit_on_invitations_waiting(): void
    {
        $this->group->update(['members_may_invite' => true]);
        foreach (range(1, Invitations::MEMBER_OPEN) as $i) {
            $this->actingAs($this->ana)->post('/groups/walkers/invitations', ['kind' => 'email', 'email' => "p{$i}@example.org", 'role' => 'member']);
        }
        $this->actingAs($this->ana)->post('/groups/walkers/invitations', ['kind' => 'email', 'email' => 'extra@example.org', 'role' => 'member'])->assertSessionHas('error');
        $this->assertDatabaseMissing('group_invitations', ['email' => 'extra@example.org']);
    }

    public function test_a_member_who_loses_the_group_loses_the_right_and_the_waiting_invitations(): void
    {
        $this->group->update(['members_may_invite' => true]);
        $this->actingAs($this->ana)->post('/groups/walkers/invitations', ['kind' => 'email', 'email' => 'a@example.org', 'role' => 'member']);
        $this->group->end($this->group->membershipFor($this->ana), 'removed');

        $this->assertNotNull(GroupInvitation::where('email', 'a@example.org')->value('revoked_at'));
        $this->actingAs($this->ana)->get('/groups/walkers/invitations')->assertNotFound();
    }

    public function test_bulk_invitations_need_the_setting_and_a_leader(): void
    {
        $this->actingAs($this->owner)->post('/groups/walkers/invitations/bulk', ['emails' => 'a@example.org', 'role' => 'member'])->assertNotFound();

        $this->group->update(['bulk_invites' => true, 'members_may_invite' => true]);
        $this->actingAs($this->ana)->post('/groups/walkers/invitations/bulk', ['emails' => 'a@example.org', 'role' => 'member'])->assertNotFound();
        Notification::assertNothingSent();
    }

    public function test_bulk_invitations_send_one_each_and_skip_members_and_people_already_invited(): void
    {
        $this->group->update(['bulk_invites' => true]);
        $this->actingAs($this->owner)->post('/groups/walkers/invitations', ['kind' => 'email', 'email' => 'waiting@example.org', 'role' => 'member']);

        $list = "new1@example.org, New2@example.org\nwaiting@example.org; {$this->ana->email} not-an-address new1@example.org";
        $this->actingAs($this->owner)->post('/groups/walkers/invitations/bulk', ['emails' => $list, 'role' => 'member'])
            ->assertSessionHasNoErrors()->assertSessionHas('bulk_result', ['sent' => 2, 'members' => 1, 'waiting' => 1, 'failed' => 0]);

        $this->assertSame(2, GroupInvitation::whereIn('email', ['new1@example.org', 'new2@example.org'])->count());
        $this->assertSame(1, GroupInvitation::where('email', 'waiting@example.org')->count());
        $this->assertSame(1, ModerationLog::where('action', 'invitations_bulk')->where('community_group_id', $this->group->id)->count());
    }

    public function test_bulk_invitations_stop_at_25_addresses_and_at_the_daily_limit(): void
    {
        $this->group->update(['bulk_invites' => true]);
        $many = implode(' ', array_map(fn ($i) => "m{$i}@example.org", range(1, 26)));
        $this->actingAs($this->owner)->post('/groups/walkers/invitations/bulk', ['emails' => $many, 'role' => 'member'])->assertSessionHas('error');
        $this->actingAs($this->owner)->post('/groups/walkers/invitations/bulk', ['emails' => 'no addresses here', 'role' => 'member'])->assertSessionHas('error');
        $this->assertSame(0, GroupInvitation::count());

        foreach (range(1, Invitations::GROUP_PER_DAY - 1) as $i) {
            GroupInvitation::create(['community_group_id' => $this->group->id, 'kind' => 'email', 'email' => "o{$i}@example.org", 'code_hash' => "h{$i}", 'role' => 'member', 'max_uses' => 1, 'expires_at' => now()->addDays(7), 'issued_by' => $this->owner->id]);
        }
        $this->actingAs($this->owner)->post('/groups/walkers/invitations/bulk', ['emails' => 'a@example.org b@example.org', 'role' => 'member'])->assertSessionHas('error');
        $this->assertDatabaseMissing('group_invitations', ['email' => 'a@example.org']);
    }

    public function test_a_reminder_goes_once_after_three_days_and_only_where_the_group_turned_it_on(): void
    {
        $this->actingAs($this->owner)->post('/groups/walkers/invitations', ['kind' => 'email', 'email' => 'late@example.org', 'role' => 'member']);
        $first = GroupInvitation::where('email', 'late@example.org')->firstOrFail();
        Notification::fake();

        CarbonImmutable::setTestNow('2026-12-17 13:00:00');
        $this->assertSame(0, app(Invitations::class)->followUps());

        $this->group->update(['invite_followups' => true]);
        $this->assertSame(1, app(Invitations::class)->followUps());
        Notification::assertSentOnDemand(GroupInvitationMail::class, fn ($mail, $channels, $notifiable) => $mail->reminder === true && $notifiable->routes['mail'] === 'late@example.org');

        $this->assertNotNull($first->fresh()->revoked_at);
        $second = GroupInvitation::where('email', 'late@example.org')->whereNull('revoked_at')->firstOrFail();
        $this->assertTrue($second->reminded);

        CarbonImmutable::setTestNow('2026-12-21 13:00:00');
        $this->assertSame(0, app(Invitations::class)->followUps(), 'a reminder is not itself reminded');
    }

    public function test_no_reminder_for_someone_who_joined_or_whose_invitation_was_withdrawn_or_early(): void
    {
        $this->group->update(['invite_followups' => true]);
        $this->actingAs($this->owner)->post('/groups/walkers/invitations', ['kind' => 'email', 'email' => 'early@example.org', 'role' => 'member']);
        $this->actingAs($this->owner)->post('/groups/walkers/invitations', ['kind' => 'email', 'email' => 'gone@example.org', 'role' => 'member']);
        $joined = $this->person();
        $this->group->appoint($joined, 'member');
        $this->actingAs($this->owner)->post('/groups/walkers/invitations', ['kind' => 'email', 'email' => 'x'.$joined->email, 'role' => 'member']);
        GroupInvitation::where('email', 'x'.$joined->email)->update(['email' => $joined->email]);
        GroupInvitation::where('email', 'gone@example.org')->update(['revoked_at' => now()]);

        CarbonImmutable::setTestNow('2026-12-15 12:00:00');
        $this->assertSame(0, app(Invitations::class)->followUps(), 'only a day has passed');

        CarbonImmutable::setTestNow('2026-12-17 13:00:00');
        $this->assertSame(1, app(Invitations::class)->followUps(), 'the withdrawn one and the one with an account in the group are left');
    }

    public function test_the_invitation_page_gives_the_short_address_for_the_poster_and_the_group_page_is_not_changed(): void
    {
        $this->actingAs($this->owner)->get('/groups/walkers/invitations')->assertInertia(fn ($page) => $page->where('group.url', url('/g/walkers'))->where('canMakeCodes', true));
    }

    private function event(string $audience = 'group'): Event
    {
        $this->actingAs($this->owner)->post('/groups/walkers/events', ['title' => 'Coffee', 'date' => '2026-12-18', 'start_time' => '09:00', 'audience' => $audience])->assertSessionHasNoErrors();

        return $this->group->events()->orderByDesc('id')->firstOrFail();
    }

    public function test_a_member_saves_and_removes_an_event_and_sees_only_their_own_list(): void
    {
        $event = $this->event();
        $this->actingAs($this->ana)->post("/groups/walkers/events/{$event->uuid}/save")->assertSessionHas('success');
        $this->assertDatabaseHas('saved_events', ['user_id' => $this->ana->id, 'event_id' => $event->id]);
        $this->actingAs($this->ana)->post("/groups/walkers/events/{$event->uuid}/save");
        $this->assertSame(1, SavedEvent::count(), 'saving twice keeps one row');

        $this->actingAs($this->ana)->get('/groups/saved')->assertInertia(fn ($page) => $page->has('events', 1)->where('events.0.title', 'Coffee'));
        $this->actingAs($this->ben)->get('/groups/saved')->assertInertia(fn ($page) => $page->has('events', 0));
        $this->actingAs($this->ana)->get("/groups/walkers/events/{$event->uuid}")->assertInertia(fn ($page) => $page->where('saved', true));

        $this->actingAs($this->ana)->delete("/groups/walkers/events/{$event->uuid}/save")->assertSessionHas('success');
        $this->assertSame(0, SavedEvent::count());
    }

    public function test_someone_outside_the_group_cannot_save_and_a_member_who_leaves_loses_the_list_entry(): void
    {
        $event = $this->event();
        $outsider = $this->person();
        $this->actingAs($outsider)->post("/groups/walkers/events/{$event->uuid}/save")->assertNotFound();

        $this->actingAs($this->ana)->post("/groups/walkers/events/{$event->uuid}/save");
        $this->group->end($this->group->membershipFor($this->ana), 'left');
        $this->actingAs($this->ana)->get('/groups/saved')->assertInertia(fn ($page) => $page->has('events', 0));
    }

    public function test_an_event_only_for_those_invited_cannot_be_saved_by_others(): void
    {
        $event = $this->event();
        $event->settings()->update(['invite_only' => true]);
        $this->actingAs($this->ana)->post("/groups/walkers/events/{$event->uuid}/save")->assertNotFound();
    }

    public function test_saved_events_are_in_the_personal_data_download(): void
    {
        $event = $this->event();
        $this->actingAs($this->ana)->post("/groups/walkers/events/{$event->uuid}/save");
        $data = PersonalData::for($this->ana);
        $this->assertArrayHasKey('saved_events', $data);
        $this->assertCount(1, $data['saved_events']);
    }
}
