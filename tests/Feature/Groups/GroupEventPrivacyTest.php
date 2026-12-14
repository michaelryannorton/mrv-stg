<?php

namespace Tests\Feature\Groups;

use App\Models\Category;
use App\Models\Channel;
use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\User;
use App\Support\Groups\GroupEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * A group's private event appears on no public page, feed, count or staff list. Each surface is looked at with a public
 * event beside the private one, so that a surface which shows nothing at all does not pass.
 */
class GroupEventPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => false, 'groups.enabled' => true]);
        $this->admin = User::factory()->create()->assignRole('administrator');
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        $this->group->categories()->attach(Category::firstOrCreate(['slug' => 'arts'], ['name' => 'Arts'])->id);
    }

    private function event(string $title, array $changes = []): Event
    {
        return GroupEvents::save($this->group, $this->admin, [
            'title' => $title, 'date' => now()->addWeek()->toDateString(), 'start_time' => '18:00', 'place' => "{$title} hall",
            'address' => '9 Hidden Street', 'join_url' => 'https://meet.example.org/private-room', 'audience' => 'group', ...$changes,
        ]);
    }

    private function channel(): Channel
    {
        $channel = Channel::create(['name' => 'Music', 'slug' => 'music', 'status' => 'active']);
        $channel->categories()->attach($this->group->categories()->firstOrFail()->id);

        return $channel;
    }

    public function test_the_public_events_page_the_channel_page_and_the_calendar_file_show_only_the_public_one(): void
    {
        $private = $this->event('Secretmeeting');
        $public = $this->event('Openmeeting', ['audience' => 'public']);
        $this->channel();

        foreach (['/events', '/events?view=month&date='.now()->addWeek()->toDateString(), '/channels/music'] as $address) {
            $response = $this->get($address)->assertOk();
            $response->assertSee('Openmeeting')->assertDontSee('Secretmeeting');
            // Even for the public one, the street address and the online link stay with the members.
            $response->assertDontSee('Hidden Street')->assertDontSee('private-room');
        }

        $this->get("/events/{$private->uuid}/calendar.ics")->assertNotFound();
        $file = $this->get("/events/{$public->uuid}/calendar.ics")->assertOk()->getContent();
        $this->assertStringContainsString('Openmeeting', $file);
        $this->assertStringNotContainsString('Hidden Street', $file);
        $this->assertStringNotContainsString('private-room', $file);
    }

    public function test_the_staff_lists_and_counts_leave_private_events_out(): void
    {
        $private = $this->event('Secretmeeting');
        $this->event('Openmeeting', ['audience' => 'public']);
        $channel = $this->channel();

        $this->actingAs($this->admin)->get('/admin/events?status=published')->assertOk()->assertSee('Openmeeting')->assertDontSee('Secretmeeting');
        $this->actingAs($this->admin)->get('/curate/channels/music')->assertOk()->assertSee('Openmeeting')->assertDontSee('Secretmeeting');
        $this->actingAs($this->admin)->get("/admin/events/{$private->id}/edit")->assertNotFound();

        $this->assertSame(1, Event::published()->upcoming()->count());
        $this->assertSame(1, $channel->events()->count());
        $this->assertSame(1, Category::firstOrFail()->events()->count());
        $this->assertSame(2, $this->group->events()->count());
    }

    public function test_a_public_event_leaves_the_public_pages_when_it_stops_being_public_in_any_way(): void
    {
        $event = $this->event('Openmeeting', ['audience' => 'public']);
        $shown = fn () => Event::published()->whereKey($event->id)->exists();
        $this->assertTrue($shown());

        foreach (['cancelled', 'draft'] as $status) {
            $event->update(['status' => $status]);
            $this->assertFalse($shown(), $status);
        }
        $event->update(['status' => 'scheduled']);
        foreach (['draft', 'archived'] as $status) {
            $this->group->update(['status' => $status]);
            $this->assertFalse($shown(), "group {$status}");
        }
        $this->group->update(['status' => 'active']);
        // Anything but a plain "public" is private.
        $event->update(['group_audience' => null]);
        $this->assertFalse($shown());
    }

    public function test_an_event_without_a_group_is_as_public_as_before(): void
    {
        Event::create(['title' => 'Fair', 'slug' => 'fair', 'start_at' => now()->addDay(), 'status' => 'scheduled', 'editorial_status' => 'published']);

        $this->assertSame(1, Event::published()->count());
    }

    public function test_an_editor_taking_an_event_down_is_not_undone_by_the_group(): void
    {
        $event = $this->event('Openmeeting', ['audience' => 'public']);
        $event->update(['editorial_status' => 'rejected']);

        $saved = GroupEvents::save($this->group, $this->admin, [...GroupEvents::formValues($event), 'title' => 'Openmeeting again'], $event);

        $this->assertSame('rejected', $saved->editorial_status);
        $this->assertSame(0, Event::published()->count());
    }

    public function test_the_online_link_is_not_part_of_a_serialized_event(): void
    {
        $this->assertArrayNotHasKey('join_url', $this->event('Secretmeeting')->toArray());
    }

    /** A query on the table itself would not go through the rule, so the app has none. */
    public function test_nothing_reads_the_events_table_around_the_model(): void
    {
        $found = [];
        foreach ([...File::allFiles(app_path()), ...File::allFiles(base_path('routes'))] as $file) {
            if (preg_match("/(?:DB::table|->from|->join|->leftJoin)\\(\\s*['\"]events\\b/", $file->getContents())) {
                $found[] = $file->getRelativePathname();
            }
        }

        $this->assertSame([], $found);
    }
}
