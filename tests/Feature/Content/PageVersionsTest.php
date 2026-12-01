<?php

namespace Tests\Feature\Content;

use App\Models\Page;
use App\Models\User;
use App\Services\Content\PageVersions;
use App\Services\Content\StaleDraft;
use App\Support\Content\ContentException;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageVersionsTest extends TestCase
{
    use RefreshDatabase;

    private PageVersions $versions;

    private Page $page;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-01 12:00:00');
        $this->versions = new PageVersions;
        $this->page = Page::create(['path' => 'activities/geocaching', 'name' => 'Geocaching']);
        $this->user = User::factory()->create();
    }

    private function input(string $words): array
    {
        return ['title' => $words, 'data' => ['content' => [['type' => 'Note', 'props' => ['id' => 'note', 'text' => $words]]]]];
    }

    private function save(string $words)
    {
        return $this->versions->save($this->page, $this->input($words), $this->user, $this->versions->draft($this->page)?->token());
    }

    private function publish(string $words, $at = null)
    {
        return $this->versions->publish($this->page->refresh(), $this->user, $this->save($words)->token(), $at);
    }

    private function liveTitle(): ?string
    {
        return $this->versions->live($this->page->refresh())?->title;
    }

    public function test_a_draft_is_not_seen_until_it_is_published(): void
    {
        $this->save('first');
        $this->assertNull($this->liveTitle());

        $this->versions->publish($this->page, $this->user, $this->versions->draft($this->page)->token());

        $this->assertSame('first', $this->liveTitle());
        $this->assertNull($this->versions->draft($this->page));
        $this->assertSame('first', $this->versions->live($this->page)->prepared['content'][0]['props']['text']);
    }

    public function test_later_edits_leave_the_published_page_alone(): void
    {
        $this->publish('first');
        $this->save('second');
        $this->save('third');

        $this->assertSame('first', $this->liveTitle());
        $this->assertSame('third', $this->versions->draft($this->page)->title);
        $this->assertSame(2, $this->page->versions()->count());
    }

    public function test_a_save_from_an_older_copy_is_refused(): void
    {
        $opened = $this->save('first')->token();
        $this->versions->save($this->page, $this->input('someone else'), $this->user, $opened);

        $this->expectException(StaleDraft::class);
        $this->versions->save($this->page, $this->input('mine'), $this->user, $opened);
    }

    public function test_a_second_editor_who_saw_no_draft_does_not_overwrite_one(): void
    {
        $this->save('first');

        $this->expectException(StaleDraft::class);
        $this->versions->save($this->page, $this->input('mine'), $this->user, null);
    }

    public function test_a_scheduled_version_goes_live_at_its_time_with_nothing_run(): void
    {
        $this->publish('now');
        $this->travel(1)->minutes();
        $this->publish('later', now()->addHour());

        $this->assertSame('now', $this->liveTitle());
        $this->assertSame('later', $this->versions->scheduled($this->page)->title);

        $this->travel(61)->minutes();

        $this->assertSame('later', $this->liveTitle());
        $this->assertNull($this->versions->scheduled($this->page));
    }

    public function test_a_time_given_in_pacific_is_kept_as_the_same_moment(): void
    {
        // 05:00 Pacific on 2026-12-01 is 13:00 UTC, an hour after the test's clock.
        $this->publish('morning', CarbonImmutable::parse('2026-12-01 05:00:00', 'America/Los_Angeles'));

        $this->assertNull($this->liveTitle());
        $this->travelTo('2026-12-01 13:00:01');
        $this->assertSame('morning', $this->liveTitle());
    }

    public function test_nothing_else_can_be_published_while_a_publish_is_waiting(): void
    {
        $this->publish('waiting', now()->addDay());

        try {
            $this->publish('now');
            $this->fail('Published while another publish was waiting.');
        } catch (ContentException $e) {
            $this->assertStringContainsString('already scheduled', $e->getMessage());
        }

        $this->versions->cancelSchedule($this->page);
        $this->assertNull($this->versions->scheduled($this->page));
        // The later work stays the draft; the cancelled version is kept beside it.
        $this->assertSame('now', $this->versions->draft($this->page)->title);
        $this->assertSame(2, $this->page->versions()->whereNull('publish_at')->count());
    }

    public function test_a_page_taken_offline_stays_off_until_published_again(): void
    {
        $this->publish('first');
        $this->travel(1)->minutes();
        $this->publish('waiting', now()->addHour());
        $this->versions->takeOffline($this->page);

        $this->travel(2)->hours();
        $this->assertNull($this->liveTitle());

        $this->publish('back');
        $this->assertSame('back', $this->liveTitle());
    }

    public function test_a_publish_scheduled_after_going_offline_brings_the_page_back(): void
    {
        $this->publish('first');
        $this->versions->takeOffline($this->page->refresh());
        $this->travel(1)->minutes();
        $this->publish('return', now()->addHour());
        $this->assertNull($this->liveTitle());

        $this->travel(61)->minutes();
        $this->assertSame('return', $this->liveTitle());
    }

    public function test_an_earlier_version_can_be_put_back_as_a_draft(): void
    {
        $first = $this->publish('first');
        $this->travel(1)->minutes();
        $this->publish('second');

        $this->versions->restore($this->page, $first, $this->user, null);

        $this->assertSame('first', $this->versions->draft($this->page)->title);
        $this->assertSame('second', $this->liveTitle());
    }

    public function test_each_language_has_its_own_versions(): void
    {
        $this->publish('english');
        $this->versions->save($this->page, $this->input('español'), $this->user, null, 'es');

        $this->assertNull($this->versions->live($this->page, 'es'));
        $this->assertSame('english', $this->liveTitle());
    }

    public function test_bad_input_saves_nothing(): void
    {
        foreach ([['title' => ' ', 'data' => ['content' => []]], ['title' => 'x', 'data' => ['content' => [['type' => 'Script', 'props' => []]]]]] as $input) {
            try {
                $this->versions->save($this->page, $input, $this->user, null);
                $this->fail('Saved bad input.');
            } catch (ContentException) {
                $this->assertSame(0, $this->page->versions()->count());
            }
        }
    }
}
