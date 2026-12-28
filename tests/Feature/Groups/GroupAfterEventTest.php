<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventCheckin;
use App\Models\EventFeedback;
use App\Models\GroupExportLog;
use App\Models\Report;
use App\Models\User;
use App\Support\Account\AccountRemoval;
use App\Support\Groups\EventHosts;
use App\Support\Groups\EventQuestions;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\Invitations;
use App\Support\Weather\TemperatureCorrection;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Role;
use Tests\Support\WeatherDatabase;
use Tests\TestCase;

class GroupAfterEventTest extends TestCase
{
    use RefreshDatabase;
    use WeatherDatabase;

    private CommunityGroup $group;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        foreach (['administrator', 'resident'] as $role) {
            Role::findOrCreate($role);
        }
        $this->useWeatherDatabase();
        $this->insertWeatherRows('cities', [['id' => 1, 'name' => 'Victorville'], ['id' => 2, 'name' => 'Barstow']]);
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active', 'city' => 'Victorville']);
        $this->owner = $this->person('Olive Owner', 'owner');
    }

    private function person(string $name, ?string $role = 'member'): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->assignRole('resident');
        Invitations::recordTerms($user);
        if ($role !== null) {
            $this->group->appoint($user, $role);
        }

        return $user;
    }

    /** @return array<string, mixed> */
    private function data(array $with = []): array
    {
        return [
            'title' => 'Ridge walk', 'date' => CarbonImmutable::now(GroupEvents::ZONE)->addDays(10)->toDateString(), 'start_time' => '09:00',
            'audience' => 'group', ...$with,
        ];
    }

    private function event(array $with = []): Event
    {
        return GroupEvents::save($this->group, $this->owner, $this->data($with));
    }

    /** An event that ended this long ago, which this person said they would go to. */
    private function past(User $went, int $daysAgo = 2, array $with = []): Event
    {
        $event = $this->event($with);
        $event->responses()->create(['user_id' => $went->id, 'answer' => 'going']);
        $event->update(['start_at' => now()->subDays($daysAgo), 'end_at' => now()->subDays($daysAgo)->addHour()]);

        return $event->fresh();
    }

    private function url(Event $event, string $more = ''): string
    {
        return "/groups/walkers/events/{$event->uuid}".($more === '' ? '' : "/{$more}");
    }

    /** @return array<string, mixed> the page's props as this person is sent them */
    private function props(User $user, Event $event): array
    {
        return $this->actingAs($user)->get($this->url($event))->assertOk()->viewData('page')['props'];
    }

    public function test_feedback_is_for_those_who_were_there_for_a_month_after(): void
    {
        $went = $this->person('Gil Going');
        $stayed = $this->person('Sam Stayed');
        $walkIn = $this->person('Wen Walkin');
        $event = $this->past($went);
        EventCheckin::create(['event_id' => $event->id, 'user_id' => $walkIn->id, 'checked_by' => $this->owner->id]);
        $ahead = $this->event();
        $ahead->responses()->create(['user_id' => $went->id, 'answer' => 'going']);
        $old = $this->past($went, 32);

        $this->actingAs($stayed)->post($this->url($event, 'feedback'), ['rating' => 4])->assertForbidden();
        $this->actingAs($went)->post($this->url($ahead, 'feedback'), ['rating' => 4])->assertForbidden();
        $this->actingAs($went)->post($this->url($old, 'feedback'), ['rating' => 4])->assertForbidden();
        $this->actingAs($went)->post($this->url($event, 'feedback'), [])->assertSessionHasErrors('rating');
        $this->actingAs($went)->post($this->url($event, 'feedback'), ['rating' => 6])->assertSessionHasErrors('rating');

        $this->actingAs($walkIn)->post($this->url($event, 'feedback'), ['comment' => 'Lovely'])->assertSessionHas('success');
        $this->actingAs($went)->post($this->url($event, 'feedback'), ['rating' => 2])->assertSessionHas('success');
        $this->actingAs($went)->post($this->url($event, 'feedback'), ['rating' => 5])->assertSessionHas('success');
        $this->assertSame(2, EventFeedback::count());
        $this->assertSame(5, EventFeedback::where('user_id', $went->id)->value('rating'));
    }

    public function test_only_those_who_run_the_event_read_it_and_a_name_left_off_is_not_sent(): void
    {
        $went = $this->person('Gil Going');
        $host = $this->person('Hana Host');
        $event = $this->past($went);
        EventHosts::ask($event, $this->owner, $host, 'host', false)->update(['status' => 'accepted']);
        $this->actingAs($went)->post($this->url($event, 'feedback'), ['rating' => 3, 'comment' => 'Too hot', 'anonymous' => true]);

        $this->assertNull($this->props($went, $event)['feedback']['received']);
        $this->assertNull($this->props($this->person('Bea Bystander'), $event)['feedback']);
        foreach ([$this->owner, $host] as $reader) {
            $received = $this->props($reader, $event)['feedback']['received'];
            $this->assertSame(1, $received['count']);
            $this->assertEquals(3, $received['average']);
            $this->assertSame(['uuid', 'name', 'rating', 'comment', 'own'], array_keys($received['entries'][0]));
            $this->assertNull($received['entries'][0]['name']);
        }
    }

    public function test_a_leader_removes_feedback_and_its_writer_withdraws_their_own(): void
    {
        $went = $this->person('Gil Going');
        $event = $this->past($went);
        $this->actingAs($went)->post($this->url($event, 'feedback'), ['comment' => 'Rude words']);
        $row = EventFeedback::sole();

        $this->actingAs($went)->delete($this->url($event, "feedback/{$row->uuid}"))->assertForbidden();
        $this->actingAs($this->owner)->delete($this->url($event, "feedback/{$row->uuid}"))->assertSessionHas('success');
        $this->assertSame(0, $this->props($this->owner, $event)['feedback']['received']['count']);
        // Neither writing again nor withdrawing brings back the chance to write.
        $this->actingAs($went)->post($this->url($event, 'feedback'), ['comment' => 'Again'])->assertSessionHas('error');
        $this->actingAs($went)->delete($this->url($event, 'feedback'));
        $this->assertSame('Rude words', EventFeedback::sole()->comment);

        $other = $this->past($went);
        $this->actingAs($went)->post($this->url($other, 'feedback'), ['rating' => 4]);
        $this->actingAs($went)->delete($this->url($other, 'feedback'))->assertSessionHas('success');
        $this->assertSame(0, EventFeedback::where('event_id', $other->id)->count());
    }

    public function test_reported_feedback_goes_to_administrators_and_the_reporter_is_not_told_who_wrote_it(): void
    {
        $went = $this->person('Gil Going');
        $event = $this->past($went);
        $this->actingAs($went)->post($this->url($event, 'feedback'), ['comment' => 'A threat', 'anonymous' => true]);
        $row = EventFeedback::sole();
        $report = ['category' => Report::CATEGORIES[0], 'details' => 'Look at this'];

        $this->actingAs($this->person('Bea Bystander'))->post($this->url($event, "feedback/{$row->uuid}/report"), $report)->assertForbidden();
        $this->actingAs($this->owner)->post($this->url($event, "feedback/{$row->uuid}/report"), $report)->assertSessionHas('success');

        $filed = Report::sole();
        $this->assertTrue($filed->admin_only);
        $this->assertSame($went->id, $filed->subject_user_id);
        $this->assertSame('A threat', $filed->snapshot['text']);
        $this->assertStringNotContainsString('Gil', $filed->about());
    }

    public function test_a_leader_who_reports_feedback_stops_seeing_it_and_the_average_changes_for_them_only(): void
    {
        $second = $this->person('Cora Coorganizer', 'co_organizer');
        $went = $this->person('Gil Going');
        $also = $this->person('Ann Also');
        $event = $this->past($went);
        $event->responses()->create(['user_id' => $also->id, 'answer' => 'going']);
        $this->actingAs($went)->post($this->url($event, 'feedback'), ['rating' => 1, 'comment' => 'Awful and rude']);
        $this->actingAs($also)->post($this->url($event, 'feedback'), ['rating' => 5, 'comment' => 'Lovely']);
        $row = EventFeedback::where('user_id', $went->id)->firstOrFail();

        $this->actingAs($this->owner)->post($this->url($event, "feedback/{$row->uuid}/report"), ['category' => Report::CATEGORIES[0]])
            ->assertSessionHas('success', __('groups.done.report_sent_hidden'));

        $this->assertSame($row->id, Report::sole()->event_feedback_id);
        $mine = $this->props($this->owner, $event)['feedback']['received'];
        $this->assertSame(1, $mine['count']);
        $this->assertEquals(5, $mine['average']);
        $theirs = $this->props($second, $event)['feedback']['received'];
        $this->assertSame(2, $theirs['count']);
        $this->assertEquals(3, $theirs['average']);

        $this->actingAs($this->owner)->get('/groups/blocked')
            ->assertInertia(fn ($page) => $page->has('hidden', 1)->where('hidden.0.kind', 'feedback')->where('hidden.0.text', fn ($text) => str_contains($text, 'Awful and rude')));
        $this->post('/groups/blocked/hidden/'.Report::sole()->id.'/show')->assertSessionHas('success');
        $this->assertSame(2, $this->props($this->owner, $event)['feedback']['received']['count']);
    }

    public function test_removing_an_account_removes_what_that_person_wrote(): void
    {
        $went = $this->person('Gil Going');
        $event = $this->past($went);
        $this->actingAs($went)->post($this->url($event, 'feedback'), ['comment' => 'Mine']);

        app(AccountRemoval::class)->remove($went);

        $this->assertSame(0, EventFeedback::count());
    }

    public function test_the_member_list_is_for_leaders_holds_no_email_and_is_recorded(): void
    {
        $formula = $this->person('=HYPERLINK("http://example.com")');

        $this->actingAs($formula)->get('/groups/walkers/members/export')->assertForbidden();
        $this->actingAs($this->person('Mo Moderator', 'moderator'))->get('/groups/walkers/members/export')->assertForbidden();
        $csv = $this->actingAs($this->owner)->get('/groups/walkers/members/export')->assertOk()->streamedContent();

        $this->assertStringContainsString('Olive Owner', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('@', $csv);
        $this->assertSame(['members', 3, $this->owner->id], array_values(GroupExportLog::sole()->only(['kind', 'rows', 'user_id'])));
    }

    public function test_an_events_list_carries_answers_guests_and_waiver_for_those_who_run_it(): void
    {
        $walker = $this->person('Wil Walker');
        $event = $this->event(['waiver' => 'At your own risk.', 'questions' => [['label' => 'Which pace?', 'kind' => 'text', 'required' => false]]]);
        $id = $event->settings->questions[0]['id'];
        $event->responses()->create([
            'user_id' => $walker->id, 'answer' => 'going', 'guests' => ['Pat'],
            'answers' => [['id' => $id, 'question' => 'Which pace?', 'answer' => '-slow'], ['id' => 'gone', 'question' => 'Old one?', 'answer' => 'Yes']],
        ]);
        EventQuestions::accept($event, $walker);

        $this->actingAs($walker)->get($this->url($event, 'export'))->assertForbidden();
        $csv = $this->actingAs($this->owner)->get($this->url($event, 'export'))->assertOk()->streamedContent();

        $lines = array_values(array_filter(explode("\n", str_replace("\xEF\xBB\xBF", '', $csv))));
        $this->assertSame(['Name', 'Reply', 'Guests', 'Checked in', 'Waiver accepted', 'Which pace?', 'Old one?'], str_getcsv($lines[0], ',', '"', ''));
        $this->assertSame(['Wil Walker', 'Going', 'Pat', 'No', 'Yes', "'-slow", 'Yes'], str_getcsv($lines[1], ',', '"', ''));
        $this->assertSame($event->id, GroupExportLog::sole()->event_id);
    }

    public function test_the_flyer_keeps_a_hidden_address_off_paper_and_the_sheet_lists_those_going(): void
    {
        $walker = $this->person('Wil Walker');
        $helper = $this->person('Hal Helper');
        $event = $this->event(['address' => '123 Hidden Road', 'hide_location' => true, 'join_url' => 'https://meet.example.com/secret', 'waiver' => 'At your own risk.']);
        $event->responses()->create(['user_id' => $walker->id, 'answer' => 'going', 'guests' => ['Pat']]);
        $event->responses()->create(['user_id' => $helper->id, 'answer' => 'interested']);
        EventHosts::ask($event, $this->owner, $helper, 'helper', false)->update(['status' => 'accepted']);

        $flyer = $this->actingAs($this->owner)->get($this->url($event, 'flyer'))->assertOk()->viewData('page')['props']['event'];
        $this->assertNull($flyer['address']);
        $this->assertTrue($flyer['addressLater']);
        $this->assertStringNotContainsString('secret', json_encode($flyer));
        $this->actingAs($walker)->get($this->url($event, 'flyer'))->assertForbidden();
        $this->actingAs($helper)->get($this->url($event, 'flyer'))->assertForbidden();
        $this->actingAs($walker)->get($this->url($event, 'sign-in-sheet'))->assertForbidden();

        $this->actingAs($helper)->get($this->url($event, 'sign-in-sheet'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('people', 1)
            ->where('people.0.name', 'Wil Walker')
            ->where('people.0.guests', ['Pat'])
            ->where('people.0.accepted', false));
    }

    public function test_an_outdoor_event_shows_the_record_for_the_date_and_readings_only_close_to_it(): void
    {
        $far = $this->event(['outdoors' => true, 'weather_city_id' => 1]);
        $date = CarbonImmutable::instance($far->start_at)->setTimezone(GroupEvents::ZONE);
        $this->insertWeatherRows('weather_daily', [
            ['city_id' => 1, 'date' => $date->subYears(2)->toDateString(), 'temp_max_f' => 100, 'temp_min_f' => 70],
            ['city_id' => 1, 'date' => $date->subYears(1)->toDateString(), 'temp_max_f' => 104, 'temp_min_f' => 72],
            ['city_id' => 1, 'date' => '2016-'.$date->format('m-d'), 'temp_max_f' => 10, 'temp_min_f' => 5],
            ['city_id' => 2, 'date' => $date->subYears(1)->toDateString(), 'temp_max_f' => 50, 'temp_min_f' => 30],
        ], ['temp_max_f' => 'REAL', 'temp_min_f' => 'REAL']);
        $this->insertWeatherRows('live_conditions_log', [
            ['city_id' => 1, 'observed_at' => now(GroupEvents::ZONE)->subMinutes(20)->format('Y-m-d H:i:s'), 'temp_f' => 88.4, 'condition_text' => 'Clear'],
        ], ['temp_f' => 'REAL']);

        $weather = $this->props($this->owner, $far)['weather'];
        // The model's values corrected as on the weather pages, 2016 left out.
        $correction = TemperatureCorrection::load();
        $usual = fn (string $which, array $values) => (int) round(collect($values)
            ->map(fn (int $value, int $ago) => round($correction->value(1, $which, $date->subYears($ago)->toDateString(), $value), 1))->avg());
        $this->assertSame(['Victorville', $usual('high', [2 => 100, 1 => 104]), $usual('low', [2 => 70, 1 => 72])], [$weather['town'], $weather['typical']['high'], $weather['typical']['low']]);
        $this->assertNull($weather['now']);

        $far->update(['start_at' => now()->addHours(3), 'end_at' => null]);
        $this->assertSame(88, $this->props($this->owner, $far->fresh())['weather']['now']['temp']);
        $this->assertNull($this->props($this->owner, $this->event())['weather']);
    }

    public function test_a_town_is_picked_from_the_weather_list_and_the_page_stands_without_the_weather(): void
    {
        $this->actingAs($this->owner)->get('/groups/walkers/events/new')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('towns.0.name', 'Barstow')->where('groupCity', 'Victorville'));
        $this->actingAs($this->owner)->post('/groups/walkers/events', $this->data(['outdoors' => true, 'weather_city_id' => 99]))
            ->assertSessionHasErrors('weather_city_id');
        $event = $this->event(['outdoors' => true, 'weather_city_id' => 1]);

        config(['database.connections.weather.database' => '/nowhere/weather.sqlite']);
        \DB::purge('weather');
        \Cache::flush();
        $this->assertNull($this->props($this->owner, $event)['weather']);
    }
}
