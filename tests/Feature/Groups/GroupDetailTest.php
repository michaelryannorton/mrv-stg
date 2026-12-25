<?php

namespace Tests\Feature\Groups;

use App\Models\Category;
use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventSetting;
use App\Models\Report;
use App\Models\User;
use App\Models\Venue;
use App\Support\Groups\Invitations;
use App\Support\PublicEventCard;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GroupDetailTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    private User $ana;

    private User $ben;

    private Venue $venue;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        CarbonImmutable::setTestNow('2026-12-14 12:00:00');
        Notification::fake();
        Storage::fake('public');
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        [$this->owner, $this->ana, $this->ben] = [$this->person(), $this->person(), $this->person()];
        $this->group->appoint($this->owner, 'owner');
        $this->group->appoint($this->ana, 'member');
        $this->group->appoint($this->ben, 'member');
        $this->venue = Venue::create([
            'name' => 'Example Hall', 'slug' => 'example-hall', 'address_line_1' => '5 Sample Street', 'city' => 'Barstow',
            'state' => 'CA', 'postal_code' => '92311', 'phone' => '760-555-0100', 'website_url' => 'https://hall.example.org',
        ]);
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
        return ['title' => 'Coffee', 'date' => '2026-12-18', 'start_time' => '09:00', 'audience' => 'group', ...$changes];
    }

    private function event(array $changes = [], ?User $by = null): Event
    {
        $this->actingAs($by ?? $this->owner)->post('/groups/walkers/events', $this->values($changes))->assertSessionHasNoErrors();

        return $this->group->events()->latest('id')->firstOrFail();
    }

    private function url(Event $event, string $more = ''): string
    {
        return "/groups/walkers/events/{$event->uuid}{$more}";
    }

    private function page(Event $event, User $user): array
    {
        return $this->actingAs($user)->get($this->url($event))->assertOk()->viewData('page')['props'];
    }

    private function upload(Event $event, array $more = [], ?User $by = null)
    {
        return $this->actingAs($by ?? $this->owner)->post($this->url($event, '/picture'), [
            'no_ai' => true, 'picture' => UploadedFile::fake()->image('walk.jpg', 1200, 800), 'alt' => 'People walking', 'agreed' => true, ...$more,
        ]);
    }

    public function test_access_ages_and_photos_are_kept_and_shown_to_members_only(): void
    {
        $event = $this->event([
            'audience' => 'public', 'place' => 'Example Hall', 'venue_id' => $this->venue->id,
            'access' => ['step_free' => 'yes', 'parking' => 'no', 'shade' => '', 'notes' => 'Side door', 'unknown' => 'x'],
            'ages' => 'family', 'photos' => true,
        ]);

        $details = $this->page($event, $this->ana)['details'];
        $this->assertSame(['step_free' => 'yes', 'parking' => 'no', 'notes' => 'Side door'], $details['access']);
        $this->assertSame(['family', true], [$details['ages'], $details['photos']]);
        $this->assertSame('760-555-0100', $details['venue']['phone']);

        // The venue record is beside the event: the public list shows the place name and no street address.
        $public = Event::whereKey($event->id)->firstOrFail();
        $this->assertNull($public->venue_id);
        $card = json_encode(PublicEventCard::make($public->load(PublicEventCard::RELATIONS), null, true));
        $this->assertStringContainsString('Example Hall', $card);
        $this->assertStringNotContainsString('Sample Street', $card);
        $this->assertStringNotContainsString('Side door', $card);
    }

    public function test_the_venue_record_is_dropped_once_the_place_is_renamed(): void
    {
        $event = $this->event(['place' => 'My kitchen', 'venue_id' => $this->venue->id]);
        $this->assertNull($event->settings->venue_id);
        $this->actingAs($this->owner)->post('/groups/walkers/events', $this->values(['access' => ['step_free' => 'maybe']]))
            ->assertSessionHasErrors('access.step_free');
    }

    public function test_places_are_offered_again_without_telling_a_member_a_hidden_address(): void
    {
        $this->group->update(['members_can_schedule' => true]);
        $this->event(['place' => 'Park', 'address' => '1 Open Road', 'access' => ['shade' => 'yes']]);
        $this->event(['place' => 'A home', 'address' => '2 Private Lane', 'hide_location' => true]);
        $this->event(['place' => 'Secret plan', 'draft' => true]);

        $places = fn (User $user) => $this->actingAs($user)->get('/groups/walkers/events/new')->viewData('page')['props']['places'];
        $leader = $places($this->owner);
        $this->assertEqualsCanonicalizing(['Park', 'A home', 'Secret plan'], array_column($leader['own'], 'name'));
        $member = $places($this->ana);
        $this->assertSame(['Park'], array_column($member['own'], 'name'));
        $this->assertSame('yes', $member['own'][0]['access']['shade']);
        $this->assertStringNotContainsString('Private Lane', json_encode($member));
        $this->assertSame('5 Sample Street, Barstow, CA 92311', $member['venues'][0]['address']);
    }

    public function test_topics_start_from_the_group_and_can_be_changed(): void
    {
        [$walking, $art] = [Category::create(['name' => 'Walking', 'slug' => 'walking-t']), Category::create(['name' => 'Art', 'slug' => 'art-t'])];
        $this->group->categories()->sync([$walking->id]);

        $event = $this->event();
        $this->assertSame([$walking->id], $event->categories()->pluck('categories.id')->all());
        $this->actingAs($this->owner)->put($this->url($event), $this->values(['category_ids' => [$art->id]]))->assertSessionHasNoErrors();
        $this->assertSame([$art->id], $event->categories()->pluck('categories.id')->all());

        $first = $this->event(['repeat' => 'weekly', 'category_ids' => [$art->id], 'access' => ['restroom' => 'yes']]);
        $later = $this->group->events()->where('group_series_id', $first->group_series_id)->where('series_index', 4)->firstOrFail();
        $this->assertSame([$art->id], $later->categories()->pluck('categories.id')->all());
        $this->assertSame(['restroom' => 'yes'], $later->settings->access);
    }

    public function test_a_picture_needs_agreement_and_a_person_who_runs_the_event(): void
    {
        $event = $this->event();
        $this->upload($event, by: $this->ana)->assertForbidden();
        $this->upload($event, ['agreed' => false])->assertSessionHasErrors('agreed');
        $this->upload($event, ['no_ai' => true, 'picture' => UploadedFile::fake()->create('notes.pdf', 10)])->assertSessionHasErrors('picture');

        $this->upload($event)->assertSessionHasNoErrors();
        $picture = $this->page($event, $this->ana)['picture'];
        $this->assertStringStartsWith('/storage/group-events/', $picture['src']);
        $this->assertSame('People walking', $picture['alt']);
        Storage::disk('public')->assertExists(str_replace('/storage/', '', $picture['src']));
        $this->assertNull($event->refresh()->primary_image_path);

        $this->actingAs($this->owner)->delete($this->url($event, '/picture'))->assertRedirect();
        Storage::disk('public')->assertMissing(str_replace('/storage/', '', $picture['src']));
        $this->assertNull($this->page($event, $this->ana)['picture']);
    }

    public function test_later_dates_share_a_picture_that_goes_when_none_uses_it(): void
    {
        $series = $this->event(['repeat' => 'weekly'])->group_series_id;
        $date = fn (int $index) => $this->group->events()->where('group_series_id', $series)->orderBy('series_index')->skip($index)->firstOrFail();
        $first = $date(0);

        $this->upload($first, ['later_dates' => true])->assertSessionHasNoErrors();
        $src = $this->page($date(3), $this->ana)['picture']['src'];
        $file = str_replace('/storage/', '', $src);

        $this->actingAs($this->owner)->delete($this->url($first, '/picture'))->assertRedirect();
        Storage::disk('public')->assertExists($file);
        $this->assertSame($src, $this->page($date(3), $this->ana)['picture']['src']);

        $this->actingAs($this->owner)->delete($this->url($date(1), '/picture'), ['later_dates' => true])->assertRedirect();
        Storage::disk('public')->assertMissing($file);
        $this->assertSame(0, EventSetting::whereNotNull('picture_key')->count());
    }

    public function test_reports_about_a_leaders_event_go_to_administrators_and_a_members_also_to_leaders(): void
    {
        $this->group->update(['members_can_schedule' => true]);
        $leaders = $this->event(['title' => 'By a leader']);
        $members = $this->event(['title' => 'By a member'], $this->ben);
        $report = ['category' => 'spam', 'description' => 'Selling something'];

        $this->assertTrue($this->page($leaders, $this->ana)['canReport']);
        $this->assertFalse($this->page($members, $this->ben)['canReport']);
        $this->actingAs($this->ben)->post($this->url($members, '/report'), $report)->assertForbidden();
        $this->actingAs($this->person())->post($this->url($members, '/report'), $report)->assertNotFound();

        $this->actingAs($this->ana)->post($this->url($leaders, '/report'), $report)->assertSessionHasNoErrors();
        $this->actingAs($this->ana)->post($this->url($members, '/report'), $report)->assertSessionHasNoErrors();

        $this->assertSame([true, false], Report::orderBy('id')->pluck('admin_only')->all());
        $seen = $this->actingAs($this->owner)->get('/groups/walkers/reports')->viewData('page')['props']['reports'];
        $this->assertSame(['Event: By a member'], array_column($seen, 'about'));
    }

    public function test_an_administrator_sees_the_reported_event_and_can_take_its_picture_off(): void
    {
        $admin = User::factory()->create()->assignRole('administrator');
        $event = $this->event();
        $this->upload($event);
        $src = $this->page($event, $this->ana)['picture']['src'];
        $this->actingAs($this->ana)->post($this->url($event, '/report'), ['category' => 'photo_of_me'])->assertSessionHasNoErrors();
        $report = Report::firstOrFail();

        $props = $this->actingAs($admin)->get("/admin/reports/{$report->id}")->assertOk()->viewData('page')['props'];
        $this->assertStringEndsWith($this->url($event), $props['eventUrl']);
        $this->assertTrue($props['canRemovePicture']);
        $this->actingAs($admin)->put("/admin/reports/{$report->id}", ['status' => 'open', 'action' => 'remove_picture'])->assertRedirect();

        // The person who reported it no longer sees the event at all.
        $this->actingAs($this->ana)->get($this->url($event))->assertNotFound();
        $this->assertNull($this->page($event, $this->ben)['picture']);
        // The report still holds its copy.
        Storage::disk('public')->assertExists(str_replace('/storage/', '', $src));
    }
}
