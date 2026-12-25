<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\GroupPhoto;
use App\Models\Report;
use App\Models\User;
use App\Notifications\GroupReplyMail;
use App\Support\Groups\Conversations;
use App\Support\Groups\GroupEvents;
use App\Support\Groups\GroupMessages;
use App\Support\Groups\GroupNotices;
use App\Support\Groups\Invitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Whoever reports a conversation, reply, photo, announcement or event is not shown it again. Nobody else's view changes. */
class GroupReportHidingTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    private User $writer;

    private User $reporter;

    private User $bystander;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        Notification::fake();
        Storage::fake('local');
        foreach (['resident', 'administrator'] as $role) {
            Role::findOrCreate($role);
        }
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        [$this->owner, $this->writer, $this->reporter, $this->bystander] = [$this->person('owner'), $this->person('member'), $this->person('member'), $this->person('member')];
    }

    private function person(string $role): User
    {
        $user = User::factory()->create()->assignRole('resident');
        Invitations::recordTerms($user);
        $this->group->appoint($user, $role);

        return $user;
    }

    private function report(User $by, string $address): void
    {
        $this->actingAs($by)->post($address, ['category' => 'spam'])->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    private function event(string $title = 'River walk'): Event
    {
        return GroupEvents::save($this->group, $this->owner, ['title' => $title, 'date' => '2027-01-19', 'start_time' => '09:00', 'audience' => 'group']);
    }

    public function test_a_reported_conversation_is_gone_for_the_reporter_and_still_there_for_others(): void
    {
        $topic = Conversations::start($this->group, null, $this->writer, ['title' => 'Buy my thing', 'body' => 'Cheap.']);
        $kept = Conversations::start($this->group, null, $this->writer, ['title' => 'Parking', 'body' => 'By the library?']);

        $this->actingAs($this->reporter)->post("/groups/walkers/topics/{$topic->uuid}/report", ['category' => 'spam'])
            ->assertRedirect('/groups/walkers/topics')->assertSessionHas('success');

        $this->actingAs($this->reporter)->get('/groups/walkers/topics')->assertInertia(fn (Assert $page) => $page->has('topics', 1)->where('topics.0.title', 'Parking'));
        $this->actingAs($this->reporter)->get("/groups/walkers/topics/{$topic->uuid}")->assertNotFound();
        $this->actingAs($this->reporter)->get("/groups/walkers/topics/{$kept->uuid}")->assertOk();
        $this->actingAs($this->bystander)->get('/groups/walkers/topics')->assertInertia(fn (Assert $page) => $page->has('topics', 2));
        $this->actingAs($this->bystander)->get("/groups/walkers/topics/{$topic->uuid}")->assertOk();
        $this->assertSame(1, Report::where('reporter_id', $this->reporter->id)->count());
    }

    public function test_a_reported_reply_is_gone_for_the_reporter_and_not_counted(): void
    {
        $topic = Conversations::start($this->group, null, $this->owner, ['title' => 'Parking', 'body' => 'Where?']);
        $bad = Conversations::reply($topic, $this->writer, 'Buy my thing');
        Conversations::reply($topic, $this->writer, 'Behind the library.');

        $this->report($this->reporter, "/groups/walkers/topics/{$topic->uuid}/replies/{$bad->id}/report");

        $this->actingAs($this->reporter)->get("/groups/walkers/topics/{$topic->uuid}")
            ->assertInertia(fn (Assert $page) => $page->has('replies', 1)->where('replies.0.body', 'Behind the library.'));
        $this->actingAs($this->reporter)->get('/groups/walkers/topics')->assertInertia(fn (Assert $page) => $page->where('topics.0.replies', 1));
        $this->actingAs($this->bystander)->get("/groups/walkers/topics/{$topic->uuid}")->assertInertia(fn (Assert $page) => $page->has('replies', 2));
        $this->actingAs($this->bystander)->get('/groups/walkers/topics')->assertInertia(fn (Assert $page) => $page->where('topics.0.replies', 2));
    }

    public function test_a_reported_photo_is_gone_for_the_reporter(): void
    {
        $this->actingAs($this->writer)->post('/groups/walkers/photos', [
            'no_ai' => true, 'picture' => UploadedFile::fake()->image('walk.jpg', 1200, 800), 'caption' => 'At the river', 'consent' => true,
        ])->assertSessionHas('success');
        $photo = GroupPhoto::sole();

        $this->report($this->reporter, "/groups/walkers/photos/{$photo->uuid}/report");

        $this->actingAs($this->reporter)->get('/groups/walkers/photos')->assertInertia(fn (Assert $page) => $page->has('photos', 0));
        $this->actingAs($this->reporter)->get("/groups/walkers/photos/{$photo->uuid}/small")->assertNotFound();
        $this->actingAs($this->bystander)->get('/groups/walkers/photos')->assertInertia(fn (Assert $page) => $page->has('photos', 1));
        $this->actingAs($this->bystander)->get("/groups/walkers/photos/{$photo->uuid}/small")->assertOk();
    }

    public function test_a_reported_announcement_is_gone_for_the_reporter(): void
    {
        $message = GroupMessages::send($this->group, $this->owner, null, ['subject' => 'Buy my thing', 'body' => 'Cheap.']);

        $this->report($this->reporter, "/groups/walkers/messages/{$message->id}/report");

        $this->actingAs($this->reporter)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->has('messages', 0));
        $this->actingAs($this->bystander)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->has('messages', 1));
    }

    public function test_a_reported_event_is_gone_for_the_reporter_and_leaves_their_calendar(): void
    {
        $event = $this->event();
        $this->event('Cleanup day');

        $this->actingAs($this->reporter)->post("/groups/walkers/events/{$event->uuid}/report", ['category' => 'spam'])
            ->assertRedirect('/groups/walkers')->assertSessionHas('success');

        $this->actingAs($this->reporter)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->has('events.upcoming', 1)->where('events.upcoming.0.title', 'Cleanup day'));
        $this->actingAs($this->reporter)->get("/groups/walkers/events/{$event->uuid}")->assertNotFound();
        $this->actingAs($this->bystander)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->has('events.upcoming', 2));
        $this->actingAs($this->bystander)->get("/groups/walkers/events/{$event->uuid}")->assertOk();
    }

    public function test_a_leader_who_reports_an_event_still_sees_it(): void
    {
        $event = $this->event();
        $coOrganizer = $this->person('co_organizer');

        $this->actingAs($coOrganizer)->post("/groups/walkers/events/{$event->uuid}/report", ['category' => 'spam'])->assertSessionHas('success');

        $this->actingAs($coOrganizer)->get("/groups/walkers/events/{$event->uuid}")->assertOk();
    }

    public function test_the_only_reply_a_person_reported_is_not_emailed_to_them(): void
    {
        $topic = Conversations::start($this->group, null, $this->reporter, ['title' => 'Mine', 'body' => 'Hello']);
        $bad = Conversations::reply($topic, $this->writer, 'Buy my thing');
        $this->report($this->reporter, "/groups/walkers/topics/{$topic->uuid}/replies/{$bad->id}/report");

        GroupNotices::send();
        Notification::assertNotSentTo($this->reporter, GroupReplyMail::class);

        // A reply they have not reported is still theirs to be told of.
        Conversations::reply($topic, $this->bystander, 'Hello back');
        GroupNotices::send();
        Notification::assertSentToTimes($this->reporter, GroupReplyMail::class, 1);
    }

    public function test_a_person_can_show_a_hidden_conversation_again_without_withdrawing_the_report(): void
    {
        $topic = Conversations::start($this->group, null, $this->writer, ['title' => 'Buy my thing', 'body' => 'Cheap.']);
        $this->actingAs($this->reporter)->post("/groups/walkers/topics/{$topic->uuid}/report", ['category' => 'spam'])->assertSessionHas('success');

        $this->get('/groups/blocked')->assertInertia(fn (Assert $page) => $page->has('hidden', 1)->where('hidden.0.kind', 'topic')->where('hidden.0.text', 'Buy my thing'));
        $report = Report::where('reporter_id', $this->reporter->id)->firstOrFail();

        $this->post("/groups/blocked/hidden/{$report->id}/show")->assertRedirect()->assertSessionHas('success');

        $this->get('/groups/blocked')->assertInertia(fn (Assert $page) => $page->has('hidden', 0));
        $this->get("/groups/walkers/topics/{$topic->uuid}")->assertOk();
        $this->assertSame('open', $report->fresh()->status);
        $this->assertNotNull($report->fresh()->hide_withdrawn_at);
    }

    public function test_only_ones_own_hidden_item_can_be_shown_again(): void
    {
        $topic = Conversations::start($this->group, null, $this->writer, ['title' => 'Buy my thing', 'body' => 'Cheap.']);
        $this->actingAs($this->reporter)->post("/groups/walkers/topics/{$topic->uuid}/report", ['category' => 'spam']);
        $report = Report::where('reporter_id', $this->reporter->id)->firstOrFail();

        $this->actingAs($this->bystander)->post("/groups/blocked/hidden/{$report->id}/show")->assertRedirect();

        $this->assertNull($report->fresh()->hide_withdrawn_at);
        $this->actingAs($this->reporter)->get("/groups/walkers/topics/{$topic->uuid}")->assertNotFound();
    }

    public function test_a_report_about_a_member_does_not_hide_them(): void
    {
        $seat = $this->group->memberships()->where('user_id', $this->writer->id)->firstOrFail();

        $this->report($this->reporter, "/groups/walkers/members/{$seat->id}/report");

        $this->actingAs($this->reporter)->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page->where('memberCount', 4)
            ->where('members', fn ($members) => collect($members)->contains('name', $this->writer->name)));
    }
}
