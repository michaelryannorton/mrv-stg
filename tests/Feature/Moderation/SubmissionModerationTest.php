<?php

namespace Tests\Feature\Moderation;

use App\Models\Event;
use App\Models\EventSource;
use App\Models\PublicSubmission;
use App\Models\Source;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The public "Submit an Event" form's review step: approving creates a published event. */
class SubmissionModerationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['name' => 'Reviewer'])->assignRole('administrator');
    }

    private function submission(string $title = 'Community Picnic', array $extra = []): PublicSubmission
    {
        return PublicSubmission::create([
            'submission_type' => 'event',
            'name' => 'Pat Submitter',
            'email' => 'pat@example.test',
            'source_url' => 'https://example.test/picnic',
            'submitted_data' => [
                'title' => $title,
                'start_at' => '2026-11-14 11:00:00',
                'timezone' => 'America/Los_Angeles',
                'location_name_override' => 'Civic Park',
                'is_free' => true,
                ...$extra,
            ],
            'status' => 'pending',
        ]);
    }

    public function test_approving_creates_a_published_event_with_a_source_and_records_the_reviewer(): void
    {
        $admin = $this->admin();
        $submission = $this->submission();
        $this->actingAs($admin);

        $this->post(route('admin.submissions.bulk'), ['action' => 'approve', 'ids' => [$submission->id]])
            ->assertRedirect()->assertSessionHas('success', '1 submission approved and published.');

        $submission->refresh();
        $event = Event::findOrFail($submission->event_id);
        $this->assertSame('approved', $submission->status);
        $this->assertSame($admin->id, $submission->reviewed_by);
        $this->assertNotNull($submission->reviewed_at);
        $this->assertSame('Community Picnic', $event->title);
        $this->assertSame('published', $event->editorial_status);
        $this->assertSame('scheduled', $event->status);
        $this->assertSame($admin->id, $event->created_by_user_id);
        $this->assertSame('Civic Park', $event->location_name_override);
        $this->assertTrue($event->is_free);
        $this->assertTrue(Event::published()->whereKey($event->id)->exists());
        // 11:00 in Los Angeles in mid-November is 19:00 UTC.
        $this->assertSame('2026-11-14 19:00:00', $event->start_at->utc()->format('Y-m-d H:i:s'));
        $link = $event->eventSources()->with('source')->firstOrFail();
        $this->assertSame('public_submission', $link->source->source_type);
        $this->assertSame('https://example.test/picnic', $link->source_url);
    }

    public function test_rejecting_marks_the_submission_and_creates_no_event(): void
    {
        $submission = $this->submission();
        $this->actingAs($this->admin());

        $this->post(route('admin.submissions.bulk'), ['action' => 'reject', 'ids' => [$submission->id]])
            ->assertSessionHas('success', '1 submission rejected.');

        $this->assertSame('rejected', $submission->fresh()->status);
        $this->assertNull($submission->fresh()->event_id);
        $this->assertSame(0, Event::count());
    }

    public function test_a_bulk_approval_handles_several_submissions_and_reuses_one_source(): void
    {
        $a = $this->submission('First');
        $b = $this->submission('Second');
        $this->actingAs($this->admin());

        $this->post(route('admin.submissions.bulk'), ['action' => 'approve', 'ids' => [$a->id, $b->id]])
            ->assertSessionHas('success', '2 submissions approved and published.');

        $this->assertSame(2, Event::count());
        $this->assertSame(1, Source::where('source_type', 'public_submission')->count());
    }

    public function test_validation_rejects_a_bad_action_and_missing_ids(): void
    {
        $submission = $this->submission();
        $this->actingAs($this->admin());

        $this->post(route('admin.submissions.bulk'), ['action' => 'publish', 'ids' => [$submission->id]])->assertSessionHasErrors('action');
        $this->post(route('admin.submissions.bulk'), ['action' => 'approve', 'ids' => []])->assertSessionHasErrors('ids');
        $this->post(route('admin.submissions.bulk'), ['action' => 'approve', 'ids' => [999999]])->assertSessionHasErrors('ids.0');

        $this->assertSame('pending', $submission->fresh()->status);
    }

    public function test_the_submissions_page_lists_by_status_with_counts(): void
    {
        $this->submission('Pending one');
        $approved = $this->submission('Approved one');
        $approved->update(['status' => 'approved']);
        $this->actingAs($this->admin());

        $this->get(route('admin.submissions.index'))->assertInertia(fn (Assert $page) => $page
            ->where('status', 'pending')
            ->has('submissions', 1)
            ->where('counts', ['pending' => 1, 'approved' => 1, 'rejected' => 0, 'spam' => 0]));
        $this->get(route('admin.submissions.index', ['status' => 'approved']))->assertInertia(fn (Assert $page) => $page->has('submissions', 1));
    }

    public function test_marking_as_spam_keeps_the_submission_apart_from_rejections_and_creates_no_event(): void
    {
        $spam = $this->submission('Buy pills');
        $rejected = $this->submission('Not for us');
        $this->actingAs($this->admin());

        $this->post(route('admin.submissions.bulk'), ['action' => 'spam', 'ids' => [$spam->id]])
            ->assertSessionHas('success', '1 submission marked as spam.');
        $this->post(route('admin.submissions.bulk'), ['action' => 'reject', 'ids' => [$rejected->id]]);

        $this->assertSame('spam', $spam->fresh()->status);
        $this->assertNotNull($spam->fresh()->reviewed_at);
        $this->assertSame(0, Event::count());
        $this->get(route('admin.submissions.index', ['status' => 'spam']))->assertInertia(fn (Assert $page) => $page
            ->has('submissions', 1)
            ->where('counts.spam', 1)
            ->where('counts.rejected', 1));
    }

    public function test_approving_a_submission_twice_publishes_it_once(): void
    {
        $submission = $this->submission();
        $this->actingAs($this->admin());

        $this->post(route('admin.submissions.bulk'), ['action' => 'approve', 'ids' => [$submission->id]]);
        $this->post(route('admin.submissions.bulk'), ['action' => 'approve', 'ids' => [$submission->id]])
            ->assertSessionHas('success', '0 submissions approved and published.');

        $this->assertSame(1, Event::count());
        $this->assertSame(1, EventSource::count());
    }

    public function test_approving_again_after_rejecting_or_spam_uses_the_event_already_made(): void
    {
        $this->actingAs($this->admin());

        foreach (['reject', 'spam'] as $action) {
            $submission = $this->submission("Marked by {$action}");
            $this->post(route('admin.submissions.bulk'), ['action' => 'approve', 'ids' => [$submission->id]]);
            $eventId = $submission->fresh()->event_id;

            $this->post(route('admin.submissions.bulk'), ['action' => $action, 'ids' => [$submission->id]]);
            $this->post(route('admin.submissions.bulk'), ['action' => 'approve', 'ids' => [$submission->id]])
                ->assertSessionHas('success', '1 submission approved and published.');

            $this->assertSame('approved', $submission->fresh()->status);
            $this->assertSame($eventId, $submission->fresh()->event_id);
        }

        $this->assertSame(2, Event::count());
        $this->assertSame(2, EventSource::count());
    }

    public function test_approving_again_republishes_an_event_taken_down_since_and_keeps_its_edits(): void
    {
        $submission = $this->submission();
        $this->actingAs($this->admin());
        $this->post(route('admin.submissions.bulk'), ['action' => 'approve', 'ids' => [$submission->id]]);
        $event = Event::findOrFail($submission->fresh()->event_id);
        $publishedAt = $event->published_at;
        // Corrected, then taken off the calendar in the review queue.
        $event->update(['title' => 'Community Picnic (corrected)', 'editorial_status' => 'rejected']);
        $this->post(route('admin.submissions.bulk'), ['action' => 'reject', 'ids' => [$submission->id]]);
        $this->travel(1)->days();

        $this->post(route('admin.submissions.bulk'), ['action' => 'approve', 'ids' => [$submission->id]]);

        $this->assertSame(1, Event::count());
        $event->refresh();
        $this->assertSame('published', $event->editorial_status);
        $this->assertSame('Community Picnic (corrected)', $event->title);
        $this->assertEquals($publishedAt, $event->published_at);
    }

    public function test_rejecting_or_spam_after_approval_takes_the_event_off_the_public_calendar(): void
    {
        $this->actingAs($this->admin());

        foreach (['reject' => 'rejected', 'spam' => 'marked as spam'] as $action => $verb) {
            $submission = $this->submission("Taken down by {$action}");
            $this->post(route('admin.submissions.bulk'), ['action' => 'approve', 'ids' => [$submission->id]]);
            $event = Event::findOrFail($submission->fresh()->event_id);
            $this->assertTrue(Event::published()->whereKey($event->id)->exists());

            $this->post(route('admin.submissions.bulk'), ['action' => $action, 'ids' => [$submission->id]])
                ->assertSessionHas('success', "1 submission {$verb}. 1 event taken off the public calendar.");

            $this->assertFalse(Event::published()->whereKey($event->id)->exists());
            $this->assertSame('rejected', $event->fresh()->editorial_status);
        }
    }

    public function test_an_event_waiting_in_the_review_queue_is_rejected_with_its_submission(): void
    {
        $submission = $this->submission();
        $this->actingAs($this->admin());
        $this->post(route('admin.submissions.bulk'), ['action' => 'approve', 'ids' => [$submission->id]]);
        $event = Event::findOrFail($submission->fresh()->event_id);
        $event->update(['editorial_status' => 'pending_review']);

        // It was not public, so nothing is reported as taken off the calendar.
        $this->post(route('admin.submissions.bulk'), ['action' => 'reject', 'ids' => [$submission->id]])
            ->assertSessionHas('success', '1 submission rejected.');

        $this->assertSame('rejected', $event->fresh()->editorial_status);
    }

    public function test_the_list_says_which_submissions_have_a_public_event(): void
    {
        $public = $this->submission('Still public');
        $down = $this->submission('Taken down');
        $this->actingAs($this->admin());
        $this->post(route('admin.submissions.bulk'), ['action' => 'approve', 'ids' => [$public->id, $down->id]]);
        Event::findOrFail($down->fresh()->event_id)->update(['editorial_status' => 'rejected']);

        $this->get(route('admin.submissions.index', ['status' => 'approved']))->assertInertia(fn (Assert $page) => $page
            ->where('submissions', fn ($rows) => collect($rows)->pluck('event_public', 'id')->all() == [
                $public->id => true,
                $down->id => false,
            ]));
    }

    public function test_approving_again_makes_a_new_event_when_the_first_one_was_deleted(): void
    {
        $submission = $this->submission();
        $this->actingAs($this->admin());
        $this->post(route('admin.submissions.bulk'), ['action' => 'approve', 'ids' => [$submission->id]]);
        $first = Event::findOrFail($submission->fresh()->event_id);
        $first->delete();
        $this->post(route('admin.submissions.bulk'), ['action' => 'reject', 'ids' => [$submission->id]]);

        $this->post(route('admin.submissions.bulk'), ['action' => 'approve', 'ids' => [$submission->id]]);

        $this->assertSame(1, Event::count());
        $this->assertNotSame($first->id, $submission->fresh()->event_id);
    }

    public function test_a_submission_that_cannot_be_approved_is_left_untouched_and_the_rest_go_through(): void
    {
        $good = $this->submission('Good one');
        $bad = $this->submission('Bad zone', ['timezone' => 'Not/AZone']);
        $also = $this->submission('Also good');
        $this->actingAs($this->admin());

        $this->post(route('admin.submissions.bulk'), ['action' => 'approve', 'ids' => [$good->id, $bad->id, $also->id]])
            ->assertSessionHas('error', '2 submissions approved and published. 1 could not be processed and were left as they were (see the log).');

        $this->assertSame('approved', $good->fresh()->status);
        $this->assertSame('pending', $bad->fresh()->status);
        $this->assertNull($bad->fresh()->event_id);
        $this->assertSame('approved', $also->fresh()->status);
        $this->assertSame(2, Event::count());
        $this->assertSame(2, EventSource::count());
    }

    public function test_a_failure_part_way_through_an_approval_saves_nothing_of_it(): void
    {
        $submission = $this->submission();
        $this->actingAs($this->admin());
        // The event is created first; make the source link fail after it.
        EventSource::creating(fn () => throw new \RuntimeException('link failed'));

        $this->post(route('admin.submissions.bulk'), ['action' => 'approve', 'ids' => [$submission->id]])
            ->assertSessionHas('error');

        $this->assertSame(0, Event::count());
        $this->assertSame('pending', $submission->fresh()->status);
    }

    public function test_only_administrators_can_review_submissions(): void
    {
        $submission = $this->submission();

        foreach (['editor', 'curator'] as $role) {
            $this->actingAs(User::factory()->create()->assignRole($role));
            $this->post(route('admin.submissions.bulk'), ['action' => 'approve', 'ids' => [$submission->id]])->assertForbidden();
        }

        $this->assertSame('pending', $submission->fresh()->status);
        $this->assertSame(0, Event::count());
    }
}
