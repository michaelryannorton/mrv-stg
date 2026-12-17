<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventGuest;
use App\Models\User;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\Invitations;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Kinds of place with limits of their own, and guests who answer the questions too. */
class GroupAdmissionTypesTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    private User $ana;

    private User $ben;

    private User $cy;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        CarbonImmutable::setTestNow('2026-12-14 12:00:00');
        Notification::fake();
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        [$this->owner, $this->ana, $this->ben, $this->cy] = [$this->person(), $this->person(), $this->person(), $this->person()];
        $this->group->appoint($this->owner, 'owner');
        foreach ([$this->ana, $this->ben, $this->cy] as $member) {
            $this->group->appoint($member, 'member');
        }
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

    private function event(array $changes = []): Event
    {
        $this->actingAs($this->owner)->post('/groups/walkers/events', [
            'title' => 'Hike', 'date' => '2026-12-18', 'start_time' => '09:00', 'audience' => 'group', 'guest_limit' => 2,
            'admissions' => [['name' => 'Adult', 'capacity' => 2], ['name' => 'Child', 'capacity' => 1]], ...$changes,
        ])->assertSessionHasNoErrors();

        return $this->group->events()->orderBy('id', 'desc')->firstOrFail();
    }

    private function kind(Event $event, string $name): string
    {
        return collect($event->settings->admissions)->firstWhere('name', $name)['id'];
    }

    private function url(Event $event, string $more = ''): string
    {
        return "/groups/walkers/events/{$event->uuid}{$more}";
    }

    private function say(Event $event, User $user, array $more = [], string $answer = 'going')
    {
        return $this->actingAs($user)->post($this->url($event, '/response'), ['answer' => $answer, ...$more]);
    }

    private function answerOf(Event $event, User $user): ?string
    {
        return $event->responses()->where('user_id', $user->id)->value('answer');
    }

    public function test_a_leader_sets_kinds_of_place_and_they_keep_their_identity_when_the_event_is_saved_again(): void
    {
        $event = $this->event();
        $ids = collect($event->settings->admissions)->pluck('id', 'name')->all();
        $this->assertCount(2, $ids);
        $this->assertSame(2, $event->settings->admissions[0]['capacity']);

        $values = GroupEvents::formValues($event)['admissions'];
        $this->actingAs($this->owner)->put($this->url($event), [
            'title' => 'Hike', 'date' => '2026-12-18', 'start_time' => '09:00', 'audience' => 'group', 'admissions' => [...$values, ['name' => 'Volunteer', 'capacity' => '']],
        ])->assertSessionHasNoErrors();
        $again = collect($event->refresh()->settings->admissions);
        $this->assertSame($ids['Adult'], $again->firstWhere('name', 'Adult')['id']);
        $this->assertNull($again->firstWhere('name', 'Volunteer')['capacity']);
    }

    public function test_kinds_are_limited_in_number_and_must_have_distinct_names(): void
    {
        $base = ['title' => 'Hike', 'date' => '2026-12-18', 'start_time' => '09:00', 'audience' => 'group'];
        $seven = array_map(fn ($n) => ['name' => "Kind {$n}"], range(1, 7));
        $this->actingAs($this->owner)->post('/groups/walkers/events', [...$base, 'admissions' => $seven])->assertSessionHasErrors('admissions');
        $this->actingAs($this->owner)->post('/groups/walkers/events', [...$base, 'admissions' => [['name' => 'Adult'], ['name' => 'adult']]])->assertSessionHasErrors();
        $this->actingAs($this->owner)->post('/groups/walkers/events', [...$base, 'admissions' => [['name' => '', 'capacity' => 1]]])->assertSessionHasErrors();
    }

    public function test_a_person_must_choose_a_kind_from_the_list_and_each_kind_has_its_own_limit(): void
    {
        $event = $this->event();
        [$adult, $child] = [$this->kind($event, 'Adult'), $this->kind($event, 'Child')];

        $this->say($event, $this->ana)->assertSessionHasErrors('admission');
        $this->say($event, $this->ana, ['admission' => 'nope'])->assertSessionHasErrors('admission');
        $this->say($event, $this->ana, ['admission' => $adult])->assertSessionHasNoErrors();
        $this->say($event, $this->ben, ['admission' => $adult]);
        $this->say($event, $this->cy, ['admission' => $adult]);
        $this->assertSame(['going', 'going', 'waitlisted'], [$this->answerOf($event, $this->ana), $this->answerOf($event, $this->ben), $this->answerOf($event, $this->cy)]);

        $rsvp = $this->actingAs($this->ana)->get($this->url($event))->viewData('page')['props']['rsvp'];
        $this->assertSame(['Adult' => 0, 'Child' => 1], collect($rsvp['admissions'])->pluck('left', 'name')->all());
        $this->assertTrue(collect($rsvp['admissions'])->firstWhere('name', 'Adult')['full']);

        // Cy changes to a kind that has room and is let in.
        $this->actingAs($this->cy)->post($this->url($event, '/response'), ['answer' => 'interested']);
        $this->say($event, $this->cy, ['admission' => $child]);
        $this->assertSame('going', $this->answerOf($event, $this->cy));
    }

    public function test_guests_take_the_kind_chosen_for_them_or_the_persons_own_and_a_full_kind_waits(): void
    {
        $event = $this->event(['guest_limit' => 3]);
        [$adult, $child] = [$this->kind($event, 'Adult'), $this->kind($event, 'Child')];

        $this->say($event, $this->ana, ['admission' => $adult, 'guests' => ['Kid', 'Pal'], 'guest_admissions' => [$child, '']])->assertSessionHasNoErrors();
        $this->assertSame('going', $this->answerOf($event, $this->ana));
        $this->assertSame(['' => 0, $adult => 2, $child => 1], array_merge(['' => 0], $event->responses()->firstOrFail()->needs()));

        // The child place and both adult places are in use, so Ben waits whatever he chooses.
        $this->say($event, $this->ben, ['admission' => $adult, 'guests' => ['Small'], 'guest_admissions' => [$child]]);
        $this->assertSame('waitlisted', $this->answerOf($event, $this->ben));
        $this->say($event, $this->cy, ['admission' => $child]);
        $this->assertSame('waitlisted', $this->answerOf($event, $this->cy));

        // A guest of a kind with no room cannot be added by someone already going.
        $this->say($event, $this->ana, ['admission' => $adult, 'guests' => ['Kid', 'Pal', 'Third']])->assertSessionHas('error');
        $this->assertCount(2, $event->responses()->where('user_id', $this->ana->id)->firstOrFail()->guests);
    }

    public function test_a_place_that_opens_goes_to_the_first_person_waiting_for_that_kind(): void
    {
        $event = $this->event(['guest_limit' => 0]);
        [$adult, $child] = [$this->kind($event, 'Adult'), $this->kind($event, 'Child')];
        $this->say($event, $this->ana, ['admission' => $child]);
        $this->say($event, $this->ben, ['admission' => $adult]);
        $dee = $this->person();
        $this->group->appoint($dee, 'member');
        $this->say($event, $dee, ['admission' => $adult]);
        CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinute());
        $this->say($event, $this->cy, ['admission' => $adult]);
        $eve = $this->person();
        $this->group->appoint($eve, 'member');
        CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinute());
        $this->say($event, $eve, ['admission' => $child]);
        $this->assertSame(['going', 'going', 'going', 'waitlisted', 'waitlisted'], array_map(fn ($u) => $this->answerOf($event, $u), [$this->ana, $this->ben, $dee, $this->cy, $eve]));

        // A child place opens: Cy, who is first but wants an adult place, stays; Eve, waiting for a child place, goes in.
        $this->say($event, $this->ana, [], 'declined');
        $this->assertSame('waitlisted', $this->answerOf($event, $this->cy));
        $this->assertSame('going', $this->answerOf($event, $eve));
    }

    public function test_a_leader_adds_a_guest_of_a_kind_only_where_that_kind_has_room(): void
    {
        $event = $this->event();
        $child = $this->kind($event, 'Child');
        $this->actingAs($this->owner)->post($this->url($event, '/guests'), ['name' => 'Joe', 'admission' => $child])->assertSessionHas('success');
        $this->actingAs($this->owner)->post($this->url($event, '/guests'), ['name' => 'Ann', 'admission' => $child])->assertSessionHas('error', __('groups.refused.no_room_for_name'));
        $this->assertSame($child, EventGuest::firstOrFail()->admission);
        $this->actingAs($this->owner)->post($this->url($event, '/guests'), ['name' => 'Ann'])->assertSessionHas('success');
    }

    public function test_where_asked_each_guest_answers_the_questions_and_only_those_who_run_the_event_see_them(): void
    {
        $event = $this->event(['admissions' => [], 'questions' => [['label' => 'Allergies', 'kind' => 'text', 'required' => true]], 'guest_questions' => true]);
        $question = $event->settings->questions[0]['id'];
        $rsvp = $this->actingAs($this->ana)->get($this->url($event))->viewData('page')['props']['rsvp'];
        $this->assertTrue($rsvp['guestQuestions']);

        $this->say($event, $this->ana, ['answers' => [$question => 'None'], 'guests' => ['Sam'], 'guest_answers' => [[]]])
            ->assertSessionHasErrors("guest_answers.0.{$question}");
        $this->assertNull($event->responses()->first());

        $this->say($event, $this->ana, ['answers' => [$question => 'None'], 'guests' => ['Sam'], 'guest_answers' => [[$question => 'Peanuts']]])->assertSessionHasNoErrors();
        $stored = $event->responses()->firstOrFail();
        $this->assertSame('Peanuts', $stored->guest_answers[0][0]['answer']);

        $this->say($event, $this->ben);
        $roster = $this->actingAs($this->owner)->get($this->url($event))->viewData('page')['props']['rsvp']['roster']['going'];
        $this->assertSame('Peanuts', collect($roster)->firstWhere('name', $this->ana->name)['guestAnswers'][0][0]['answer']);
        $this->assertNull($this->actingAs($this->ben)->get($this->url($event))->viewData('page')['props']['rsvp']['roster']);

        // Without the setting a guest is not asked.
        $plain = $this->event(['admissions' => [], 'questions' => [['label' => 'Allergies', 'kind' => 'text', 'required' => true]], 'title' => 'Plain']);
        $this->say($plain, $this->cy, ['answers' => [$plain->settings->questions[0]['id'] => 'None'], 'guests' => ['Sam']])->assertSessionHasNoErrors();
        $this->assertSame('going', $this->answerOf($plain, $this->cy));
    }

    public function test_an_event_without_kinds_works_as_before(): void
    {
        $event = $this->event(['admissions' => [], 'capacity' => 1]);
        $this->say($event, $this->ana)->assertSessionHasNoErrors();
        $this->say($event, $this->ben);
        $this->assertSame(['going', 'waitlisted'], [$this->answerOf($event, $this->ana), $this->answerOf($event, $this->ben)]);
        $this->assertSame([], $this->actingAs($this->ana)->get($this->url($event))->viewData('page')['props']['rsvp']['admissions']);
    }
}
