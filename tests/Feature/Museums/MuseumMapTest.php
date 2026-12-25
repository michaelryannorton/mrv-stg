<?php

namespace Tests\Feature\Museums;

use App\Console\Commands\LocateMuseums;
use App\Models\Listing;
use App\Services\Places\Geocoder;
use App\Support\Listings\ListingDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\PublishesImports;
use Tests\TestCase;

/** The map view: which museums have a point sent, and the command that looks up the missing ones. */
class MuseumMapTest extends TestCase
{
    use PublishesImports;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // These tests are about what a page says. The rule that an open site lists only a museum with a shown picture is in MuseumPicturesTest.
        config(['app.invite_only' => false]);
    }

    private function listing(string $slug, array $with = []): Listing
    {
        $listing = Listing::create([...[
            'collection' => Listing::MUSEUMS, 'slug' => $slug, 'source_id' => $slug, 'name' => ucfirst($slug), 'community' => 'Barstow',
            'street_address' => '1 Main St', 'visit_mode' => 'walk_in', 'review_state' => 'public',
        ], ...$with]);
        $this->givePicture($listing);

        return $listing;
    }

    private function fakeGeocoder(): object
    {
        $fake = new class implements Geocoder
        {
            public array $asked = [];

            public function name(): string
            {
                return 'fake';
            }

            public function locate(string $address): ?array
            {
                $this->asked[] = $address;

                return str_contains($address, 'Nowhere') ? null : ['latitude' => 34.5, 'longitude' => -117.25, 'matched_address' => $address];
            }
        };
        $this->app->instance(Geocoder::class, $fake);

        return $fake;
    }

    public function test_a_point_is_sent_only_for_a_place_a_visitor_can_walk_into_and_is_rounded(): void
    {
        $this->listing('open', ['latitude' => 34.912345678, 'longitude' => -117.012345678]);
        $this->listing('closed', ['latitude' => 34.8, 'longitude' => -117.1, 'visit_mode' => 'closed_pending_reopening']);
        $this->listing('reservation', ['latitude' => 34.7, 'longitude' => -117.2, 'visit_mode' => 'reservation_only']);
        $this->listing('nopoint');

        $cards = collect(app(ListingDirectory::class)->cards(Listing::MUSEUMS))->keyBy('slug');

        $this->assertSame([34.9123, -117.0123], $cards['open']['point']);
        $this->assertNull($cards['closed']['point']);
        $this->assertNull($cards['reservation']['point']);
        $this->assertNull($cards['nopoint']['point']);
    }

    public function test_the_list_page_carries_the_points_and_never_the_source_of_a_point(): void
    {
        $this->listing('open', ['latitude' => 34.9, 'longitude' => -117.0, 'coordinate_source' => 'census']);

        $this->get('/museums?view=map')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('museums/index')
            ->has('museums.0.point', 2)
            ->where('museums.0.point.0', 34.9)
            ->missing('museums.0.coordinate_source')
            ->missing('museums.0.latitude'));
    }

    public function test_the_locate_command_lists_without_sending_and_saves_with_apply(): void
    {
        $fake = $this->fakeGeocoder();
        $this->listing('needs');
        $this->listing('has', ['latitude' => 34.0, 'longitude' => -117.0, 'coordinate_source' => 'research']);
        $this->listing('closed', ['visit_mode' => 'closed_pending_reopening']);
        $this->listing('noaddress', ['street_address' => '']);

        $this->artisan('museums:locate')->expectsOutputToContain('1 museums have a street address and no map point')->assertSuccessful();
        $this->assertSame([], $fake->asked);
        $this->assertNull(Listing::where('slug', 'needs')->value('latitude'));

        $this->artisan('museums:locate', ['--apply' => true])->assertSuccessful();

        $this->assertSame(['1 Main St, Barstow, CA'], $fake->asked);
        $needs = Listing::where('slug', 'needs')->first();
        $this->assertSame(34.5, $needs->latitude);
        $this->assertSame('fake', $needs->coordinate_source);
        $this->assertSame(34.0, Listing::where('slug', 'has')->value('latitude'));
        $this->assertNull(Listing::where('slug', 'closed')->value('latitude'));
    }

    public function test_an_address_that_is_not_found_leaves_no_point(): void
    {
        $this->fakeGeocoder();
        $this->listing('lost', ['street_address' => '5 Nowhere Rd']);

        $this->artisan('museums:locate', ['--apply' => true])->expectsOutputToContain('Not found')->assertSuccessful();

        $this->assertNull(Listing::where('slug', 'lost')->value('latitude'));
    }

    public function test_a_plainer_form_of_the_address_is_tried_when_the_first_is_not_found(): void
    {
        $fake = new class implements Geocoder
        {
            public array $asked = [];

            public function name(): string
            {
                return 'fake';
            }

            public function locate(string $address): ?array
            {
                $this->asked[] = $address;

                return $address === '557 W Lancaster Blvd, Lancaster, CA' ? ['latitude' => 34.69, 'longitude' => -118.13, 'matched_address' => $address] : null;
            }
        };
        $this->app->instance(Geocoder::class, $fake);
        $this->listing('hotel', ['street_address' => '557 West Lancaster Boulevard, Suite 2', 'community' => 'Lancaster']);

        $this->artisan('museums:locate', ['--apply' => true])->assertSuccessful();

        $this->assertSame(['557 West Lancaster Boulevard, Suite 2, Lancaster, CA', '557 W Lancaster Blvd, Lancaster, CA'], $fake->asked);
        $this->assertSame(34.69, Listing::where('slug', 'hotel')->value('latitude'));
    }

    public function test_the_variants_name_the_postal_town_and_leave_off_the_unit(): void
    {
        $this->assertSame(
            ['36600 Ghost Town Road, Calico, CA', '36600 Ghost Town Rd, Yermo, CA'],
            LocateMuseums::variants('36600 Ghost Town Road', 'Calico'),
        );
        $this->assertSame(
            ['15492 7th Street, Suite A, Victorville, CA', '15492 7th St, Victorville, CA'],
            LocateMuseums::variants('15492 7th Street, Suite A', 'Victorville'),
        );
    }
}
