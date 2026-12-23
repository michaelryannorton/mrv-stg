<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\GroupAppeal;
use App\Models\GroupMembership;
use App\Models\GroupQuestion;
use App\Models\ModerationLog;
use App\Models\Report;
use App\Models\User;
use App\Models\UserProfile;
use App\Notifications\GroupEventMail;
use App\Notifications\GroupMessageMail;
use App\Notifications\GroupQuestionAnswered;
use App\Notifications\GroupQuestionReceived;
use App\Notifications\UserInvitation;
use App\Support\Groups\Appeals;
use App\Support\Groups\GroupDetails;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\GroupNotices;
use App\Support\Groups\GroupRules;
use App\Support\Groups\Invitations;
use App\Support\Groups\Questions;
use App\Support\Groups\ReportedItems;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** People with an account who are not in a group: answering its public events, its email, and asking its organizers. */
class GroupOutsiderTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    private User $olly;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        CarbonImmutable::setTestNow('2026-12-14 12:00:00');
        Notification::fake();
        foreach (['administrator', 'resident', 'editor'] as $role) {
            Role::findOrCreate($role);
        }
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        $this->owner = $this->person('Olive Owner', 'owner');
        $this->olly = $this->person('Olly Outsider', null);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function person(string $name, ?string $role = 'member', bool $terms = true): User
    {
        $user = User::factory()->create(['name' => $name])->assignRole('resident');
        if ($terms) {
            Invitations::recordTerms($user);
        }
        if ($role !== null) {
            $this->group->appoint($user, $role);
        }

        return $user;
    }

    /** @param  array<string, mixed>  $more */
    private function event(array $more = []): Event
    {
        return GroupEvents::save($this->group, $this->owner, [
            'title' => 'River walk', 'date' => '2026-12-19', 'start_time' => '09:00', 'place' => 'Trailhead',
            'address' => '123 Example Road', 'join_url' => 'https://meet.example.org/walk', 'audience' => 'public', ...$more,
        ]);
    }

    private function change(Event $event, array $changes): void
    {
        $this->actingAs($this->owner)
            ->put("/groups/walkers/events/{$event->uuid}", [...GroupEvents::formValues($event->fresh()), ...$changes])
            ->assertSessionHasNoErrors();
    }

    private function respond(User $user, Event $event, string $answer = 'going')
    {
        return $this->actingAs($user)->post("/groups/walkers/events/{$event->uuid}/response", ['answer' => $answer]);
    }

    private function answered(Event $event): array
    {
        return $event->responses()->pluck('user_id')->sort()->values()->all();
    }

    /** @return list<string> the kinds this person has been sent so far, after one run */
    private function sentTo(User $user): array
    {
        GroupNotices::send();

        return Notification::sent($user, GroupEventMail::class)->pluck('kind')->all();
    }

    public function test_a_person_outside_the_group_answers_a_public_event_and_is_given_the_address(): void
    {
        $event = $this->event();
        $path = "/groups/walkers/events/{$event->uuid}";

        $this->actingAs($this->olly)->get($path)->assertOk()->assertDontSee('Example Road', false)
            ->assertInertia(fn (Assert $page) => $page->component('groups/events/public')
                ->where('answering.rsvp.canAnswer', true)->where('answering.rsvp.names', null)->where('answering.rsvp.roster', null)
                ->where('forThoseGoing', null));

        $this->respond($this->olly, $event)->assertSessionHasNoErrors();

        $this->assertSame([$this->olly->id], $this->answered($event));
        $this->assertNull($this->group->membershipFor($this->olly));
        $this->actingAs($this->olly)->get($path)->assertInertia(fn (Assert $page) => $page
            ->where('forThoseGoing.address', '123 Example Road')->where('forThoseGoing.joinUrl', 'https://meet.example.org/walk'));
        $this->actingAs($this->owner)->get($path)->assertInertia(fn (Assert $page) => $page
            ->where('rsvp.roster.going.0.name', 'Olly Outsider')->where('rsvp.roster.going.0.member', false));
        $this->actingAs($this->olly)->get('/groups')->assertInertia(fn (Assert $page) => $page
            ->has('answered', 1)->where('answered.0.title', 'River walk'));
    }

    public function test_an_event_takes_no_answer_from_outside_where_the_group_or_the_event_says_so(): void
    {
        $event = $this->event();
        $this->group->update(['outsiders_can_answer' => false]);
        $this->respond($this->olly, $event)->assertForbidden();

        $this->group->update(['outsiders_can_answer' => true]);
        $this->respond($this->olly, $this->event(['audience' => 'group']))->assertNotFound();

        $this->group->block($this->olly);
        $this->respond($this->olly, $event)->assertForbidden();

        $this->group->update(['visibility' => 'hidden']);
        $this->respond($this->person('Nia New', null), $event)->assertNotFound();
        $this->assertSame([], $this->answered($event));
    }

    public function test_a_visitor_is_told_whether_an_account_can_answer(): void
    {
        config(['app.invite_only' => false]);
        $event = $this->event();
        $path = "/groups/walkers/events/{$event->uuid}";

        $this->get($path)->assertInertia(fn (Assert $page) => $page
            ->where('takesAnswers', true)->where('signedIn', false)->where('answering', null)->where('contact', null));

        $this->group->update(['outsiders_can_answer' => false]);
        $this->get($path)->assertInertia(fn (Assert $page) => $page->where('takesAnswers', false));
    }

    public function test_the_terms_are_accepted_first_and_a_visitor_is_sent_to_sign_in(): void
    {
        $event = $this->event();
        $this->post("/groups/walkers/events/{$event->uuid}/response", ['answer' => 'going'])->assertRedirect('/login');

        $new = $this->person('Terry Terms', null, terms: false);
        $this->actingAs($new)->get("/groups/walkers/events/{$event->uuid}")
            ->assertInertia(fn (Assert $page) => $page->where('answering.needsTerms', true)->where('answering.rsvp', null));
        $this->respond($new, $event)->assertRedirect('/groups/accept');
        $this->assertSame([], $this->answered($event));
    }

    public function test_an_outsider_hears_of_their_event_and_can_stop_the_email(): void
    {
        $event = $this->event();
        $this->respond($this->olly, $event);
        $this->assertSame(['confirmed'], $this->sentTo($this->olly));

        $this->actingAs($this->owner)->post("/groups/walkers/events/{$event->uuid}/cancel")->assertSessionHasNoErrors();
        $this->assertSame(['confirmed', 'cancelled'], $this->sentTo($this->olly));

        $mail = Notification::sent($this->olly, GroupEventMail::class)->first();
        $this->assertStringContainsString('Stop email from groups', (string) $mail->toMail($this->olly)->render());
        $link = parse_url($mail->settingsUrl);
        $address = "{$link['path']}?{$link['query']}";
        auth()->logout();
        $this->get($address)->assertOk()->assertInertia(fn (Assert $page) => $page->component('groups/email-all')->where('off', false));
        $this->post($address, ['off' => true])->assertSessionHasNoErrors();
        $this->assertFalse(UserProfile::where('user_id', $this->olly->id)->first()->event_email);
        $this->get($link['path'])->assertForbidden();

        $other = $this->event(['title' => 'Second walk']);
        $this->respond($this->olly->fresh(), $other);
        $this->assertSame(['confirmed', 'cancelled'], $this->sentTo($this->olly));
    }

    public function test_an_event_made_for_members_takes_back_outsiders_answers_and_tells_them(): void
    {
        $event = $this->event();
        $member = $this->person('Mara Member');
        $this->respond($this->olly, $event);
        $this->respond($member, $event);
        GroupNotices::send();

        $this->change($event, ['audience' => 'group']);

        $this->assertSame([$member->id], $this->answered($event));
        $this->assertSame(['confirmed', 'members_only'], $this->sentTo($this->olly));
    }

    public function test_hiding_the_group_takes_back_outsiders_answers(): void
    {
        $event = $this->event();
        $this->respond($this->olly, $event);

        // Hiding a group is for an administrator or a leader the administrators allowed.
        Permission::findOrCreate(GroupRules::SET_ACCESS);
        $this->owner->givePermissionTo(GroupRules::SET_ACCESS);
        $this->actingAs($this->owner)
            ->put('/groups/walkers/settings', [...GroupDetails::formValues($this->group->fresh()), 'category_ids' => [], 'visibility' => 'hidden'])
            ->assertSessionHasNoErrors();

        $this->assertSame([], $this->answered($event));
    }

    public function test_a_message_about_an_event_reaches_an_outsider_who_is_coming_and_an_announcement_does_not(): void
    {
        $event = $this->event();
        $this->respond($this->olly, $event);

        $this->actingAs($this->owner)->post("/groups/walkers/events/{$event->uuid}/message", ['subject' => 'Bring water', 'body' => 'It is warm.'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post('/groups/walkers/announce', ['subject' => 'Members news', 'body' => 'Just for us.'])
            ->assertSessionHasNoErrors();
        GroupNotices::send();

        $subjects = Notification::sent($this->olly, GroupMessageMail::class)->pluck('subjectLine')->all();
        $this->assertSame(['Bring water'], $subjects);
    }

    public function test_an_organizer_removes_and_blocks_and_an_appeal_does_not_make_a_member(): void
    {
        $event = $this->event();
        $this->respond($this->olly, $event);
        $row = $event->responses()->first();

        $this->actingAs($this->owner)->delete("/groups/walkers/events/{$event->uuid}/responses/{$row->id}", ['block' => true])->assertSessionHas('success')
            ->assertSessionHas('success');

        $this->assertSame([], $this->answered($event));
        $this->respond($this->olly, $event)->assertForbidden();
        $this->actingAs($this->olly)->post('/groups/walkers/questions', ['body' => 'Why?'])->assertNotFound();

        $decision = ModerationLog::where('action', 'blocked')->firstOrFail();
        $this->assertTrue(Appeals::mayAppeal($decision, $this->olly));
        Appeals::file($decision, $this->olly, 'It was a mistake.');
        $appeal = GroupAppeal::firstOrFail();
        // The owner took it, so an administrator decides.
        $admin = User::factory()->create()->assignRole('administrator');
        $this->actingAs($admin)->put("/groups/appeals/{$appeal->id}", ['outcome' => 'overturned'])->assertSessionHas('success');

        $this->assertNull($this->group->membershipFor($this->olly));
        $this->respond($this->olly, $event)->assertSessionHasNoErrors();
        $this->assertSame([$this->olly->id], $this->answered($event));
    }

    public function test_a_question_reaches_the_organizers_and_the_answer_reaches_the_asker(): void
    {
        $this->actingAs($this->olly)->post('/groups/walkers/questions', ['body' => 'Are dogs welcome?'])->assertSessionHas('success');
        $question = GroupQuestion::firstOrFail();
        Notification::assertSentTo($this->owner, GroupQuestionReceived::class, function (GroupQuestionReceived $mail) {
            $this->assertStringNotContainsString('dogs', (string) $mail->toMail($this->owner)->render());

            return true;
        });

        $member = $this->person('Mara Member');
        $this->actingAs($member)->get('/groups/walkers/questions')->assertForbidden();
        $this->actingAs($this->olly)->get('/groups/walkers/questions')->assertNotFound();
        $this->actingAs($member)->post('/groups/walkers/questions', ['body' => 'Hello'])->assertNotFound();

        $this->actingAs($this->owner)->get('/groups/walkers/questions')->assertOk()->assertDontSee($this->olly->email, false)
            ->assertInertia(fn (Assert $page) => $page->component('groups/questions')->where('questions.0.body', 'Are dogs welcome?'));
        $this->actingAs($this->owner)->put("/groups/walkers/questions/{$question->id}", ['reply' => 'Yes, on a lead.'])->assertSessionHas('success');
        $this->actingAs($this->owner)->put("/groups/walkers/questions/{$question->id}", ['reply' => 'Again'])->assertForbidden();

        Notification::assertSentTo($this->olly, GroupQuestionAnswered::class, function (GroupQuestionAnswered $mail) {
            $text = (string) $mail->toMail($this->olly)->render();
            $this->assertStringContainsString('on a lead', $text);
            $this->assertStringNotContainsString($this->owner->email, $text);

            return true;
        });
        $this->actingAs($this->olly)->get('/groups/walkers')
            ->assertInertia(fn (Assert $page) => $page->where('contact.sent.0.reply', 'Yes, on a lead.'));
    }

    public function test_questions_are_limited_each_day_and_can_be_reported(): void
    {
        foreach (range(1, 3) as $number) {
            $this->actingAs($this->olly)->post('/groups/walkers/questions', ['body' => "Question {$number}"])->assertSessionHas('success');
        }
        $this->actingAs($this->olly)->post('/groups/walkers/questions', ['body' => 'One more'])->assertSessionHas('error');
        $this->assertSame(3, GroupQuestion::count());

        $question = GroupQuestion::first();
        $this->actingAs($this->owner)->post("/groups/walkers/questions/{$question->id}/report", ['category' => Report::CATEGORIES[0]])
            ->assertSessionHas('success');
        $report = Report::firstOrFail();
        $this->assertSame(['question', $this->olly->id, true], [$report->subject_type, $report->subject_user_id, (bool) $report->admin_only]);
        $this->assertSame('A question sent by Olly Outsider', $report->about());
    }

    public function test_a_leader_who_reports_a_question_stops_seeing_it_and_can_bring_it_back(): void
    {
        $second = $this->person('Cora Coorganizer', 'co_organizer');
        foreach (['Rude one', 'Fair one'] as $body) {
            $this->actingAs($this->olly)->post('/groups/walkers/questions', ['body' => $body])->assertSessionHas('success');
        }
        $rude = GroupQuestion::where('body', 'Rude one')->firstOrFail();

        $this->actingAs($this->owner)->post("/groups/walkers/questions/{$rude->id}/report", ['category' => Report::CATEGORIES[0]])
            ->assertSessionHas('success', __('groups.done.report_sent_hidden'));

        $this->assertSame($rude->id, Report::firstOrFail()->group_question_id);
        $this->actingAs($this->owner)->get('/groups/walkers/questions')
            ->assertInertia(fn (Assert $page) => $page->has('questions', 1)->where('questions.0.body', 'Fair one'));
        $this->actingAs($second)->get('/groups/walkers/questions')->assertInertia(fn (Assert $page) => $page->has('questions', 2));
        $this->assertSame(1, Questions::waiting($this->group, $this->owner));
        $this->assertSame(2, Questions::waiting($this->group, $second));

        $this->actingAs($this->owner)->get('/groups/blocked')
            ->assertInertia(fn (Assert $page) => $page->has('hidden', 1)->where('hidden.0.kind', 'question')->where('hidden.0.text', 'Rude one'));
        $this->post('/groups/blocked/hidden/'.Report::firstOrFail()->id.'/show')->assertSessionHas('success');
        $this->get('/groups/walkers/questions')->assertInertia(fn (Assert $page) => $page->has('questions', 2));
    }

    public function test_a_report_filed_before_the_question_was_recorded_hides_nothing_and_deleting_the_question_keeps_the_report(): void
    {
        $this->actingAs($this->olly)->post('/groups/walkers/questions', ['body' => 'Old one'])->assertSessionHas('success');
        $question = GroupQuestion::firstOrFail();
        $this->actingAs($this->owner)->post("/groups/walkers/questions/{$question->id}/report", ['category' => Report::CATEGORIES[0]]);
        $report = Report::firstOrFail();

        $question->delete();

        $this->assertNull($report->fresh()->group_question_id);
        $report->update(['group_question_id' => null]);
        $this->assertSame([], ReportedItems::of($this->owner, 'question'));
    }

    public function test_an_administrator_invites_a_community_member(): void
    {
        $admin = User::factory()->create()->assignRole('administrator');

        $this->actingAs($admin)->post('/admin/users', ['name' => 'Rae Resident', 'email' => 'rae@example.test', 'role' => 'resident'])
            ->assertSessionHasNoErrors();

        $invited = User::where('email', 'rae@example.test')->firstOrFail();
        $this->assertTrue($invited->hasRole('resident'));
        $this->assertSame(0, GroupMembership::where('user_id', $invited->id)->count());
        Notification::assertSentTo($invited, UserInvitation::class, function (UserInvitation $mail) use ($invited) {
            $this->assertStringContainsString('community groups', (string) $mail->toMail($invited)->render());

            return true;
        });
    }
}
