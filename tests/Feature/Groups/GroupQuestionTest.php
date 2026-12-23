<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventResponse;
use App\Models\EventWaiverAcceptance;
use App\Models\GroupNotice;
use App\Models\User;
use App\Models\UserProfile;
use App\Notifications\GroupDigestMail;
use App\Notifications\GroupEventMail;
use App\Support\Account\AccountRemoval;
use App\Support\Groups\EventHosts;
use App\Support\Groups\EventQuestions;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\GroupNotices;
use App\Support\Groups\GroupRules;
use App\Support\Groups\Invitations;
use App\Support\Groups\RepeatingEvents;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GroupQuestionTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        foreach (['administrator', 'resident'] as $role) {
            Role::findOrCreate($role);
        }
        $this->group = CommunityGroup::create(['name' => 'Mojave Makers', 'slug' => 'mojave-makers', 'status' => 'active']);
        $this->owner = $this->member('owner');
    }

    private function member(string $role = 'member'): User
    {
        $user = User::factory()->create();
        $user->assignRole('resident');
        Invitations::recordTerms($user);
        $this->group->appoint($user, $role);

        return $user;
    }

    /** @return array<string, mixed> */
    private function data(array $with = []): array
    {
        return [
            'title' => 'Ridge walk', 'date' => CarbonImmutable::now(GroupEvents::ZONE)->addDays(10)->toDateString(), 'start_time' => '09:00',
            'audience' => 'group',
            'questions' => [
                ['label' => 'What can you bring?', 'kind' => 'text', 'required' => false],
                ['label' => 'Which pace?', 'kind' => 'choice', 'required' => true, 'options' => ['Slow', 'Fast']],
            ],
            'waiver' => 'You walk at your own risk.',
            ...$with,
        ];
    }

    private function event(array $with = []): Event
    {
        return GroupEvents::save($this->group, $this->owner, $this->data($with));
    }

    private function id(Event $event, string $label): string
    {
        return collect($event->settings->questions)->firstWhere('label', $label)['id'];
    }

    private function signUp(User $user, Event $event, array $with = []): TestResponse
    {
        return $this->actingAs($user)->post(route('groups.events.respond', ['mojave-makers', $event->uuid]), ['answer' => 'going', ...$with]);
    }

    private function full(Event $event): array
    {
        return ['answers' => [$this->id($event, 'Which pace?') => 'Slow'], 'waiver' => EventQuestions::version($event)];
    }

    private function answerOf(User $user, Event $event): ?EventResponse
    {
        return $event->responses()->where('user_id', $user->id)->first();
    }

    public function test_signing_up_takes_the_required_answer_and_the_waiver(): void
    {
        $event = $this->event();
        $member = $this->member();
        $pace = $this->id($event, 'Which pace?');

        $this->signUp($member, $event)->assertSessionHasErrors(['waiver', "answers.{$pace}"]);
        $this->signUp($member, $event, ['waiver' => EventQuestions::version($event)])->assertSessionHasErrors("answers.{$pace}");
        $this->signUp($member, $event, ['answers' => [$pace => 'Sideways'], 'waiver' => EventQuestions::version($event)])->assertSessionHasErrors("answers.{$pace}");
        $this->assertNull($this->answerOf($member, $event));
        $this->assertSame(0, EventWaiverAcceptance::count());

        $this->signUp($member, $event, $this->full($event))->assertSessionHasNoErrors();
        $this->assertSame('going', $this->answerOf($member, $event)->answer);
        $this->assertSame([['id' => $pace, 'question' => 'Which pace?', 'answer' => 'Slow']], $this->answerOf($member, $event)->answers);
        $record = EventWaiverAcceptance::sole();
        $this->assertSame([$member->id, $member->name, 'You walk at your own risk.'], [$record->user_id, $record->name, $record->body]);
    }

    public function test_interested_asks_nothing_and_cancelling_drops_the_answers_but_not_the_acceptance(): void
    {
        $event = $this->event();
        $member = $this->member();

        $this->signUp($member, $event, ['answer' => 'interested'])->assertSessionHasNoErrors();
        $this->signUp($member, $event, $this->full($event))->assertSessionHasNoErrors();
        $this->signUp($member, $event, ['answer' => 'declined'])->assertSessionHasNoErrors();

        $this->assertNull($this->answerOf($member, $event)->answers);
        $this->assertSame(1, EventWaiverAcceptance::count());
        // The same text accepted before is not asked for again; the answers are.
        $this->signUp($member, $event, ['answers' => $this->full($event)['answers']])->assertSessionHasNoErrors();
    }

    public function test_a_changed_waiver_leaves_the_place_and_shows_who_has_not_accepted_it(): void
    {
        $event = $this->event();
        $member = $this->member();
        $this->signUp($member, $event, $this->full($event))->assertSessionHasNoErrors();
        $old = EventQuestions::version($event);

        $event = GroupEvents::save($this->group, $this->owner, $this->data(['waiver' => 'New words.']), $event);
        $this->actingAs($this->owner)->get(route('groups.events.show', ['mojave-makers', $event->uuid]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('rsvp.roster.going.0.waiver', false)->where('rsvp.roster.going.0.answers.0.answer', 'Slow'));

        // Whoever checks people in is told the waiver is missing.
        CarbonImmutable::setTestNow($event->start_at);
        $this->actingAs($this->owner)->get(route('groups.events.check-in.show', ['mojave-makers', $event->uuid]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('people', fn ($people) => collect($people)->firstWhere('id', $member->id)['noWaiver']));
        CarbonImmutable::setTestNow();

        // The old text's tick does not count for the new one, and the place is kept either way.
        $this->signUp($member, $event, ['waiver' => $old])->assertSessionHasNoErrors();
        $this->assertSame('going', $this->answerOf($member, $event)->answer);
        $this->assertSame(1, EventWaiverAcceptance::count());
        $this->signUp($member, $event, ['waiver' => EventQuestions::version($event)])->assertSessionHasNoErrors();
        $this->assertSame(2, EventWaiverAcceptance::count());
        $this->assertSame('Slow', $this->answerOf($member, $event)->answers[0]['answer']);
    }

    public function test_answers_go_to_those_who_run_the_event_and_to_nobody_else(): void
    {
        $event = $this->event();
        $member = $this->member();
        $this->signUp($member, $event, $this->full($event))->assertSessionHasNoErrors();

        foreach ([$this->member(), $this->member('moderator')] as $other) {
            $this->actingAs($other)->get(route('groups.events.show', ['mojave-makers', $event->uuid]))
                ->assertInertia(fn (AssertableInertia $page) => $page->where('rsvp.roster', null)->where('rsvp.answers', [])
                    ->where('rsvp.waiver.acceptedAt', null));
        }
        $host = $this->member();
        EventHosts::ask($event, $this->owner, $host, 'host', wholeSeries: false);
        EventHosts::for($event)->where('user_id', $host->id)->update(['status' => 'accepted']);
        $this->actingAs($host)->get(route('groups.events.show', ['mojave-makers', $event->uuid]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('rsvp.roster.going.0.answers.0.question', 'Which pace?'));
    }

    public function test_only_a_leader_writes_the_waiver(): void
    {
        $event = $this->event();
        $host = $this->member();
        EventHosts::ask($event, $this->owner, $host, 'host', wholeSeries: false);
        EventHosts::for($event)->where('user_id', $host->id)->update(['status' => 'accepted']);
        $address = route('groups.events.update', ['mojave-makers', $event->uuid]);

        // The host's other changes are saved; the waiver is left as it was.
        $this->actingAs($host)->put($address, $this->data(['title' => 'Ridge stroll', 'waiver' => 'Mine now.']))->assertSessionHasNoErrors();
        $this->assertSame('Ridge stroll', $event->fresh()->title);
        $this->assertSame('You walk at your own risk.', $event->settings()->value('waiver'));
        $this->actingAs($host)->put($address, $this->data(['waiver' => '']))->assertSessionHasNoErrors();
        $this->assertSame('You walk at your own risk.', $event->settings()->value('waiver'));
        // The owner has no waiver permission yet, so the waiver stays as it was.
        $this->actingAs($this->owner)->put($address, $this->data(['waiver' => '']))->assertSessionHasNoErrors();
        $this->assertSame('You walk at your own risk.', $event->settings()->value('waiver'));
        $this->owner->givePermissionTo(Permission::findOrCreate(GroupRules::USE_WAIVERS, 'web'));
        $this->actingAs($this->owner)->put($address, $this->data(['waiver' => '']))->assertSessionHasNoErrors();
        $this->assertNull($event->settings()->value('waiver'));

        $this->group->update(['members_can_schedule' => true]);
        $this->actingAs($this->member())->post(route('groups.events.store', 'mojave-makers'), $this->data(['title' => 'Member walk']))->assertSessionHasNoErrors();
        $this->assertNull(Event::withoutGlobalScope(Event::PUBLIC_ONLY)->where('title', 'Member walk')->sole()->settings->waiver);
    }

    public function test_a_leader_needs_the_waiver_permission_to_add_or_change_a_waiver_and_an_administrator_does_not(): void
    {
        $event = $this->event();
        $address = route('groups.events.update', ['mojave-makers', $event->uuid]);
        $coOrganizer = $this->member('co_organizer');
        $administrator = User::factory()->create()->assignRole('administrator');
        $new = route('groups.events.store', 'mojave-makers');

        // Without the permission the form has no waiver box, a posted waiver is dropped, and the one on the event stays.
        $this->actingAs($coOrganizer)->get(route('groups.events.edit', ['mojave-makers', $event->uuid]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('canSetWaiver', false));
        $this->actingAs($coOrganizer)->put($address, $this->data(['waiver' => 'Changed.']))->assertSessionHasNoErrors();
        $this->assertSame('You walk at your own risk.', $event->settings()->value('waiver'));
        $this->actingAs($coOrganizer)->post($new, $this->data(['title' => 'Second walk', 'waiver' => 'Sneaky.']))->assertSessionHasNoErrors();
        $this->assertNull(Event::withoutGlobalScope(Event::PUBLIC_ONLY)->where('title', 'Second walk')->sole()->settings->waiver);

        // People are still asked to accept the waiver that is on the event.
        $this->signUp($this->member(), $event)->assertSessionHasErrors('waiver');

        // The permission is the co-organizer's own, so the owner's does not carry across.
        $this->owner->givePermissionTo(Permission::findOrCreate(GroupRules::USE_WAIVERS, 'web'));
        $this->actingAs($coOrganizer)->put($address, $this->data(['waiver' => 'Still no.']))->assertSessionHasNoErrors();
        $this->assertSame('You walk at your own risk.', $event->settings()->value('waiver'));

        $coOrganizer->givePermissionTo(GroupRules::USE_WAIVERS);
        $this->actingAs($coOrganizer)->get(route('groups.events.edit', ['mojave-makers', $event->uuid]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('canSetWaiver', true));
        $this->actingAs($coOrganizer)->put($address, $this->data(['waiver' => 'Now mine.']))->assertSessionHasNoErrors();
        $this->assertSame('Now mine.', $event->settings()->value('waiver'));

        // Taking the permission back stops edits and leaves the waiver in force.
        $coOrganizer->revokePermissionTo(GroupRules::USE_WAIVERS);
        $coOrganizer = User::find($coOrganizer->id);
        $this->actingAs($coOrganizer)->put($address, $this->data(['waiver' => '']))->assertSessionHasNoErrors();
        $this->assertSame('Now mine.', $event->settings()->value('waiver'));

        // An administrator needs none.
        $this->actingAs($administrator)->put($address, $this->data(['waiver' => 'Administrator words.']))->assertSessionHasNoErrors();
        $this->assertSame('Administrator words.', $event->settings()->value('waiver'));
    }

    public function test_changing_a_waiver_can_tell_those_who_have_not_accepted_it_and_a_reminder_is_limited_to_once_a_day(): void
    {
        Notification::fake();
        $this->owner->givePermissionTo(Permission::findOrCreate(GroupRules::USE_WAIVERS, 'web'));
        $event = $this->event();
        $address = route('groups.events.update', ['mojave-makers', $event->uuid]);
        [$one, $two, $quiet] = [$this->member(), $this->member(), $this->member()];
        foreach ([$one, $two, $quiet] as $member) {
            $this->signUp($member, $event, $this->full($event))->assertSessionHasNoErrors();
        }
        $this->group->membershipFor($quiet)->update(['event_email' => 'none']);

        // Saved without ticking the box: nobody is told.
        $this->actingAs($this->owner)->put($address, $this->data(['waiver' => 'Words one.']))->assertSessionHas('success', __('groups.done.saved'));
        $this->assertSame(0, GroupNotice::where('kind', 'waiver_changed')->count());

        $this->actingAs($this->owner)->put($address, $this->data(['waiver' => 'Words two.', 'notify_waiver' => true]))
            ->assertSessionHas('success', __('groups.done.waiver_told'));
        $this->assertEqualsCanonicalizing([$one->id, $two->id, $quiet->id], GroupNotice::where('kind', 'waiver_changed')->pluck('user_id')->all());

        // Someone who accepts the new wording is not reminded, and a reminder within a day of a notice is refused.
        $this->signUp($one, $event, ['waiver' => EventQuestions::version($event->fresh())])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('groups.events.waiver-reminder', ['mojave-makers', $event->uuid]))->assertSessionHas('error');

        GroupNotices::send();
        Notification::assertSentTo($two, GroupEventMail::class, fn (GroupEventMail $mail) => $mail->kind === 'waiver_changed');
        Notification::assertNotSentTo($quiet, GroupEventMail::class);

        // A day later the reminder reaches only those who have not accepted.
        GroupNotice::query()->update(['created_at' => now()->subDays(2)]);
        $this->actingAs($this->owner)->post(route('groups.events.waiver-reminder', ['mojave-makers', $event->uuid]))->assertSessionHas('success');
        $this->assertEqualsCanonicalizing([$two->id, $quiet->id], GroupNotice::where('kind', 'waiver_changed')->whereNull('outcome')->pluck('user_id')->all());

        // Only a leader who has been given waivers may send it.
        $coOrganizer = $this->member('co_organizer');
        $this->actingAs($coOrganizer)->post(route('groups.events.waiver-reminder', ['mojave-makers', $event->uuid]))->assertForbidden();
    }

    public function test_every_date_of_a_series_carries_them(): void
    {
        $first = RepeatingEvents::create($this->group, $this->owner, $this->data(['repeat' => 'weekly']));
        $events = $first->series->events()->with('settings')->get();

        $this->assertGreaterThan(1, $events->count());
        foreach ($events as $event) {
            $this->assertSame('You walk at your own risk.', $event->settings->waiver);
            $this->assertSame($this->id($first, 'Which pace?'), $this->id($event, 'Which pace?'));
        }
    }

    public function test_the_form_refuses_a_choice_with_one_answer_and_repeated_questions(): void
    {
        $address = route('groups.events.store', 'mojave-makers');
        $this->actingAs($this->owner)->post($address, $this->data(['questions' => [['label' => 'Pace?', 'kind' => 'choice', 'options' => ['Slow']]]]))
            ->assertSessionHasErrors('questions.0.options');
        $this->actingAs($this->owner)->post($address, $this->data(['questions' => [['label' => 'Pace?', 'kind' => 'text'], ['label' => 'pace?', 'kind' => 'text']]]))
            ->assertSessionHasErrors('questions.1.label');
        $this->actingAs($this->owner)->post($address, $this->data(['questions' => [], 'waiver' => '']))->assertSessionHasNoErrors();
        $event = Event::withoutGlobalScope(Event::PUBLIC_ONLY)->latest('id')->first();
        $this->assertNull($event->settings->questions);
        $this->assertNull($event->settings->waiver);
    }

    public function test_an_acceptance_outlives_the_account_and_the_answers_do_not(): void
    {
        $event = $this->event();
        $member = $this->member();
        $this->signUp($member, $event, $this->full($event))->assertSessionHasNoErrors();

        app(AccountRemoval::class)->remove($member);

        $this->assertSame(0, EventResponse::count());
        $record = EventWaiverAcceptance::sole();
        $this->assertNull($record->user_id);
        $this->assertSame($member->name, $record->name);
    }

    public function test_a_reason_for_a_changed_waiver_goes_in_the_email_and_a_series_change_tells_each_person_once(): void
    {
        Notification::fake();
        $this->owner->givePermissionTo(Permission::findOrCreate(GroupRules::USE_WAIVERS, 'web'));
        $first = RepeatingEvents::create($this->group, $this->owner, $this->data(['repeat' => 'weekly']));
        $dates = $first->series->events()->orderBy('series_index')->get();
        $member = $this->member();
        foreach ([$dates[0], $dates[1]] as $date) {
            $this->signUp($member, $date, $this->full($date))->assertSessionHasNoErrors();
        }

        $this->actingAs($this->owner)->put(
            route('groups.events.update', ['mojave-makers', $dates[0]->uuid]),
            $this->data(['waiver' => 'New words.', 'scope' => 'following', 'notify_waiver' => true, 'waiver_note' => '  The insurer asked for it.  ']),
        )->assertSessionHasNoErrors()->assertSessionHas('success', __('groups.done.waiver_told'));

        // One notice for the person, about the first date they answered, with the reason as written.
        $notices = GroupNotice::where('kind', 'waiver_changed')->get();
        $this->assertCount(1, $notices);
        $this->assertSame($dates[0]->id, $notices[0]->event_id);
        $this->assertSame('The insurer asked for it.', $notices[0]->note);
        $this->assertSame('New words.', $dates[1]->refresh()->settings->waiver);

        GroupNotices::send();
        Notification::assertSentTo($member, GroupEventMail::class, fn (GroupEventMail $mail) => $mail->kind === 'waiver_changed'
            && str_contains(implode(' ', $mail->toMail($member)->introLines), 'Reason given: The insurer asked for it.'));
    }

    public function test_a_reason_longer_than_200_characters_is_refused(): void
    {
        $this->owner->givePermissionTo(Permission::findOrCreate(GroupRules::USE_WAIVERS, 'web'));
        $event = $this->event();

        $this->actingAs($this->owner)->put(
            route('groups.events.update', ['mojave-makers', $event->uuid]),
            $this->data(['waiver' => 'Other words.', 'notify_waiver' => true, 'waiver_note' => str_repeat('x', 201)]),
        )->assertSessionHasErrors('waiver_note');
    }

    public function test_a_waiver_notice_goes_as_its_own_email_with_the_reason_even_to_someone_who_gets_a_summary(): void
    {
        Notification::fake();
        $this->owner->givePermissionTo(Permission::findOrCreate(GroupRules::USE_WAIVERS, 'web'));
        $event = $this->event();
        $member = $this->member();
        UserProfile::updateOrCreate(['user_id' => $member->id], ['email_digest' => true]);
        $this->signUp($member, $event, $this->full($event))->assertSessionHasNoErrors();
        GroupNotice::query()->delete();

        $this->actingAs($this->owner)->put(
            route('groups.events.update', ['mojave-makers', $event->uuid]),
            $this->data(['waiver' => 'Other words.', 'notify_waiver' => true, 'waiver_note' => 'Insurance changed.']),
        )->assertSessionHas('success', __('groups.done.waiver_told'));
        GroupNotices::send();

        Notification::assertSentTo($member, GroupEventMail::class, fn (GroupEventMail $mail) => $mail->kind === 'waiver_changed' && $mail->note === 'Insurance changed.');
        Notification::assertNotSentTo($member, GroupDigestMail::class);
    }
}
