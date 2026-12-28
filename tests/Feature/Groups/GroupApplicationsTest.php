<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupApplication;
use App\Models\GroupApplicationEvent;
use App\Models\GroupNotice;
use App\Models\ModerationLog;
use App\Models\User;
use App\Notifications\GroupApplicationMail;
use App\Support\Emails\EmailPreview;
use App\Support\Groups\Applications;
use App\Support\Groups\EventQuestions;
use App\Support\Groups\GroupNotices;
use App\Support\Groups\Invitations;
use App\Support\Groups\LeaderWaiting;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The leaders' side of requests to join: reading them, approving and declining one or many, and the email about them. */
class GroupApplicationsTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => false, 'groups.enabled' => true]);
        CarbonImmutable::setTestNow('2026-12-18 12:00:00');
        Notification::fake();
        foreach (['administrator', 'resident'] as $role) {
            Role::findOrCreate($role);
        }
        $this->group = CommunityGroup::create([
            'name' => 'Painters', 'slug' => 'painters', 'status' => 'active', 'visibility' => 'public', 'admission' => 'approval',
            'join_questions' => EventQuestions::clean([['label' => 'What do you paint?', 'kind' => 'text', 'required' => true]]),
        ]);
        $this->owner = $this->person('Olive Owner', 'owner');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function person(string $name = 'Newcomer', ?string $role = null): User
    {
        $user = User::factory()->create(['name' => $name])->assignRole('resident');
        Invitations::recordTerms($user);
        if ($role !== null) {
            $this->group->appoint($user, $role);
        }

        return $user;
    }

    /** A person who has asked to join, with an answer. */
    private function asked(string $name = 'Newcomer'): GroupApplication
    {
        $user = $this->person($name);
        $id = $this->group->fresh()->join_questions[0]['id'];
        Applications::submit($this->group->fresh(), $user, [$id => 'Desert skies'], 'Glad to find you.', true);

        return GroupApplication::where('user_id', $user->id)->latest('id')->firstOrFail();
    }

    public function test_those_who_decide_open_the_screen_and_others_do_not(): void
    {
        $this->asked('Nina Newcomer');
        $coorganizer = $this->person('Co', 'co_organizer');
        $moderator = $this->person('Mo', 'moderator');
        $member = $this->person('Mem', 'member');
        $admin = User::factory()->create()->assignRole('administrator');

        foreach ([$this->owner, $coorganizer, $moderator, $admin] as $leader) {
            $this->actingAs($leader)->get('/groups/painters/applications')->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component('groups/applications')
                ->where('total', 1)
                ->where('requests.0.name', 'Nina Newcomer')
                ->where('requests.0.answers.0.question', 'What do you paint?')
                ->where('requests.0.answers.0.answer', 'Desert skies')
                ->where('requests.0.note', 'Glad to find you.'));
        }
        $this->actingAs($member)->get('/groups/painters/applications')->assertForbidden();
        $this->actingAs($this->person('Outsider'))->get('/groups/painters/applications')->assertNotFound();
        auth()->logout();
        $this->post('/groups/painters/applications/approve', ['ids' => [1]])->assertRedirect('/login');
    }

    public function test_requests_come_oldest_first_fifty_to_a_page_and_every_waiting_id_is_sent(): void
    {
        $first = $this->asked('First');
        CarbonImmutable::setTestNow('2026-12-18 13:00:00');
        foreach (range(1, 54) as $number) {
            $this->asked("Person {$number}");
        }

        $this->actingAs($this->owner)->get('/groups/painters/applications')->assertInertia(fn (Assert $page) => $page
            ->where('total', 55)
            ->has('requests', 50)
            ->where('requests.0.id', $first->id)
            ->has('ids', 55)
            ->where('page.last', 2));
        $this->actingAs($this->owner)->get('/groups/painters/applications?page=2')->assertInertia(fn (Assert $page) => $page->has('requests', 5));
    }

    public function test_the_screen_says_whether_the_person_was_ever_in_the_group_without_the_reason(): void
    {
        $application = $this->asked('Returning');
        $membership = $this->group->appoint($application->user, 'member');
        $this->group->end($membership, 'left');
        // Asking again after leaving.
        $application = $this->asked('Other');
        $user = $this->person('Back');
        $joined = $this->group->appoint($user, 'member');
        $this->group->end($joined, 'left');
        Applications::submit($this->group->fresh(), $user, [$this->group->join_questions[0]['id'] => 'Skies'], null, true);

        $this->actingAs($this->owner)->get('/groups/painters/applications')->assertInertia(fn (Assert $page) => $page
            ->where('requests', fn ($requests) => collect($requests)->firstWhere('name', 'Back')['before']['status'] === 'left'
                && collect($requests)->firstWhere('name', 'Other')['before'] === null)
            ->missing('requests.0.before.reason'));
    }

    public function test_approving_makes_a_member_and_keeps_how_they_came_in(): void
    {
        $application = $this->asked();
        $application->user->roles()->detach();

        $this->actingAs($this->owner)->postJson('/groups/painters/applications/approve', ['ids' => [$application->id]])
            ->assertOk()->assertJson(['done' => 1, 'skipped' => 0, 'waiting' => 0]);

        $membership = $this->group->membershipFor($application->user);
        $this->assertSame('member', $membership->role);
        $this->assertSame($application->id, $membership->group_application_id);
        $this->assertTrue($application->user->fresh()->hasRole('resident'));
        $application->refresh();
        $this->assertSame('approved', $application->status);
        $this->assertSame($this->owner->id, $application->decided_by_user_id);
        $this->assertNotNull($application->decided_at);
        $this->assertNull($application->answers_hidden_at);
        $this->assertSame(['submitted', 'approved'], GroupApplicationEvent::where('group_application_id', $application->id)->orderBy('id')->pluck('kind')->all());
        $this->assertFalse((bool) GroupApplicationEvent::where('kind', 'approved')->first()->batch);
        $this->assertSame(1, ModerationLog::where('action', 'application_approved')->where('target_user_id', $application->user_id)->count());
    }

    public function test_a_moderator_can_decide_and_a_pause_on_new_members_does_not_stop_it(): void
    {
        $moderator = $this->person('Mo', 'moderator');
        $application = $this->asked();
        $this->group->update(['joins_paused_at' => now()]);

        $this->actingAs($moderator)->postJson('/groups/painters/applications/approve', ['ids' => [$application->id]])->assertOk()->assertJson(['done' => 1]);
        $this->assertNotNull($this->group->membershipFor($application->user));
    }

    public function test_people_who_can_no_longer_be_admitted_are_skipped_and_counted(): void
    {
        $banned = $this->asked('Banned');
        $suspended = $this->asked('Suspended');
        $already = $this->asked('Already');
        $fine = $this->asked('Fine');
        $this->group->memberships()->create(['user_id' => $banned->user_id, 'role' => 'member', 'status' => 'banned', 'joined_at' => now()]);
        $suspended->user->forceFill(['suspended_at' => now()])->save();
        $this->group->appoint($already->user, 'member');

        $this->actingAs($this->owner)->postJson('/groups/painters/applications/approve', ['ids' => [$banned->id, $suspended->id, $already->id, $fine->id]])
            ->assertOk()->assertJson(['done' => 1, 'skipped' => 2]);

        // An invitation or an approval elsewhere had already closed the request of someone who is in.
        $this->assertSame('superseded', $already->fresh()->status);
        $this->assertSame('pending', $banned->fresh()->status);
        $this->assertSame('pending', $suspended->fresh()->status);
        $this->assertNotNull($this->group->membershipFor($fine->user));
    }

    public function test_declining_hides_the_answers_keeps_them_and_tells_the_person_without_naming_a_leader(): void
    {
        $application = $this->asked();

        $this->actingAs($this->owner)->postJson('/groups/painters/applications/decline', ['ids' => [$application->id], 'message' => '  Not a fit just now.  '])
            ->assertOk()->assertJson(['done' => 1]);

        $application->refresh();
        $this->assertSame('declined', $application->status);
        $this->assertSame('Not a fit just now.', $application->decline_message);
        $this->assertNotNull($application->answers_hidden_at);
        $this->assertSame('Desert skies', $application->answers[0]['answer']);
        $this->assertNull($this->group->membershipFor($application->user));
        $this->assertSame(1, ModerationLog::where('action', 'application_declined')->count());

        GroupNotices::send();
        Notification::assertSentTo($application->user, GroupApplicationMail::class, function (GroupApplicationMail $mail) use ($application) {
            $sent = EmailPreview::of($mail, $application->user);

            return $mail->kind === 'declined' && str_contains($sent->text, 'Not a fit just now.') && ! str_contains($sent->subject.$sent->text.$sent->html, 'Olive');
        });
    }

    public function test_a_person_is_told_about_a_decline_only_while_it_is_their_latest_request(): void
    {
        $first = $this->asked();
        $person = $first->user;
        $this->actingAs($this->owner)->postJson('/groups/painters/applications/decline', ['ids' => [$first->id], 'message' => 'Not now.'])->assertOk();
        $this->assertSame($first->id, Applications::lastDeclined($this->group->fresh(), $person)?->id);

        // A later request that is approved, and then leaving, does not bring the old decline back.
        $id = $this->group->fresh()->join_questions[0]['id'];
        Applications::submit($this->group->fresh(), $person, [$id => 'Desert skies'], null, true);
        $second = GroupApplication::where('user_id', $person->id)->latest('id')->firstOrFail();
        $this->assertNull(Applications::lastDeclined($this->group->fresh(), $person));
        $this->actingAs($this->owner)->postJson('/groups/painters/applications/approve', ['ids' => [$second->id]])->assertOk();
        $this->group->fresh()->membershipFor($person)->update(['status' => 'left']);
        $this->assertNull(Applications::lastDeclined($this->group->fresh(), $person));
        $this->actingAs($person)->get('/groups/painters/apply')->assertInertia(fn (Assert $p) => $p->where('declined', null));
    }

    public function test_a_decline_message_is_limited_and_a_request_decided_twice_is_left_alone(): void
    {
        $application = $this->asked();
        $this->actingAs($this->owner)->postJson('/groups/painters/applications/decline', ['ids' => [$application->id], 'message' => str_repeat('a', 301)])->assertStatus(422);

        $this->actingAs($this->owner)->postJson('/groups/painters/applications/decline', ['ids' => [$application->id]])->assertJson(['done' => 1]);
        $this->actingAs($this->owner)->postJson('/groups/painters/applications/approve', ['ids' => [$application->id]])->assertJson(['done' => 0, 'skipped' => 0]);
        $this->assertSame('declined', $application->fresh()->status);
    }

    public function test_one_batch_cannot_hold_more_than_the_screen_sends_and_other_groups_requests_are_not_reached(): void
    {
        $this->actingAs($this->owner)->postJson('/groups/painters/applications/approve', ['ids' => range(1, 101)])->assertStatus(422);

        $other = CommunityGroup::create(['name' => 'Others', 'slug' => 'others', 'status' => 'active', 'visibility' => 'public', 'admission' => 'approval']);
        $user = $this->person('Elsewhere');
        $elsewhere = GroupApplication::create(['community_group_id' => $other->id, 'user_id' => $user->id, 'status' => 'pending']);

        $this->actingAs($this->owner)->postJson('/groups/painters/applications/approve', ['ids' => [$elsewhere->id]])->assertJson(['done' => 0]);
        $this->assertSame('pending', $elsewhere->fresh()->status);
    }

    public function test_deciding_together_is_marked_as_a_batch(): void
    {
        $one = $this->asked('One');
        $two = $this->asked('Two');

        $this->actingAs($this->owner)->postJson('/groups/painters/applications/approve', ['ids' => [$one->id, $two->id]])->assertJson(['done' => 2]);

        $this->assertSame(2, GroupApplicationEvent::where('kind', 'approved')->where('batch', true)->count());
        $this->assertSame(2, ModerationLog::where('action', 'application_approved')->where('note', 'in bulk')->count());
    }

    public function test_leaders_are_emailed_as_each_chose_and_never_with_the_answers(): void
    {
        $coorganizer = $this->person('Co', 'co_organizer');
        $quiet = $this->person('Quiet', 'co_organizer');
        $first = $this->person('First', 'co_organizer');
        $moderator = $this->person('Mo', 'moderator');
        $this->group->membershipFor($quiet)->update(['join_request_mail' => 'none']);
        $this->group->membershipFor($first)->update(['join_request_mail' => 'first']);

        $one = $this->asked('Nina Newcomer');
        $this->asked('Second Person');
        GroupNotices::send();

        Notification::assertSentTo($this->owner, GroupApplicationMail::class, fn (GroupApplicationMail $mail) => $mail->kind === 'received');
        Notification::assertSentToTimes($this->owner, GroupApplicationMail::class, 2);
        Notification::assertSentToTimes($coorganizer, GroupApplicationMail::class, 2);
        Notification::assertSentToTimes($first, GroupApplicationMail::class, 1);
        Notification::assertNotSentTo($quiet, GroupApplicationMail::class);
        Notification::assertNotSentTo($moderator, GroupApplicationMail::class);
        Notification::assertSentTo($this->owner, GroupApplicationMail::class, function (GroupApplicationMail $mail) {
            $sent = EmailPreview::of($mail, $this->owner);
            $all = $sent->subject.$sent->text.$sent->html;

            return str_contains($sent->text, 'Nina Newcomer asked to join') && ! str_contains($all, 'Desert skies') && ! str_contains($all, 'Glad to find you');
        });
        $this->assertNotNull($one);
    }

    public function test_a_request_decided_before_the_mail_goes_is_not_announced_and_approval_is_told_to_the_person(): void
    {
        $application = $this->asked('Early');
        $this->actingAs($this->owner)->postJson('/groups/painters/applications/approve', ['ids' => [$application->id]])->assertOk();
        GroupNotices::send();

        Notification::assertNotSentTo($this->owner, GroupApplicationMail::class);
        Notification::assertSentTo($application->user, GroupApplicationMail::class, fn (GroupApplicationMail $mail) => $mail->kind === 'approved');
    }

    public function test_all_group_email_off_holds_the_mail_back(): void
    {
        $application = $this->asked('Early');
        $this->owner->profile()->updateOrCreate([], ['event_email' => false]);
        GroupNotices::send();

        Notification::assertNotSentTo($this->owner, GroupApplicationMail::class);
        $this->assertSame('skipped', GroupNotice::where('user_id', $this->owner->id)->where('kind', 'application_received')->value('outcome'));
        $this->assertNotNull($application);
    }

    public function test_a_leader_chooses_their_own_mail_and_a_moderator_has_none_to_choose(): void
    {
        $moderator = $this->person('Mo', 'moderator');

        $this->actingAs($this->owner)->put('/groups/painters/email', ['join_requests' => 'first'])->assertRedirect();
        $this->assertSame('first', $this->group->membershipFor($this->owner)->join_request_mail);
        $this->actingAs($this->owner)->put('/groups/painters/email', ['join_requests' => 'sometimes'])->assertSessionHasErrors('join_requests');
        $this->actingAs($moderator)->put('/groups/painters/email', ['join_requests' => 'none'])->assertForbidden();
        $this->assertSame('every', $this->group->membershipFor($moderator)->join_request_mail);

        $this->actingAs($this->owner)->get('/groups/painters')->assertInertia(fn (Assert $page) => $page->where('joinRequestMail', 'first'));
        $this->actingAs($moderator)->get('/groups/painters')->assertInertia(fn (Assert $page) => $page->where('joinRequestMail', null));
    }

    public function test_the_waiting_line_and_the_manage_count_show_for_those_who_decide(): void
    {
        $moderator = $this->person('Mo', 'moderator');
        $this->asked('One');
        $this->asked('Two');

        $rows = collect(LeaderWaiting::for($moderator))->firstWhere('key', 'applications:'.$this->group->id) ?? collect(LeaderWaiting::for($moderator))->first(fn ($row) => str_contains($row['text'] ?? '', 'asked to join'));
        $this->assertNotNull($rows);
        $this->assertStringContainsString('2 people have asked to join', $rows['text']);

        $this->actingAs($moderator)->get('/groups/painters')->assertInertia(fn (Assert $page) => $page->where('manage.joinRequests', 2));
        $this->actingAs($this->person('Mem', 'member'))->get('/groups/painters')->assertInertia(fn (Assert $page) => $page->where('manage.joinRequests', null));
    }

    public function test_three_hundred_requests_with_three_leaders_are_decided_in_batches_and_the_mail_waits_on_the_daily_limit(): void
    {
        $this->person('Co One', 'co_organizer');
        $this->person('Co Two', 'co_organizer');
        $started = microtime(true);
        foreach (range(1, 300) as $number) {
            $this->asked("Person {$number}");
        }
        $made = microtime(true) - $started;
        $this->assertSame(300, Applications::waiting($this->group));
        $this->assertSame(900, GroupNotice::where('kind', 'application_received')->count(), 'three leaders, so three notices for each request');

        $started = microtime(true);
        $ids = GroupApplication::where('status', 'pending')->orderBy('id')->pluck('id')->all();
        $done = 0;
        foreach (array_chunk($ids, 50) as $slice) {
            $done += $this->actingAs($this->owner)->postJson('/groups/painters/applications/approve', ['ids' => $slice])->assertOk()->json('done');
        }
        $deciding = microtime(true) - $started;

        $this->assertSame(300, $done);
        $this->assertSame(0, Applications::waiting($this->group));
        $this->assertSame(303, $this->group->activeMemberships()->count());
        $this->assertSame(300, GroupNotice::where('kind', 'application_approved')->count());
        // Requests that are decided are no longer news to the leaders.
        $sent = 0;
        foreach (range(1, 60) as $run) {
            $sent += GroupNotices::send();
        }
        $this->assertSame(config('groups.mail_daily_limit'), $sent);
        $waitingLeft = GroupNotice::whereNull('outcome')->count();
        fwrite(STDERR, sprintf(
            "\n300 requests, 3 leaders: made in %.1f s; approved in 6 batches in %.1f s; notices queued %d; sent in one day %d; still waiting %d\n",
            $made, $deciding, GroupNotice::count(), $sent, $waitingLeft,
        ));
        $this->assertLessThan(120, $deciding);
    }
}
