<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Report;
use App\Models\User;
use App\Models\UserProfile;
use App\Notifications\AccountDeletionRequested;
use App\Notifications\ConfirmNewEmail;
use App\Notifications\EmailChangeRequested;
use App\Notifications\EmailInUse;
use App\Support\Account\EmailChange;
use App\Support\Groups\Invitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $person;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        Storage::fake('public');
        Notification::fake();
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        $this->person = $this->member(['email' => 'old@example.org']);
    }

    private function member(array $attributes = [], string $role = 'member'): User
    {
        $user = User::factory()->create($attributes)->assignRole('resident');
        Invitations::recordTerms($user);
        $this->group->appoint($user, $role);

        return $user;
    }

    private function askFor(string $email): void
    {
        $this->actingAs($this->person)->patch('/settings/profile', ['name' => $this->person->name, 'email' => $email, 'current_password' => 'password'])
            ->assertSessionHasNoErrors();
        $this->person->refresh();
    }

    public function test_a_new_address_takes_effect_only_when_confirmed_while_signed_in(): void
    {
        $this->askFor('new@example.org');
        $this->assertSame('old@example.org', $this->person->email);
        Notification::assertSentOnDemand(ConfirmNewEmail::class);
        Notification::assertSentTo($this->person, EmailChangeRequested::class);

        $link = app(EmailChange::class)->link($this->person);
        auth()->logout();
        $this->get($link)->assertRedirect('/login');
        $this->actingAs($this->member())->get($link)->assertForbidden();

        $this->actingAs($this->person)->get($link)->assertInertia(fn (Assert $page) => $page->component('settings/confirm-email')->where('email', 'new@example.org'));
        $this->assertSame('old@example.org', $this->person->fresh()->email);
        $this->post($link)->assertRedirect('/settings/profile');
        $this->assertSame('new@example.org', $this->person->fresh()->email);
        $this->assertNull($this->person->fresh()->pending_email);
    }

    public function test_a_changed_cancelled_or_unsigned_link_does_nothing(): void
    {
        $this->askFor('new@example.org');
        $first = app(EmailChange::class)->link($this->person);
        $this->actingAs($this->person)->get("/settings/email/{$this->person->id}/".sha1('new@example.org'))->assertForbidden();

        $this->askFor('other@example.org');
        $this->post($first);
        $this->assertSame('old@example.org', $this->person->fresh()->email);

        $link = app(EmailChange::class)->link($this->person);
        $this->delete('/settings/email');
        $this->post($link);
        $this->assertSame('old@example.org', $this->person->fresh()->email);
    }

    public function test_the_password_is_asked_and_a_used_address_looks_the_same_to_the_person_asking(): void
    {
        $this->actingAs($this->person)->patch('/settings/profile', ['name' => 'A', 'email' => 'new@example.org', 'current_password' => 'wrong'])
            ->assertSessionHasErrors('current_password');
        $this->assertNull($this->person->fresh()->pending_email);

        $this->member(['email' => 'taken@example.org']);
        $this->askFor('taken@example.org');
        $this->assertSame('taken@example.org', $this->person->pending_email);
        Notification::assertSentOnDemand(EmailInUse::class);
        Notification::assertSentOnDemandTimes(ConfirmNewEmail::class, 0);
        $this->actingAs($this->person)->post(app(EmailChange::class)->link($this->person));
        $this->assertSame('old@example.org', $this->person->fresh()->email);
    }

    public function test_the_profile_is_shown_to_the_group_and_the_picture_is_drawn_again(): void
    {
        $this->actingAs($this->person)->post('/settings/about', [
            'bio' => 'I walk early.', 'city' => 'Barstow', 'no_ai' => true, 'picture' => UploadedFile::fake()->image('me.jpg', 900, 900),
        ])->assertSessionHasNoErrors();
        $profile = UserProfile::where('user_id', $this->person->id)->firstOrFail();
        Storage::disk('public')->assertExists("profiles/{$profile->picture_key}/480.webp");

        $this->actingAs($this->member())->get('/groups/walkers')->assertInertia(fn (Assert $page) => $page
            ->where('members', fn ($members) => collect($members)->contains(fn ($m) => $m['bio'] === 'I walk early.'
                && $m['city'] === 'Barstow' && $m['picture'] === $profile->pictureUrl() && ! isset($m['email']))));

        $this->actingAs($this->person)->post('/settings/about', ['remove_picture' => true]);
        Storage::disk('public')->assertMissing("profiles/{$profile->picture_key}/480.webp");
        $this->assertNull($profile->fresh()->picture_key);
    }

    public function test_a_file_that_is_not_a_picture_is_refused(): void
    {
        $this->actingAs($this->person)->post('/settings/about', ['no_ai' => true, 'picture' => UploadedFile::fake()->create('me.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('picture');
    }

    public function test_a_reported_picture_is_kept_and_an_administrator_can_take_it_off_the_profile(): void
    {
        $this->actingAs($this->person)->post('/settings/about', ['bio' => 'Rude words', 'no_ai' => true, 'picture' => UploadedFile::fake()->image('me.png', 600, 600)]);
        $key = $this->person->profile()->first()->picture_key;
        $reporter = $this->member();
        $seat = $this->group->membershipFor($this->person);
        $this->actingAs($reporter)->post("/groups/walkers/members/{$seat->id}/report", ['category' => Report::CATEGORIES[0]]);
        $report = Report::firstOrFail();
        $this->assertStringContainsString($key, $report->snapshot['picture']);

        $admin = User::factory()->create()->assignRole('administrator');
        $this->actingAs($admin)->put("/admin/reports/{$report->id}", ['status' => 'open', 'action' => 'clear_profile'])->assertSessionHasNoErrors();
        $this->assertNull($this->person->profile()->first()->picture_key);
        $this->assertNull($this->person->profile()->first()->bio);
        Storage::disk('public')->assertExists("profiles/{$key}/480.webp");
        $this->assertDatabaseHas('moderation_log', ['action' => 'profile_cleared', 'target_user_id' => $this->person->id]);
    }

    public function test_deletion_is_asked_for_with_the_password_and_can_be_taken_back(): void
    {
        $admin = User::factory()->create()->assignRole('administrator');
        $this->actingAs($this->person)->post('/settings/deletion', ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->actingAs($this->person)->post('/settings/deletion', ['current_password' => 'password']);
        $this->assertNotNull($this->person->fresh()->deletion_requested_at);
        Notification::assertSentTo($admin, AccountDeletionRequested::class);

        $this->actingAs($admin)->get('/admin/users')->assertInertia(fn (Assert $page) => $page
            ->where('users', fn ($users) => collect($users)->firstWhere('id', $this->person->id)['asked_to_delete'] === true));

        $this->actingAs($this->person)->delete('/settings/deletion');
        $this->assertNull($this->person->fresh()->deletion_requested_at);
        $this->actingAs($admin)->post('/settings/deletion', ['current_password' => 'password'])->assertForbidden();
    }

    public function test_removing_an_account_takes_its_picture_and_says_which_group_has_no_owner(): void
    {
        $owner = $this->member([], 'owner');
        $this->actingAs($owner)->post('/settings/about', ['no_ai' => true, 'picture' => UploadedFile::fake()->image('me.jpg', 600, 600)]);
        $key = $owner->profile()->first()->picture_key;

        $admin = User::factory()->create()->assignRole('administrator');
        $this->actingAs($admin)->post("/admin/users/{$owner->id}/remove")
            ->assertSessionHas('success', "{$owner->name} was removed. Walkers now has no owner: appoint one under Manage groups.");

        $this->assertNull(User::find($owner->id));
        $this->assertDatabaseMissing('user_profiles', ['user_id' => $owner->id]);
        Storage::disk('public')->assertMissing("profiles/{$key}/480.webp");
    }
}
