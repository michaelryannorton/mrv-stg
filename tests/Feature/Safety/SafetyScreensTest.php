<?php

namespace Tests\Feature\Safety;

use App\Models\CommunityGroup;
use App\Models\ContentHold;
use App\Models\GroupTopic;
use App\Models\ModerationLog;
use App\Models\SafetyLog;
use App\Models\User;
use App\Support\Account\SecondStep;
use App\Support\Dashboard\Waiting;
use App\Support\Groups\Conversations;
use App\Support\Groups\Invitations;
use App\Support\Safety\ContactScreen;
use App\Support\Safety\ContentHolds;
use App\Support\Safety\SafetySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The queue, the history and the settings screens, who may open them, and what they do. */
class SafetyScreensTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $admin;

    private User $newcomer;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true, 'auth.second_step.enabled' => false]);
        Notification::fake();
        foreach (['resident', 'administrator'] as $role) {
            Role::findOrCreate($role);
        }
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
        $this->newcomer = $this->person('member');
        $this->useRealPostingLimits();
    }

    private function person(string $role = 'member', int $ageDays = 0): User
    {
        $user = User::factory()->create(['created_at' => now()->subDays($ageDays)])->assignRole('resident');
        Invitations::recordTerms($user);
        $this->group->appoint($user, $role);

        return $user;
    }

    private function hold(?User $author = null, string $text = 'Call 760-555-1234'): ContentHold
    {
        $author ??= $this->newcomer;
        Conversations::start($this->group, null, $author, ['title' => 'Offer', 'body' => $text]);

        return ContentHold::latest('id')->firstOrFail();
    }

    private function reviewer(string ...$permissions): User
    {
        $user = User::factory()->create()->assignRole('resident');
        foreach ($permissions as $permission) {
            $user->givePermissionTo($permission);
        }

        return $user;
    }

    public function test_who_may_open_which_screen(): void
    {
        $plain = $this->person('member', 60);
        $leader = $this->person('owner', 60);
        $reviewer = $this->reviewer('moderation.review');
        $configurer = $this->reviewer('moderation.review', 'moderation.configure');

        foreach (['queue', 'history', 'settings'] as $screen) {
            $this->assertContains($this->get("/admin/safety/{$screen}")->getStatusCode(), [302, 404], 'a visitor who is not signed in is turned away');
        }
        foreach (['queue', 'history'] as $screen) {
            foreach ([$plain, $leader] as $nobody) {
                $this->actingAs($nobody)->get("/admin/safety/{$screen}")->assertNotFound();
            }
            foreach ([$this->admin, $reviewer, $configurer] as $somebody) {
                $this->actingAs($somebody)->get("/admin/safety/{$screen}")->assertOk();
            }
        }
        foreach ([$plain, $leader, $reviewer] as $nobody) {
            $this->actingAs($nobody)->get('/admin/safety/settings')->assertNotFound();
            $this->actingAs($nobody)->put('/admin/safety/settings/limits', [])->assertNotFound();
        }
        foreach ([$this->admin, $configurer] as $somebody) {
            $this->actingAs($somebody)->get('/admin/safety/settings')->assertOk()->assertInertia(fn ($page) => $page->component('admin/safety/settings'));
        }
        $this->actingAs($plain)->post('/admin/safety/queue/bulk', ['action' => 'approve', 'ids' => [1]])->assertNotFound();
    }

    public function test_the_queue_shows_the_item_to_a_reviewer_and_counts_it_in_the_waiting_numbers(): void
    {
        $hold = $this->hold();

        $this->actingAs($this->admin)->get('/admin/safety/queue')->assertOk()->assertInertia(fn ($page) => $page
            ->component('admin/safety/queue')
            ->where('counts.pending', 1)
            ->has('holds', 1)
            ->where('holds.0.id', $hold->id)
            ->where('holds.0.text', fn ($text) => str_contains($text, '760-555-1234'))
            ->where('holds.0.person.name', $this->newcomer->name)
            ->where('holds.0.group', 'Walkers')
            ->where('holds.0.rules.0', 'Phone number')
            ->where('holds.0.person.tier', 'new'));
        $this->assertSame(1, Waiting::queues($this->admin)['held']);
        $this->assertArrayNotHasKey('held', Waiting::queues($this->person('member', 60)));
        $this->actingAs($this->admin)->get('/admin/safety/queue?status=approved')->assertInertia(fn ($page) => $page->has('holds', 0));
        $this->actingAs($this->admin)->get('/admin/safety/queue?q=Walkers')->assertInertia(fn ($page) => $page->has('holds', 1));
        $this->actingAs($this->admin)->get('/admin/safety/queue?q=nothing-like-it')->assertInertia(fn ($page) => $page->has('holds', 0));
        $this->actingAs($this->admin)->get('/admin/safety/queue?rule=email')->assertInertia(fn ($page) => $page->has('holds', 0));
        $this->actingAs($this->admin)->get('/admin/safety/queue?rule=phone')->assertInertia(fn ($page) => $page->has('holds', 1));
    }

    public function test_a_reviewer_approves_and_declines_and_it_is_in_the_history(): void
    {
        $reviewer = $this->reviewer('moderation.review');
        [$first, $second] = [$this->hold(), $this->hold($this->person('member'), 'Email me at a@example.com')];

        $this->actingAs($reviewer)->post("/admin/safety/queue/{$first->id}/approve", ['note' => 'My own phone number, fine'])->assertSessionHas('success');
        $this->actingAs($reviewer)->post("/admin/safety/queue/{$second->id}/reject", ['note' => 'A scam', 'suspend' => true])->assertSessionHas('success');

        $this->assertSame(ContentHold::APPROVED, $first->fresh()->status);
        $this->assertSame(ContentHold::REJECTED, $second->fresh()->status);
        $this->assertNotNull($second->person->fresh()->suspended_at);
        $this->assertNull(GroupTopic::withoutGlobalScopes()->where('author_id', $first->person_id)->first()->screened_at);

        $this->actingAs($reviewer)->get('/admin/safety/history')->assertInertia(fn ($page) => $page
            ->has('entries', 5)
            ->where('entries.0.action', 'account_suspended')
            ->where('entries.0.who', $reviewer->name));
        $this->actingAs($reviewer)->post("/admin/safety/queue/{$second->id}/reopen")->assertSessionHas('success');
        $this->assertSame(ContentHold::PENDING, $second->fresh()->status);
    }

    public function test_several_items_are_decided_together(): void
    {
        $holds = collect(range(1, 3))->map(fn () => $this->hold($this->person('member')));

        $this->actingAs($this->admin)->post('/admin/safety/queue/bulk', ['action' => 'approve', 'ids' => $holds->take(2)->pluck('id')->all(), 'note' => 'Checked'])
            ->assertSessionHas('success', 'Done for 2 items.');
        $this->actingAs($this->admin)->post('/admin/safety/queue/bulk', ['action' => 'reject', 'ids' => [$holds[2]->id]])->assertSessionHas('success', 'Done for 1 item.');

        $this->assertSame([ContentHold::APPROVED, ContentHold::APPROVED, ContentHold::REJECTED], $holds->map(fn ($hold) => $hold->fresh()->status)->all());
        $this->actingAs($this->admin)->post('/admin/safety/queue/bulk', ['action' => 'approve', 'ids' => []])->assertSessionHasErrors('ids');
    }

    public function test_the_history_is_filtered_by_who_what_whom_group_date_and_note(): void
    {
        $hold = $this->hold();
        $other = $this->hold($this->person('member'), 'x@example.org');
        $this->actingAs($this->admin)->post("/admin/safety/queue/{$hold->id}/approve", ['note' => 'lunch menu']);
        $second = User::factory()->create(['name' => 'Bea Reviewer'])->assignRole('administrator');
        $this->actingAs($second)->post("/admin/safety/queue/{$other->id}/reject", ['note' => 'scam']);

        $count = fn (string $query) => collect($this->actingAs($this->admin)->get("/admin/safety/history?{$query}")->viewData('page')['props']['entries'])->count();
        $this->assertSame(4, $count(''));
        $this->assertSame(1, $count('action=hold_approved'));
        $this->assertSame(1, $count('who=Bea'));
        $this->assertSame(1, $count('who='.urlencode($this->admin->email)));
        $this->assertSame(2, $count('person='.urlencode($hold->person->name)));
        $this->assertSame(4, $count('group=Walk'));
        $this->assertSame(0, $count('group=Readers'));
        $this->assertSame(1, $count('q=lunch'));
        $this->assertSame(4, $count('from='.now()->subDay()->toDateString().'&to='.now()->addDay()->toDateString()));
        $this->assertSame(0, $count('to='.now()->subDays(3)->toDateString()));
    }

    public function test_the_history_can_show_what_group_leaders_and_moderators_did(): void
    {
        $owner = $this->person('owner', 60);
        ModerationLog::record('topic_removed', $this->group, $owner, $this->newcomer->id, 'Spam');

        $this->actingAs($this->admin)->get('/admin/safety/history?source=groups')->assertInertia(fn ($page) => $page
            ->where('source', 'groups')->has('entries', 1)->where('entries.0.what', 'Removed a topic')->where('entries.0.who', $owner->name)
            ->where('entries.0.person', $this->newcomer->name)->where('entries.0.group', 'Walkers'));
        $this->actingAs($this->admin)->get('/admin/safety/history?source=groups&who='.urlencode($owner->name))->assertInertia(fn ($page) => $page->has('entries', 1));
        $this->actingAs($this->admin)->get('/admin/safety/history')->assertInertia(fn ($page) => $page->has('entries', 0));
    }

    public function test_the_limits_are_saved_checked_and_put_back_from_the_history(): void
    {
        $limits = SafetySettings::all()['limits'];
        $payload = $limits + ['join' => SafetySettings::all()['join']];
        $payload['tiers']['new']['reply']['burst'] = 2;

        $this->actingAs($this->admin)->put('/admin/safety/settings/limits', $payload)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(2, SafetySettings::limit('new', 'reply')['burst']);

        $payload['tiers']['new']['reply']['burst'] = 0;
        $this->actingAs($this->admin)->put('/admin/safety/settings/limits', $payload)->assertSessionHasErrors('tiers.new.reply.burst');
        $this->assertSame(2, SafetySettings::limit('new', 'reply')['burst'], 'a refused save changes nothing');

        $entry = SafetyLog::where('action', 'setting_changed')->sole();
        $this->actingAs($this->admin)->get('/admin/safety/history?action=setting_changed')->assertInertia(fn ($page) => $page->where('entries.0.restorable', true));
        $this->actingAs($this->admin)->post("/admin/safety/settings/restore/{$entry->id}")->assertSessionHas('success');
        $this->assertSame(4, SafetySettings::limit('new', 'reply')['burst']);

        $this->actingAs($this->admin)->put('/admin/safety/settings/limits', $limits + ['join' => ['per_address_hour' => 50, 'per_email_hour' => 5]] + [])->assertSessionHasNoErrors();
        $this->assertSame(50, SafetySettings::get('join.per_address_hour'));
        $this->actingAs($this->admin)->post('/admin/safety/settings/reset/limits')->assertSessionHas('success');
        $this->assertSame(30, SafetySettings::get('join.per_address_hour'));
        $this->actingAs($this->admin)->post('/admin/safety/settings/reset/nothing')->assertNotFound();
    }

    public function test_the_contact_patterns_are_saved_only_when_they_pass_their_own_examples(): void
    {
        $rules = SafetySettings::get('contact.rules');
        $send = fn (array $rules, array $extra = []) => $this->actingAs($this->admin)->put('/admin/safety/settings/contact', [
            'new_account_hours' => 12, 'new_account_posts' => 2, 'allowed_hosts' => "https://Library.Example.gov/events\n\nschool.example.edu", 'rules' => $rules, ...$extra,
        ]);

        $send($rules)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(12, SafetySettings::get('contact.new_account_hours'));
        $this->assertSame(['library.example.gov', 'school.example.edu'], SafetySettings::get('contact.allowed_hosts'));

        $broken = $rules;
        $broken[0]['pattern'] = '(unclosed';
        $send($broken)->assertSessionHasErrors('rules.0.pattern');
        $broken[0]['pattern'] = '.*';
        $send($broken)->assertSessionHasErrors('rules.0.pattern');
        $send($rules, ['allowed_hosts' => 'not a host'])->assertSessionHasErrors('allowed_hosts');
        $this->assertSame(['library.example.gov', 'school.example.edu'], SafetySettings::get('contact.allowed_hosts'), 'a refused save changes nothing');

        $added = $rules;
        $added[] = ['key' => 'custom_1', 'label' => 'Crypto', 'enabled' => true, 'pattern' => '\bbitcoin\b', 'must' => ['buy bitcoin now'], 'must_not' => ['a bit of coin']];
        $send($added)->assertSessionHasNoErrors();
        $this->assertSame(['custom_1'], ContactScreen::scan('Buy Bitcoin today'));
        $this->assertNotNull(SafetyLog::where('action', 'setting_changed')->latest('id')->first()->meta['before']['contact']);
    }

    public function test_the_test_box_shows_what_would_be_held_and_tries_a_draft_pattern(): void
    {
        $this->actingAs($this->admin)->post('/admin/safety/settings/test', ['text' => 'ring 760 555 1234 or anna (at) example (dot) com', 'pattern' => '\bring\b'])->assertRedirect();
        $this->actingAs($this->admin)->from('/admin/safety/settings')->followingRedirects()->post('/admin/safety/settings/test', ['text' => 'ring 760 555 1234 or anna (at) example (dot) com', 'pattern' => '\bring\b'])
            ->assertInertia(fn ($page) => $page->where('testResult.hits', ['Email address', 'Web address', 'Phone number'])->where('testResult.draft.matched', true)
                ->where('testResult.tidied', fn ($tidied) => str_contains($tidied, 'anna@example.com')));
        $this->actingAs($this->admin)->post('/admin/safety/settings/test', ['text' => 'x'])->assertRedirect();
        $this->assertSame(0, SafetyLog::count(), 'trying text changes and records nothing');
    }

    public function test_an_administrator_gives_the_review_permission_and_it_works_at_once(): void
    {
        $helper = $this->person('member', 60);
        $this->actingAs($helper)->get('/admin/safety/queue')->assertNotFound();

        $this->actingAs($this->admin)->put("/admin/users/{$helper->id}/safety-powers", ['permissions' => ['moderation.configure']])->assertSessionHas('success');
        $this->assertTrue($helper->fresh()->hasPermissionTo('moderation.review'), 'changing the settings includes reviewing');
        $this->actingAs($helper->fresh())->get('/admin/safety/queue')->assertOk();
        $this->actingAs($helper->fresh())->get('/admin/safety/settings')->assertOk();

        $this->actingAs($this->admin)->put("/admin/users/{$helper->id}/safety-powers", ['permissions' => ['moderation.review']]);
        $this->actingAs($helper->fresh())->get('/admin/safety/settings')->assertNotFound();
        $this->actingAs($this->admin)->put("/admin/users/{$helper->id}/safety-powers", ['permissions' => []]);
        $this->actingAs($helper->fresh())->get('/admin/safety/queue')->assertNotFound();
        $this->assertSame(['permission_granted', 'permission_granted', 'permission_revoked', 'permission_revoked'], SafetyLog::orderBy('id')->pluck('action')->all());

        $this->actingAs($this->admin)->put("/admin/users/{$this->admin->id}/safety-powers", ['permissions' => []])->assertNotFound();
        $this->actingAs($helper)->put("/admin/users/{$helper->id}/safety-powers", ['permissions' => ['moderation.review']])->assertForbidden();
        $this->actingAs($this->admin)->put("/admin/users/{$helper->id}/safety-powers", ['permissions' => ['groups.set-access']])->assertSessionHasErrors('permissions.0');
    }

    public function test_those_who_may_review_are_asked_for_the_sign_in_code(): void
    {
        config(['auth.second_step.enabled' => true]);
        $this->assertFalse(SecondStep::requiredFor($this->person('member', 60)));
        $this->assertTrue(SecondStep::requiredFor($this->reviewer('moderation.review')));
        $this->assertTrue(SecondStep::requiredFor($this->admin));
    }

    public function test_a_member_cannot_reach_the_queue_through_a_hold_in_another_group(): void
    {
        $hold = $this->hold();
        $this->actingAs($this->person('owner', 60))->post("/admin/safety/queue/{$hold->id}/approve")->assertNotFound();
        $this->assertSame(ContentHold::PENDING, $hold->fresh()->status);
        ContentHolds::approve($hold, $this->admin);
    }
}
