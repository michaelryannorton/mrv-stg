<?php

namespace Tests\Feature\PublicPages;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** A page that is missing or refused is shown in the site's own look, except where the gate is meant to show nothing. */
class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_address_with_no_page_is_the_sites_own_not_found_page(): void
    {
        config(['app.invite_only' => false]);

        $this->get('/no-such-address-here')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('error')->where('status', 404)->has('auth')->has('site_menu'));
    }

    public function test_a_refused_page_is_the_sites_own_page_with_the_status_kept(): void
    {
        config(['app.invite_only' => false]);
        $user = User::factory()->create();

        $this->actingAs($user)->get('/admin/users')
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page->component('error')->where('status', 403));
    }

    public function test_a_signed_out_visitor_to_a_private_site_gets_the_plain_page(): void
    {
        config(['app.invite_only' => true]);

        $response = $this->get('/no-such-address-here')->assertNotFound();

        $this->assertStringNotContainsString('data-page', $response->getContent());
    }

    public function test_a_signed_in_person_on_a_private_site_gets_the_sites_page(): void
    {
        config(['app.invite_only' => true]);

        $this->actingAs(User::factory()->create())->get('/no-such-address-here')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('error')->where('status', 404));
    }

    public function test_a_request_for_json_still_gets_json(): void
    {
        config(['app.invite_only' => false]);

        $this->getJson('/no-such-address-here')->assertNotFound()->assertJsonMissingPath('component');
    }
}
