<?php

namespace Tests\Feature\Emails;

use App\Models\User;
use App\Support\Emails\EmailCatalog;
use App\Support\Emails\StaffNotices;
use App\Support\Groups\Invitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Which of the "something is waiting" emails a member of staff gets. */
class StaffNoticeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['groups.enabled' => true, 'services.holiday_lights.enabled' => true]);
    }

    private function person(string $role): User
    {
        $user = User::factory()->create()->assignRole($role);
        Invitations::recordTerms($user);

        return $user;
    }

    private function choose(User $user, string $notice, bool $on)
    {
        return $this->actingAs($user)->from('/settings/profile')->put('/settings/staff-email', ['notice' => $notice, 'on' => $on]);
    }

    private function names(string $notice, ?User $except = null): array
    {
        return StaffNotices::recipients($notice, $except)->pluck('id')->all();
    }

    public function test_each_person_is_offered_the_notices_they_can_act_on(): void
    {
        $offered = fn (User $user) => array_column($this->actingAs($user)->get('/settings/profile')->assertOk()->viewData('page')['props']['staffEmail'], 'key');
        [$admin, $editor, $resident] = [$this->person('administrator'), $this->person('editor'), $this->person('resident')];

        $this->assertSame(['submissions-waiting', 'holiday-waiting', 'art-waiting', 'reports-daily', 'held-items'], $offered($admin));
        $this->assertSame(['art-waiting'], $offered($editor));
        $this->assertSame([], $offered($resident));
        $this->choose($editor, 'reports-daily', false)->assertSessionHasErrors('notice');
        $this->choose($resident, 'held-items', false)->assertSessionHasErrors('notice');
        $this->assertNull($resident->fresh()->profile);

        // A member who was given the review of held posts gets that one.
        $resident->givePermissionTo('moderation.review');
        $this->assertSame(['held-items'], $offered($resident->fresh()));

        // Sections that are off are not offered, nor named.
        config(['groups.enabled' => false, 'services.holiday_lights.enabled' => false]);
        $this->assertSame(['submissions-waiting', 'art-waiting'], $offered($admin));
        $this->assertStringNotContainsStringIgnoringCase('holiday', json_encode($this->get('/settings/profile')->viewData('page')['props']));
        foreach ($offered($admin) as $key) {
            $this->assertNotNull(EmailCatalog::find($key));
        }
    }

    public function test_a_notice_always_reaches_somebody(): void
    {
        [$first, $second] = [$this->person('administrator'), $this->person('administrator')];
        $this->choose($first, 'submissions-waiting', false)->assertSessionHas('success');
        $this->assertSame([$second->id], $this->names(StaffNotices::SUBMISSIONS));
        $this->assertSame([$first->id, $second->id], $this->names(StaffNotices::REPORTS));

        // The last one cannot turn it off, and the screen says so.
        $this->choose($second, 'submissions-waiting', false)->assertSessionHas('error');
        $this->assertSame([$second->id], $this->names(StaffNotices::SUBMISSIONS));
        $this->get('/settings/profile')->assertInertia(fn (Assert $page) => $page->where('staffEmail.0.on', true)->where('staffEmail.0.last', true));

        // When the last one is suspended or has gone, it comes to those who had turned it off.
        $second->forceFill(['suspended_at' => now()])->save();
        $this->assertSame([$first->id], $this->names(StaffNotices::SUBMISSIONS));
        $this->actingAs($first->fresh())->get('/settings/profile')
            ->assertInertia(fn (Assert $page) => $page->where('staffEmail.0.on', true)->where('staffEmail.0.last', true));

        $second->forceFill(['suspended_at' => null])->save();
        $this->choose($first->fresh(), 'submissions-waiting', true);
        $this->assertSame([$first->id, $second->id], $this->names(StaffNotices::SUBMISSIONS));
    }

    public function test_someone_who_has_not_accepted_the_invitation_does_not_count(): void
    {
        [$admin, $invited] = [$this->person('administrator'), $this->person('administrator')];
        $invited->forceFill(['invited_at' => now(), 'invitation_accepted_at' => null])->save();
        $this->assertSame([$admin->id], $this->names(StaffNotices::HELD));
        $this->choose($admin, 'held-items', false)->assertSessionHas('error');
    }

    public function test_the_sender_of_an_art_change_is_left_out_and_someone_else_is_told(): void
    {
        [$admin, $editor] = [$this->person('administrator'), $this->person('editor')];
        $this->choose($admin, 'art-waiting', false);
        $this->assertSame([$editor->id], $this->names(StaffNotices::ART));
        $this->assertSame([$admin->id], $this->names(StaffNotices::ART, except: $editor));
    }

    public function test_the_email_page_names_who_gets_it(): void
    {
        [$first, $second] = [$this->person('administrator'), $this->person('administrator')];
        $this->choose($first, 'reports-daily', false);
        $this->get('/admin/emails/reports-daily')->assertInertia(fn (Assert $page) => $page
            ->where('email.facts', fn ($facts) => collect($facts)->firstWhere('label', 'Who gets it now')['text'] === $second->name));
    }
}
