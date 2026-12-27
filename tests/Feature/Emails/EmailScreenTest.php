<?php

namespace Tests\Feature\Emails;

use App\Models\User;
use App\Support\Emails\EmailCatalog;
use App\Support\Groups\Invitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EmailScreenTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(string $role): User
    {
        $user = User::factory()->create()->assignRole($role);
        Invitations::recordTerms($user);

        return $user;
    }

    public function test_only_administrators_see_it(): void
    {
        $this->get('/admin/emails')->assertRedirect('/login');
        foreach (['editor', 'curator', 'resident'] as $role) {
            $user = $this->userWith($role);
            $this->actingAs($user)->get('/admin/emails')->assertForbidden();
            $this->actingAs($user)->get('/admin/emails/sign-in-code')->assertForbidden();
        }
    }

    public function test_each_version_of_each_email_opens_and_nothing_is_sent(): void
    {
        Notification::fake();
        $admin = $this->userWith('administrator');
        $emails = array_merge(...array_column(EmailCatalog::shown(), 'emails'));

        $this->actingAs($admin)->get('/admin/emails')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/emails/index')
            ->where('sections', fn ($sections) => collect($sections)->sum(fn ($section) => count($section['emails'])) === count($emails)));

        foreach ($emails as $email) {
            foreach (array_keys($email['samples']) as $version) {
                $this->actingAs($admin)->get("/admin/emails/{$email['key']}?version={$version}")->assertOk()->assertInertia(fn (Assert $page) => $page
                    ->component('admin/emails/show')
                    ->where('version', $version)
                    ->where('preview.html', fn (string $html) => str_contains($html, '<base target="_blank">'))
                    ->where('preview.subject', fn (string $subject) => $subject !== ''));
            }
        }
        Notification::assertNothingSent();
    }

    public function test_an_unknown_version_shows_the_first_and_an_unknown_email_is_not_found(): void
    {
        $admin = $this->userWith('administrator');

        $this->actingAs($admin)->get('/admin/emails/held-items?version=nope')->assertInertia(fn (Assert $page) => $page->where('version', 'held-items-one'));
        $this->actingAs($admin)->get('/admin/emails/no-such-email')->assertNotFound();
    }

    public function test_the_hidden_section_is_not_named_while_it_is_off(): void
    {
        $admin = $this->userWith('administrator');
        config(['services.holiday_lights.enabled' => false]);

        $sent = fn (string $address) => json_encode($this->actingAs($admin)->get($address)->assertOk()->viewData('page')['props']);

        foreach (['', '/site-invitation?version=invitation-editor', '/site-invitation?version=invitation-several'] as $address) {
            $this->assertStringNotContainsStringIgnoringCase('holiday', $sent("/admin/emails{$address}"));
        }
        $this->actingAs($admin)->get('/admin/emails/holiday-waiting')->assertNotFound();

        config(['services.holiday_lights.enabled' => true]);
        $this->actingAs($admin)->get('/admin/emails/holiday-waiting')->assertOk();
    }
}
