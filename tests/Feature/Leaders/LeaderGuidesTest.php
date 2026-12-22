<?php

namespace Tests\Feature\Leaders;

use App\Models\LeaderGuide;
use App\Models\User;
use App\Support\Leaders\LeaderGuides;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Lead a Group: what the import adds, what the files contain, and what the public pages send and leave out. */
class LeaderGuidesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => false]);
    }

    private function member(): User
    {
        Role::findOrCreate('editor', 'web');
        $user = User::factory()->create();
        $user->assignRole('editor');

        return $user;
    }

    /** @param  array<string, mixed>  $extra */
    private function guide(string $title, array $extra = []): LeaderGuide
    {
        return LeaderGuide::create([
            'slug' => str($title)->slug()->toString(), 'title' => $title, 'summary' => 'A summary.', 'stage' => 'start', 'position' => 10,
            'body' => "## A heading\n\nSome words in the guide.", 'status' => 'ready', 'reviewed_on' => '2026-12-22', 'internal_notes' => 'Secret staff note',
            'is_hidden' => false, ...$extra,
        ]);
    }

    /** @return list<string> */
    private function files(): array
    {
        return glob(resource_path('data/leader-guides/*.md')) ?: [];
    }

    public function test_the_import_adds_every_file_as_a_draft_and_does_not_overwrite_an_edit(): void
    {
        $this->artisan('leader-guides:import', ['--dry-run' => true])->expectsOutputToContain('Nothing was written')->assertSuccessful();
        $this->assertSame(0, LeaderGuide::count());

        $this->artisan('leader-guides:import')->assertSuccessful();
        $this->assertSame(count($this->files()), LeaderGuide::count());
        $this->assertSame(0, LeaderGuide::where('status', 'ready')->count());
        $this->assertSame(0, LeaderGuide::whereNotNull('reviewed_on')->count());

        LeaderGuide::where('slug', 'share-the-work')->update(['summary' => 'Edited by hand.']);
        $this->artisan('leader-guides:import')->expectsOutputToContain('Added 0 guides')->assertSuccessful();
        $this->assertSame('Edited by hand.', LeaderGuide::where('slug', 'share-the-work')->value('summary'));
    }

    public function test_the_files_have_valid_headers_unique_slugs_and_links_that_resolve(): void
    {
        $slugs = [];
        $links = [];
        foreach ($this->files() as $file) {
            $text = (string) file_get_contents($file);
            $this->assertSame(1, preg_match('/\A---\R(.*?)\R---\R(.*)\z/s', $text, $m), basename($file));
            preg_match_all('/^([a-z]+):\s*(.*)$/m', $m[1], $kv);
            $meta = array_combine($kv[1], $kv[2]);
            foreach (['slug', 'title', 'summary', 'stage', 'position'] as $key) {
                $this->assertNotSame('', $meta[$key] ?? '', basename($file)." lacks {$key}");
            }
            $this->assertArrayHasKey($meta['stage'], LeaderGuides::STAGES);
            $this->assertTrue(! isset($meta['tool']) || array_key_exists($meta['tool'], LeaderGuides::TOOLS));
            $this->assertLessThanOrEqual(400, mb_strlen($meta['summary']), basename($file));
            $this->assertDoesNotMatchRegularExpression('/^# /m', $m[2], basename($file).' starts with its own title');
            $slugs[] = $meta['slug'];
            preg_match_all('/\]\((\/[^)\s]*)\)/', $m[2], $found);
            $links = [...$links, ...$found[1]];
        }

        $this->assertCount(18, $slugs);
        $this->assertSame($slugs, array_values(array_unique($slugs)));
        foreach (array_unique($links) as $path) {
            if (str_starts_with($path, '/lead-a-group/')) {
                $this->assertContains(substr($path, strlen('/lead-a-group/')), $slugs, "A guide links to {$path}, which is not a guide");
            } else {
                // The route must exist; this throws a not-found error when it does not.
                $this->assertNotNull(app('router')->getRoutes()->match(Request::create($path)), $path);
            }
        }
    }

    public function test_the_files_state_no_payment_and_no_advice_beyond_general_guidance(): void
    {
        $all = strtolower(implode("\n", array_map('file_get_contents', $this->files())));

        $this->assertStringContainsString('takes no payments', $all);
        $this->assertDoesNotMatchRegularExpression('/\b(sponsor us|buy tickets|membership dues of)\b/', $all);
        $this->assertStringContainsString('911', $all);
    }

    public function test_the_list_sends_reviewed_guides_always_and_drafts_only_while_the_site_is_private(): void
    {
        $this->guide('Reviewed guide');
        $this->guide('Draft guide', ['status' => 'draft', 'reviewed_on' => null, 'position' => 20]);

        $this->get('/lead-a-group')->assertOk()->assertInertia(fn (Assert $p) => $p->component('lead-a-group/index')->has('stages', 1)
            ->has('stages.0.guides', 1)->where('stages.0.guides.0.title', 'Reviewed guide')->where('stages.0.guides.0.draft', false)->where('private', false));

        config(['app.invite_only' => true]);
        $this->actingAs($this->member())->get('/lead-a-group')->assertInertia(fn (Assert $p) => $p->has('stages.0.guides', 2)->where('private', true)
            ->where('stages.0.guides.1.draft', true));
    }

    public function test_a_hidden_guide_is_never_sent_even_when_the_site_is_private(): void
    {
        $this->guide('Hidden guide', ['is_hidden' => true]);
        config(['app.invite_only' => true]);
        $member = $this->member();

        $this->actingAs($member)->get('/lead-a-group')->assertInertia(fn (Assert $p) => $p->has('stages', 0));
        $this->actingAs($member)->get('/lead-a-group/hidden-guide')->assertNotFound();
    }

    public function test_a_draft_page_is_not_found_on_a_public_site(): void
    {
        $this->guide('Draft guide', ['status' => 'draft', 'reviewed_on' => null]);

        $this->get('/lead-a-group/draft-guide')->assertNotFound();
        config(['app.invite_only' => true]);
        $this->actingAs($this->member())->get('/lead-a-group/draft-guide')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('guide.draft', true)->where('guide.reviewed_label', null));
    }

    public function test_a_guide_page_sends_the_text_as_nodes_the_neighbors_and_nothing_internal(): void
    {
        $this->guide('First guide', ['position' => 10, 'body' => "## Heading\n\nSee [Events](/events). <script>alert(1)</script>"]);
        $this->guide('Second guide', ['position' => 20, 'tool' => 'first-gathering']);

        $response = $this->get('/lead-a-group/first-guide')->assertOk()->assertInertia(fn (Assert $p) => $p->component('lead-a-group/show')
            ->where('guide.title', 'First guide')->where('guide.previous', null)->where('guide.next.slug', 'second-guide')
            ->where('guide.reviewed_label', 'Reviewed by an editor on December 22, 2026')->where('guide.stage_label', 'Before you start'));

        $page = json_encode($response->viewData('page')['props']);
        $this->assertStringNotContainsString('Secret staff note', (string) $page);
        $this->assertStringNotContainsString('internal_notes', (string) $page);
        $this->assertStringNotContainsString('reviewed_by', (string) $page);
        $this->get('/lead-a-group/second-guide')->assertInertia(fn (Assert $p) => $p->where('guide.tool', 'first-gathering')->where('guide.previous.slug', 'first-guide'));
        $this->get('/lead-a-group/no-such-guide')->assertNotFound();
    }

    public function test_the_stages_follow_the_order_of_a_groups_life_and_the_position_within_one(): void
    {
        $this->guide('Late guide', ['stage' => 'trouble', 'position' => 10]);
        $this->guide('Second early', ['stage' => 'start', 'position' => 20]);
        $this->guide('First early', ['stage' => 'start', 'position' => 10]);

        $this->get('/lead-a-group')->assertInertia(fn (Assert $p) => $p->where('stages.0.id', 'start')->where('stages.0.guides.0.title', 'First early')
            ->where('stages.0.guides.1.title', 'Second early')->where('stages.1.id', 'trouble'));
    }
}
