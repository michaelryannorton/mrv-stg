<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\GroupEventSeries;
use App\Models\User;
use App\Notifications\GroupEventMail;
use App\Support\Groups\EventResponses;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\GroupNotices;
use App\Support\Groups\Invitations;
use App\Support\Groups\RepeatingEvents;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GroupSeriesTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        CarbonImmutable::setTestNow('2026-12-14 12:00:00');
        Notification::fake();
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        [$this->owner, $this->ana] = [$this->person(), $this->person()];
        $this->group->appoint($this->owner, 'owner');
        $this->group->appoint($this->ana, 'member');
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

    private function values(array $changes = []): array
    {
        return ['title' => 'Coffee', 'date' => '2026-12-18', 'start_time' => '09:00', 'audience' => 'group', 'repeat' => 'weekly', ...$changes];
    }

    private function series(array $changes = []): GroupEventSeries
    {
        $this->actingAs($this->owner)->post('/groups/walkers/events', $this->values($changes))->assertSessionHasNoErrors();

        return GroupEventSeries::latest('id')->firstOrFail();
    }

    private function date(GroupEventSeries $series, int $index): Event
    {
        return $series->events()->where('series_index', $index)->firstOrFail();
    }

    /** @return list<string> "date time title" of each date still there, in Pacific time */
    private function dates(GroupEventSeries $series): array
    {
        return $series->events()->orderBy('series_index')->get()
            ->map(fn (Event $e) => $e->start_at->setTimezone(GroupEvents::ZONE)->format('m-d H:i').' '.$e->title.($e->status === 'scheduled' ? '' : " {$e->status}"))
            ->all();
    }

    private function change(Event $event, array $changes): void
    {
        $this->actingAs($this->owner)
            ->put("/groups/walkers/events/{$event->uuid}", [...GroupEvents::formValues($event->fresh()), ...$changes])
            ->assertSessionHasNoErrors();
    }

    private function mail(User $user): array
    {
        GroupNotices::send();

        return Notification::sent($user, GroupEventMail::class)->pluck('kind')->all();
    }

    public static function rules(): array
    {
        return [
            'weekly, across the spring clock change' => ['weekly', '2027-03-07', [1 => '2027-03-14', 2 => '2027-03-21']],
            'every two weeks' => ['fortnightly', '2026-12-18', [1 => '2027-01-01']],
            'monthly by date, short month' => ['monthly_date', '2027-01-31', [1 => '2027-02-28', 2 => '2027-03-31']],
            'second Thursday' => ['monthly_weekday', '2027-01-14', [1 => '2027-02-11', 2 => '2027-03-11']],
            'fifth Thursday means the last' => ['monthly_weekday', '2026-12-31', [1 => '2027-01-28', 2 => '2027-02-25']],
        ];
    }

    #[DataProvider('rules')]
    public function test_the_dates_a_rule_gives(string $frequency, string $anchor, array $expected): void
    {
        foreach ($expected as $steps => $date) {
            $this->assertSame($date, RepeatingEvents::dateAt($frequency, CarbonImmutable::parse($anchor), $steps)->toDateString());
        }
    }

    public function test_dates_are_made_ninety_days_ahead_and_more_as_time_passes(): void
    {
        $series = $this->series();
        $this->assertSame(13, $series->events()->count());
        $this->assertSame('03-12 09:00 Coffee', $this->dates($series)[12]);
        $this->assertSame(0, RepeatingEvents::extend($series->fresh()));

        CarbonImmutable::setTestNow('2026-12-28 12:00:00');
        RepeatingEvents::extendAll();
        $this->assertSame(15, $series->events()->count());
    }

    public function test_an_end_date_stops_them(): void
    {
        $this->assertSame(3, $this->series(['until' => '2027-01-01'])->events()->count());
        $this->actingAs($this->owner)->post('/groups/walkers/events', $this->values(['until' => '2026-12-01']))->assertSessionHasErrors('until');
    }

    public function test_a_private_series_shows_nowhere_public_and_the_group_page_lists_the_next_two(): void
    {
        $series = $this->series(['title' => 'Quiet coffee']);
        $this->assertSame(0, Event::where('title', 'Quiet coffee')->count());

        $this->actingAs($this->ana)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->has('events.upcoming', 2));
        EventResponses::answer($this->date($series, 5), $this->ana, 'going', false);
        $this->actingAs($this->ana)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->has('events.upcoming', 3));
        $this->actingAs($this->ana)->get('/groups/walkers/events/'.$this->date($series, 0)->uuid)
            ->assertInertia(fn (Assert $page) => $page->has('series.others', 6));
    }

    public function test_a_change_to_one_date_stays_when_the_later_ones_change_together(): void
    {
        $series = $this->series(['until' => '2027-01-08']);
        $this->change($this->date($series, 2), ['title' => 'Holiday coffee', 'scope' => 'one']);
        $this->change($this->date($series, 1), ['title' => 'Coffee and code', 'start_time' => '10:00', 'scope' => 'following']);

        $this->assertSame(
            ['12-18 09:00 Coffee', '12-25 10:00 Coffee and code', '01-01 09:00 Holiday coffee', '01-08 10:00 Coffee and code'],
            $this->dates($series),
        );
        // A date made later starts from the changed values.
        CarbonImmutable::setTestNow('2026-12-15 12:00:00');
        $this->change($this->date($series, 1), ['until' => '2027-01-15', 'scope' => 'following']);
        $this->assertSame('01-15 10:00 Coffee and code', $this->dates($series)[4]);
    }

    public function test_moving_the_day_moves_the_later_dates_and_tells_each_person_once(): void
    {
        $series = $this->series(['until' => '2027-01-08']);
        foreach ([2, 3] as $index) {
            EventResponses::answer($this->date($series, $index), $this->ana, 'going', false);
        }
        GroupNotices::send();

        $this->change($this->date($series, 1), ['date' => '2026-12-24', 'until' => '2027-01-08', 'scope' => 'following']);

        $this->assertSame(['12-18 09:00 Coffee', '12-24 09:00 Coffee', '12-31 09:00 Coffee', '01-07 09:00 Coffee'], $this->dates($series));
        $this->assertSame(['confirmed', 'confirmed', 'changed_series'], $this->mail($this->ana));
    }

    public function test_an_earlier_last_date_removes_what_nobody_answered_and_cancels_the_rest(): void
    {
        $series = $this->series(['until' => '2027-01-08']);
        EventResponses::answer($this->date($series, 2), $this->ana, 'going', false);

        $this->change($this->date($series, 0), ['until' => '2026-12-25', 'scope' => 'following']);

        $this->assertSame(['12-18 09:00 Coffee', '12-25 09:00 Coffee', '01-01 09:00 Coffee cancelled'], $this->dates($series));
    }

    public function test_ending_a_series_cancels_the_answered_dates_and_sends_one_message(): void
    {
        $series = $this->series(['until' => '2027-01-15']);
        foreach ([2, 4] as $index) {
            EventResponses::answer($this->date($series, $index), $this->ana, 'going', false);
        }
        GroupNotices::send();
        $first = $this->date($series, 1);

        $this->actingAs($this->ana)->post("/groups/walkers/events/{$first->uuid}/end-series")->assertForbidden();
        $this->actingAs($this->owner)->post("/groups/walkers/events/{$first->uuid}/end-series")->assertRedirect('/groups/walkers');

        $this->assertSame(
            ['12-18 09:00 Coffee', '12-25 09:00 Coffee cancelled', '01-01 09:00 Coffee cancelled', '01-15 09:00 Coffee cancelled'],
            $this->dates($series),
        );
        $this->assertSame(['confirmed', 'confirmed', 'cancelled_series'], $this->mail($this->ana));
        CarbonImmutable::setTestNow('2027-02-01 12:00:00');
        RepeatingEvents::extendAll();
        $this->assertSame(4, $series->events()->count());
    }

    public function test_putting_one_date_back_does_not_lose_the_news_about_the_others(): void
    {
        $series = $this->series(['until' => '2027-01-01']);
        foreach ([1, 2] as $index) {
            EventResponses::answer($this->date($series, $index), $this->ana, 'going', false);
        }
        GroupNotices::send();
        $first = $this->date($series, 1);
        $this->actingAs($this->owner)->post("/groups/walkers/events/{$first->uuid}/end-series");
        $this->actingAs($this->owner)->delete("/groups/walkers/events/{$first->uuid}/cancel");

        $this->assertSame(['confirmed', 'confirmed', 'cancelled_series'], $this->mail($this->ana));
    }

    public function test_an_archived_group_gets_no_more_dates_and_a_takedown_carries_on(): void
    {
        $series = $this->series(['audience' => 'public']);
        $series->events()->orderByDesc('series_index')->first()->forceFill(['editorial_status' => 'rejected'])->save();
        CarbonImmutable::setTestNow('2026-12-21 12:00:00');
        RepeatingEvents::extendAll();
        $this->assertSame('rejected', $series->events()->orderByDesc('series_index')->value('editorial_status'));

        $this->group->update(['status' => 'archived']);
        CarbonImmutable::setTestNow('2027-01-21 12:00:00');
        $this->assertSame(0, RepeatingEvents::extend($series->fresh()));
    }

    public function test_an_event_can_be_duplicated_with_everything_but_its_date(): void
    {
        $series = $this->series(['capacity' => 8]);
        $from = $this->date($series, 0);

        $this->actingAs($this->owner)->get("/groups/walkers/events/new?from={$from->uuid}")->assertInertia(fn (Assert $page) => $page
            ->where('copy.title', 'Coffee')->where('copy.capacity', '8')->where('copy.date', ''));
    }
}
