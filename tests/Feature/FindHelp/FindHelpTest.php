<?php

namespace Tests\Feature\FindHelp;

use App\Models\HelpResource;
use App\Models\User;
use App\Support\FindHelp\HelpCategories;
use App\Support\FindHelp\HelpDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Find Help: what the import adds, and what the public pages send and leave out. */
class FindHelpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => false]);
    }

    /** A signed-in member with a role, who is let through the invite-only gate. */
    private function member(): User
    {
        Role::findOrCreate('editor', 'web');
        $user = User::factory()->create();
        $user->assignRole('editor');

        return $user;
    }

    /** @param  array<string, mixed>  $extra */
    private function resource(string $name, array $extra = []): HelpResource
    {
        return HelpResource::create([
            'source_id' => 'T'.str_pad((string) (HelpResource::count() + 1), 4, '0', STR_PAD_LEFT), 'slug' => str($name)->slug()->toString(), 'name' => $name,
            'scope' => 'local', 'type' => 'direct', 'description' => 'Groceries for people who need them.', 'intake' => 'Walk in on Tuesday.',
            'phone' => '760-244-1771 ext. 5114', 'email' => 'help@example.org', 'show_email' => true, 'address' => '123 Main St., Victorville, CA 92392', 'show_address' => true,
            'cta_url' => 'https://example.org/pantry', 'categories' => ['FOOD.PANTRY'], 'areas' => ['victorville'], 'hours' => 'Tue 9 am–noon',
            'status' => 'ready', 'confirmed_on' => '2026-12-01', 'confirmed_method' => 'phone',
            'evidence' => ['source' => 'failed'], 'related' => [['id' => 'HD-002', 'reason' => 'Shared phone']], 'editorial_note' => 'Secret research note',
            'internal_notes' => 'Secret staff note', 'is_hidden' => false, ...$extra,
        ]);
    }

    public function test_the_import_adds_every_record_never_as_ready_hides_holds_and_does_not_overwrite_an_edit(): void
    {
        $this->artisan('help:import', ['--dry-run' => true])->expectsOutputToContain('Nothing was written')->assertSuccessful();
        $this->assertSame(0, HelpResource::count());

        $rows = json_decode((string) file_get_contents(resource_path('data/help/resources.json')), true);
        $this->artisan('help:import')->assertSuccessful();

        $this->assertSame(count($rows), HelpResource::count());
        $this->assertSame(0, HelpResource::where('status', 'ready')->count());
        // Nothing is shown until an administrator makes it Public; the file's own answer is kept for the review.
        $this->assertSame(count($rows), HelpResource::where('is_hidden', true)->count());
        $this->assertSame(count($rows), HelpResource::where('review_state', 'in_progress')->count());
        $this->assertSame(count(array_filter($rows, fn ($r) => $r['status'] === 'pending')), HelpResource::where('research_shown', true)->count());
        $this->assertSame(0, HelpResource::whereIn('status', ['hold', 'closed'])->where('research_shown', true)->count());
        $this->assertSame(0, HelpResource::whereNotNull('confirmed_on')->count());

        HelpResource::where('source_id', 'HD-009')->update(['description' => 'Edited by hand.']);
        $this->artisan('help:import')->expectsOutputToContain('Added 0 records')->assertSuccessful();
        $this->assertSame('Edited by hand.', HelpResource::where('source_id', 'HD-009')->value('description'));
    }

    public function test_the_seed_has_no_gaps_valid_ids_no_unevidenced_free_claims_and_withholds_a_named_persons_email(): void
    {
        $rows = json_decode((string) file_get_contents(resource_path('data/help/resources.json')), true);
        $categories = HelpCategories::ids();

        $this->assertCount(181, $rows);
        $this->assertSame(count($rows), count(array_unique(array_column($rows, 'source_id'))));
        $this->assertSame(count($rows), count(array_unique(array_column($rows, 'slug'))));
        $this->assertCount(93, $categories);
        foreach ($rows as $row) {
            $this->assertNotSame([], $row['categories'], $row['source_id']);
            $this->assertSame([], array_diff($row['categories'], $categories), "{$row['source_id']} has a category that is not in the schema");
            $this->assertSame([], array_diff($row['areas'], array_keys(HelpDirectory::AREAS)), "{$row['source_id']} has an unknown area");
            $this->assertArrayHasKey($row['scope'], HelpDirectory::SCOPES);
            $this->assertArrayHasKey($row['type'], HelpDirectory::TYPES);
            // The handoff's rule: never say free without a cost on record.
            if ($row['cost'] === '') {
                $this->assertDoesNotMatchRegularExpression('/\bfree\b/i', $row['description'], "{$row['source_id']} says free with no cost recorded");
            }
        }
        $byId = array_column($rows, null, 'source_id');
        $this->assertFalse($byId['HD-171']['show_email']);
        $this->assertTrue($byId['HD-019']['show_address']);
        $this->assertSame('closed', $byId['HD-155']['status']);
        $this->assertTrue($byId['HD-155']['hidden']);
        $this->assertTrue($byId['HD-039']['urgent']);
    }

    public function test_the_list_sends_confirmed_records_always_and_unconfirmed_ones_only_while_the_site_is_private(): void
    {
        $this->resource('Confirmed Pantry');
        $this->resource('Listed Pantry', ['status' => 'pending', 'confirmed_on' => null, 'confirmed_method' => '']);

        $this->get('/find-help')->assertOk()->assertInertia(fn (Assert $p) => $p->component('find-help/index')->has('resources', 1)
            ->where('resources.0.name', 'Confirmed Pantry')->where('resources.0.confirmed', true)
            ->where('resources.0.confirmed_label', 'Confirmed with the provider on December 1, 2026, by phone')->where('private', false));

        config(['app.invite_only' => true]);
        $this->actingAs($this->member())->get('/find-help')->assertInertia(fn (Assert $p) => $p->has('resources', 2)->where('private', true)
            ->where('resources.1.name', 'Listed Pantry')->where('resources.1.confirmed', false)->where('resources.1.confirmed_label', null));
    }

    public function test_a_hold_a_closed_a_hidden_record_is_never_sent_even_when_the_site_is_private(): void
    {
        config(['app.invite_only' => true]);
        $user = $this->member();
        $this->resource('Held Lead', ['status' => 'hold']);
        $this->resource('Closed Library', ['status' => 'closed']);
        $this->resource('Hidden Pantry', ['is_hidden' => true]);
        $this->resource('Hidden Listed', ['status' => 'pending', 'is_hidden' => true]);

        $this->actingAs($user)->get('/find-help')->assertInertia(fn (Assert $p) => $p->has('resources', 0));
        foreach (['held-lead', 'closed-library', 'hidden-pantry', 'hidden-listed', 'nothing-here'] as $slug) {
            $this->actingAs($user)->get("/find-help/{$slug}")->assertNotFound();
        }
    }

    public function test_a_card_and_a_page_send_only_the_fixed_fields(): void
    {
        $this->resource('Confirmed Pantry');

        $body = $this->get('/find-help')->getContent();
        foreach (['Secret research note', 'Secret staff note', 'HD-002', 'T0001', 'failed', 'Shared phone', 'intake', 'Walk in on Tuesday'] as $leak) {
            $this->assertStringNotContainsString($leak, $body, "the list sent {$leak}");
        }

        $this->get('/find-help/confirmed-pantry')->assertOk()->assertInertia(fn (Assert $p) => $p->component('find-help/show')
            ->where('resource.name', 'Confirmed Pantry')->where('resource.intake', 'Walk in on Tuesday.')->where('resource.address', '123 Main St., Victorville, CA 92392')
            ->where('resource.email', 'help@example.org')->where('resource.phone_link', 'tel:+17602441771;ext=5114')->where('resource.cta', 'https://example.org/pantry')
            ->where('resource.categories_labels.0.label', 'Groceries and food pantries')->where('resource.areas_label', 'Victorville')
            ->missing('resource.internal_notes')->missing('resource.editorial_note')->missing('resource.evidence')->missing('resource.related')
            ->missing('resource.source_id')->missing('resource.id')->missing('resource.show_address')->missing('resource.show_email'));
    }

    public function test_an_email_that_names_a_person_and_an_address_switched_off_are_not_sent(): void
    {
        $this->resource('Reentry Help', ['email' => 'bcouser@example.org', 'show_email' => false, 'address' => '16455 Main St., Hesperia, CA', 'show_address' => false]);

        $this->get('/find-help/reentry-help')->assertInertia(fn (Assert $p) => $p->where('resource.email', null)->where('resource.address', null));
        $body = $this->get('/find-help/reentry-help')->getContent();
        $this->assertStringNotContainsString('bcouser@example.org', $body);
        $this->assertStringNotContainsString('16455 Main St.', $body);
    }

    public function test_short_numbers_make_call_links_and_a_pdf_or_javascript_address_does_not_make_a_link(): void
    {
        $this->resource('Lifeline', ['phone' => '988', 'cta_url' => 'javascript:alert(1)', 'sources' => [['label' => 'Bad', 'url' => 'javascript:alert(1)'], ['label' => 'Good', 'url' => 'https://example.org/x']]]);
        $this->resource('Information', ['phone' => '211']);
        $this->resource('Odd Number', ['phone' => 'call the office']);

        $this->get('/find-help/lifeline')->assertInertia(fn (Assert $p) => $p->where('resource.phone_link', 'tel:988')->where('resource.cta', null)
            ->has('resource.sources', 1)->where('resource.sources.0.url', 'https://example.org/x'));
        $this->get('/find-help/information')->assertInertia(fn (Assert $p) => $p->where('resource.phone_link', 'tel:211'));
        $this->get('/find-help/odd-number')->assertInertia(fn (Assert $p) => $p->where('resource.phone_link', null)->where('resource.phone', 'call the office'));
    }

    public function test_a_directory_is_marked_so_and_the_needs_are_the_nineteen_groups(): void
    {
        $this->resource('City Guide', ['type' => 'directory', 'cta_directory' => true, 'categories' => ['NAV.REFERRAL']]);

        $this->get('/find-help')->assertInertia(fn (Assert $p) => $p->where('resources.0.directory', true)->where('resources.0.type_label', 'A directory: a list of other providers')
            ->has('needs', 19)->where('needs.0.id', 'FOOD')->where('places.victorville', 'Victorville'));
    }

    public function test_the_page_follows_the_invite_only_gate(): void
    {
        config(['app.invite_only' => true]);

        $this->get('/find-help')->assertRedirect(route('login'));
    }
}
