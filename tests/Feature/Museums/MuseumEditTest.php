<?php

namespace Tests\Feature\Museums;

use App\Models\Listing;
use App\Models\ListingPicture;
use App\Models\Media;
use App\Models\User;
use App\Services\Places\Geocoder;
use App\Support\Listings\ListingForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

/** The Museums edit screens: who can reach them, saving, the map point, and the pictures. */
class MuseumEditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // These tests are about what a page says. The rule that an open site lists only a museum with a shown picture is in MuseumPicturesTest.
        config(['app.invite_only' => true]);
        Storage::fake('public');
    }

    private function user(string $role): User
    {
        return tap(User::factory()->create(), fn (User $user) => $user->assignRole($role));
    }

    private function listing(array $with = []): Listing
    {
        return Listing::create([...[
            'collection' => Listing::MUSEUMS, 'slug' => 'test-museum', 'source_id' => 'M9999', 'name' => 'Test Museum', 'community' => 'Barstow',
            'street_address' => '1 Main St', 'visit_mode' => 'walk_in', 'review_state' => 'public', 'latitude' => 34.9, 'longitude' => -117.0, 'coordinate_source' => 'research',
        ], ...$with]);
    }

    /** @return array<string, mixed> */
    private function form(Listing $l, array $changes = []): array
    {
        return array_replace(ListingForm::values($l), $changes);
    }

    private function geocoder(?array $answer, bool $broken = false): object
    {
        $fake = new class($answer, $broken) implements Geocoder
        {
            public array $asked = [];

            public function __construct(private ?array $answer, private bool $broken) {}

            public function name(): string
            {
                return 'fake';
            }

            public function locate(string $address): ?array
            {
                $this->asked[] = $address;

                return $this->broken ? throw new RuntimeException('down') : $this->answer;
            }
        };
        $this->app->instance(Geocoder::class, $fake);

        return $fake;
    }

    public function test_only_administrators_and_editors_reach_the_screens(): void
    {
        $l = $this->listing();
        $urls = ['/manage/museums', '/manage/museums/create', "/manage/museums/{$l->id}"];
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        foreach ($urls as $url) {
            $this->actingAs($this->user('curator'))->get($url)->assertForbidden();
            $this->actingAs($this->user('market_manager'))->get($url)->assertForbidden();
            $this->actingAs($this->user('editor'))->get($url)->assertOk();
            $this->actingAs($this->user('administrator'))->get($url)->assertOk();
        }
        $this->actingAs($this->user('curator'))->put("/manage/museums/{$l->id}", $this->form($l))->assertForbidden();
        $this->actingAs($this->user('curator'))->post("/manage/museums/{$l->id}/pictures")->assertForbidden();
    }

    public function test_the_list_says_what_needs_attention(): void
    {
        $this->listing(['needs_check' => true]);

        $this->actingAs($this->user('editor'))->get('/manage/museums')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('museums-admin/index')
            ->where('museums.0.name', 'Test Museum')
            ->where('museums.0.attention', ['Never checked', 'Details not confirmed', 'No picture', 'No summary']));
    }

    public function test_the_edit_screen_is_sent_the_research_record_but_not_the_picture_memory(): void
    {
        $l = $this->listing(['research' => ['source_notes' => 'Desk research', 'seeded_pictures' => ['A1']]]);

        $this->actingAs($this->user('editor'))->get("/manage/museums/{$l->id}")->assertInertia(fn (Assert $page) => $page
            ->where('museum.research.source_notes', 'Desk research')
            ->missing('museum.research.seeded_pictures'));
    }

    public function test_saving_changes_the_record_and_goes_live_at_once(): void
    {
        $l = $this->listing();
        $editor = $this->user('editor');

        $this->actingAs($editor)->put("/manage/museums/{$l->id}", $this->form($l, [
            'summary' => 'A new summary.', 'hours' => 'Sat 10:00-14:00', 'alternate_names' => "First name\n\nSecond name",
            'admission' => [['who' => 'Adult', 'usd' => '5', 'note' => ''], ['who' => 'Child', 'usd' => '0', 'note' => 'Under 12']],
            'extras' => [['label' => 'Parking', 'text' => 'Free on the street.']],
            'sources' => [['label' => 'Museum site', 'url' => 'example.org/visit']],
        ]))->assertRedirect("/manage/museums/{$l->id}")->assertSessionHas('success');

        $l->refresh();
        $this->assertSame('A new summary.', $l->summary);
        $this->assertSame(['First name', 'Second name'], $l->alternate_names);
        $this->assertSame('https://example.org/visit', $l->sources[0]['url']);
        $this->assertSame($editor->id, $l->updated_by);
        $this->assertSame('test-museum', $l->slug);

        $this->get('/museums/test-museum')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('museum.summary', 'A new summary.')
            ->where('museum.hours', 'Sat 10 a.m.–2 p.m.' === 'x' ? '' : 'Sat 10 a.m.-2 p.m.')
            ->where('museum.admission.1.price', 'Free'));
    }

    public function test_a_museum_can_be_added_and_gets_its_own_address(): void
    {
        $this->geocoder(['latitude' => 34.5, 'longitude' => -117.3, 'matched_address' => 'x']);
        $blank = new Listing;
        $response = $this->actingAs($this->user('administrator'))->post('/manage/museums', array_replace(ListingForm::values(null), [
            'name' => 'Desert Rock Museum', 'community' => 'Apple Valley', 'street_address' => '2 Rock Rd', 'visit_mode' => 'walk_in',
        ]));

        $new = Listing::where('name', 'Desert Rock Museum')->first();
        $response->assertRedirect("/manage/museums/{$new->id}");
        $this->assertSame('museums', $new->collection);
        $this->assertSame('desert-rock-museum-apple-valley', $new->slug);
        $this->assertSame(34.5, $new->latitude);
        $this->assertSame('fake', $new->coordinate_source);
        $this->assertNotNull($blank);
    }

    public function test_a_typed_point_is_kept_and_marked_as_an_editor_s(): void
    {
        $l = $this->listing();
        $fake = $this->geocoder(['latitude' => 1.0, 'longitude' => 1.0, 'matched_address' => 'x']);

        $this->actingAs($this->user('editor'))->put("/manage/museums/{$l->id}", $this->form($l, ['latitude' => '34.55', 'longitude' => '-117.1']))->assertSessionHas('success');

        $l->refresh();
        $this->assertSame(34.55, $l->latitude);
        $this->assertSame('staff', $l->coordinate_source);
        $this->assertSame([], $fake->asked);
    }

    public function test_a_changed_address_with_no_typed_point_is_looked_up_again(): void
    {
        $l = $this->listing();
        $fake = $this->geocoder(['latitude' => 34.6, 'longitude' => -117.2, 'matched_address' => 'x']);

        $this->actingAs($this->user('editor'))->put("/manage/museums/{$l->id}", $this->form($l, ['street_address' => '9 New Rd']));

        $this->assertSame(['9 New Rd, Barstow, CA'], $fake->asked);
        $this->assertSame(34.6, $l->fresh()->latitude);
        $this->assertSame('fake', $l->fresh()->coordinate_source);
    }

    public function test_when_the_lookup_fails_the_old_point_stays_and_the_editor_is_told(): void
    {
        $l = $this->listing();
        $this->geocoder(null, true);

        $this->actingAs($this->user('editor'))->put("/manage/museums/{$l->id}", $this->form($l, ['street_address' => '9 New Rd']))->assertSessionHas('error');

        $this->assertSame(34.9, $l->fresh()->latitude);
        $this->assertSame('research', $l->fresh()->coordinate_source);
    }

    public function test_bad_answers_are_refused_with_a_message_beside_them(): void
    {
        $l = $this->listing();

        $this->actingAs($this->user('editor'))->put("/manage/museums/{$l->id}", $this->form($l, [
            'name' => '', 'visit_mode' => 'sometimes', 'adult_usd' => '-3', 'email' => 'not an address', 'latitude' => '12', 'longitude' => '-117',
            'sources' => [['label' => 'Bad', 'url' => 'ftp://example.org/x']],
        ]))->assertSessionHasErrors(['name', 'visit_mode', 'adult_usd', 'email', 'latitude', 'sources.0.url']);
    }

    public function test_a_hidden_museum_is_off_the_public_page_and_checked_today_sets_the_date(): void
    {
        $l = $this->listing();
        $editor = $this->user('editor');

        // An editor cannot take a museum off the page, and the form has no hide box; an administrator hides it from the review panel.
        $this->actingAs($editor)->post("/manage/museums/{$l->id}/review", ['action' => 'hide'])->assertSessionHas('error');
        $this->get('/museums/test-museum')->assertOk();
        $this->actingAs($this->user('administrator'))->post("/manage/museums/{$l->id}/review", ['action' => 'hide'])->assertSessionHas('success');
        $this->get('/museums/test-museum')->assertNotFound();

        $this->actingAs($editor)->post("/manage/museums/{$l->id}/checked")->assertSessionHas('success');
        $this->assertNotNull($l->fresh()->checked_on);
    }

    public function test_pictures_can_be_added_changed_ordered_and_removed(): void
    {
        $l = $this->listing();
        $editor = $this->user('editor');
        $details = ['kind' => 'venue', 'caption' => 'Front', 'alt' => 'The front door', 'creator' => 'A. Person', 'provider' => '', 'license' => 'CC BY 4.0', 'license_url' => 'https://creativecommons.org/licenses/by/4.0', 'source_url' => '', 'approved' => true];

        foreach (['one.jpg', 'two.jpg'] as $name) {
            $this->actingAs($editor)->post("/manage/museums/{$l->id}/pictures", [...$details, 'no_ai' => true, 'picture' => UploadedFile::fake()->image($name, 60, 40)])->assertSessionHasNoErrors();
        }
        [$one, $two] = $l->pictures()->get()->all();
        $this->assertTrue($one->is_main);
        $this->assertFalse($two->is_main);

        $this->actingAs($editor)->post("/manage/museums/pictures/{$two->id}/main")->assertSessionHas('success');
        $this->assertTrue($two->fresh()->is_main);
        $this->assertFalse($one->fresh()->is_main);
        $this->assertSame($two->id, $l->pictures()->first()->id);

        $this->actingAs($editor)->post("/manage/museums/pictures/{$two->id}/move", ['direction' => 'down']);
        $this->assertSame($one->id, $l->pictures()->first()->id);

        $this->actingAs($editor)->put("/manage/museums/pictures/{$one->id}", [...$details, 'caption' => 'Changed', 'approved' => false])->assertSessionHas('success');
        $this->assertSame('Changed', $one->fresh()->caption);
        $this->assertFalse($one->fresh()->approved);

        $this->actingAs($editor)->delete("/manage/museums/pictures/{$two->id}")->assertSessionHas('success');
        $this->assertSame(1, ListingPicture::count());
    }

    public function test_a_picture_needs_its_credit_license_and_description(): void
    {
        $l = $this->listing();

        $this->actingAs($this->user('editor'))->post("/manage/museums/{$l->id}/pictures", [
            'kind' => 'venue', 'no_ai' => true, 'picture' => UploadedFile::fake()->image('a.jpg', 60, 40),
        ])->assertSessionHasErrors(['alt', 'creator', 'license']);

        $this->assertSame(0, ListingPicture::count());
    }

    public function test_something_that_is_not_a_picture_is_refused(): void
    {
        $l = $this->listing();

        $this->actingAs($this->user('editor'))->post("/manage/museums/{$l->id}/pictures", [
            'kind' => 'venue', 'alt' => 'x', 'creator' => 'x', 'license' => 'x', 'no_ai' => true, 'picture' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('picture');
    }

    public function test_a_museum_not_checked_for_ninety_days_is_listed_for_attention_until_it_is_checked(): void
    {
        $l = $this->listing(['checked_on' => now()->subDays(91)->toDateString(), 'summary' => 'x']);
        $editor = $this->user('editor');
        $l->pictures()->create(['media_id' => Media::create(['key' => 'k', 'original_name' => 'a.jpg', 'width' => 10, 'height' => 10, 'widths' => [480], 'bytes' => 1])->id, 'kind' => 'venue', 'alt' => 'a', 'caption' => 'a', 'creator' => 'x', 'license' => 'x', 'is_main' => true, 'approved' => true, 'rights_status' => 'cleared', 'rights_basis' => 'open_license', 'position' => 0]);

        $this->actingAs($editor)->get('/manage/museums')->assertInertia(fn (Assert $page) => $page->where('museums.0.attention', ['Not checked for 90 days']));

        $this->actingAs($editor)->post("/manage/museums/{$l->id}/checked");

        $this->actingAs($editor)->get('/manage/museums')->assertInertia(fn (Assert $page) => $page->where('museums.0.attention', []));
    }
}
