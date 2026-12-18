<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupApplication;
use App\Models\GroupApplicationEvent;
use App\Models\ModerationLog;
use App\Models\User;
use App\Support\Groups\Applications;
use App\Support\Groups\EventQuestions;
use App\Support\Groups\GroupRules;
use App\Support\Groups\Invitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** A person with an account asking to join a group that takes requests, and who sets that and its questions. */
class GroupApplyTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => false, 'groups.enabled' => true]);
        foreach (['administrator', 'resident'] as $role) {
            Role::findOrCreate($role);
        }
        $this->group = CommunityGroup::create([
            'name' => 'Painters', 'slug' => 'painters', 'status' => 'active', 'visibility' => 'public', 'admission' => 'approval',
            'rules' => 'Be kind.',
            'join_questions' => EventQuestions::clean([
                ['label' => 'What do you paint?', 'kind' => 'text', 'required' => true],
                ['label' => 'How long have you painted?', 'kind' => 'choice', 'required' => false, 'options' => ['Under a year', 'Over a year']],
            ]),
        ]);
        $this->owner = $this->person('Olive Owner', 'owner');
        $this->admin = User::factory()->create()->assignRole('administrator');
    }

    private function person(string $name = 'Newcomer', ?string $role = null, bool $terms = true): User
    {
        $user = User::factory()->create(['name' => $name])->assignRole('resident');
        if ($terms) {
            Invitations::recordTerms($user);
        }
        if ($role !== null) {
            $this->group->appoint($user, $role);
        }

        return $user;
    }

    private function questionId(string $label): string
    {
        return collect($this->group->fresh()->join_questions)->firstWhere('label', $label)['id'];
    }

    /** A request that is valid for the group above. */
    private function request(array $over = []): array
    {
        return [
            'answers' => [$this->questionId('What do you paint?') => 'Desert skies'],
            'note' => 'Glad to find you.',
            'rules_agreed' => true,
            ...$over,
        ];
    }

    private function ask(User $user, array $over = [])
    {
        return $this->actingAs($user)->post('/groups/painters/apply', $this->request($over));
    }

    private function eventKinds(): array
    {
        return GroupApplicationEvent::orderBy('id')->pluck('kind')->all();
    }

    public function test_a_group_takes_requests_only_when_set_to_approval_and_open_to_view_and_active(): void
    {
        $this->assertTrue($this->group->fresh()->takesApplications());

        $this->group->update(['visibility' => 'listed']);
        $this->assertTrue($this->group->fresh()->takesApplications());
        $this->group->update(['visibility' => 'hidden']);
        $this->assertFalse($this->group->fresh()->takesApplications());
        $this->group->update(['visibility' => 'public', 'status' => 'draft']);
        $this->assertFalse($this->group->fresh()->takesApplications());
        $this->group->update(['status' => 'active', 'joins_paused_at' => now()]);
        $this->assertFalse($this->group->fresh()->takesApplications());
        $this->group->update(['joins_paused_at' => null, 'admission' => 'open']);
        $this->assertFalse($this->group->fresh()->takesApplications());
        $this->assertTrue($this->group->fresh()->takesOpenJoins());
    }

    public function test_the_migration_can_be_undone_and_run_again(): void
    {
        $migration = require base_path('database/migrations/2026_12_17_000002_add_group_applications.php');

        $migration->down();
        $this->assertFalse(Schema::hasTable('group_applications'));
        $this->assertFalse(Schema::hasColumn('community_groups', 'join_questions'));
        $migration->up();
        $migration->up();

        $this->assertTrue(Schema::hasTable('group_applications'));
        $this->assertTrue(Schema::hasTable('group_application_events'));
        $this->assertTrue(Schema::hasColumn('community_groups', 'join_questions'));
        $this->assertTrue(Schema::hasColumn('group_memberships', 'join_request_mail'));
    }

    public function test_the_public_page_says_what_each_visitor_may_do_and_never_carries_the_questions(): void
    {
        $this->get('/groups/painters')->assertInertia(fn (Assert $p) => $p->component('groups/public')->where('joining', 'ask-sign-in'));
        $this->assertStringNotContainsString('What do you paint?', $this->get('/groups/painters')->getContent());

        $person = $this->person();
        $this->actingAs($person)->get('/groups/painters')->assertInertia(fn (Assert $p) => $p->where('joining', 'ask'));
        $this->assertStringNotContainsString('What do you paint?', $this->actingAs($person)->get('/groups/painters')->getContent());
        $this->actingAs($this->owner)->get('/groups/painters?view=public')->assertInertia(fn (Assert $p) => $p->where('joining', 'preview'));

        $this->ask($person)->assertSessionHasNoErrors();
        $this->actingAs($person)->get('/groups/painters')->assertInertia(fn (Assert $p) => $p->where('joining', 'asked'));

        $this->group->update(['joins_paused_at' => now()]);
        $this->app['auth']->forgetGuards();
        $this->get('/groups/painters')->assertInertia(fn (Assert $p) => $p->where('joining', 'closed'));

        $this->group->update(['joins_paused_at' => null, 'admission' => 'invitation']);
        $this->actingAs($this->person('Third'))->get('/groups/painters')->assertInertia(fn (Assert $p) => $p->where('joining', null));
    }

    public function test_a_listed_group_can_be_asked_and_a_removed_or_banned_person_is_told_what_a_paused_group_says(): void
    {
        $this->group->update(['visibility' => 'listed']);
        $removed = $this->person('Removed', 'member');
        $this->group->end($this->group->memberships()->where('user_id', $removed->id)->first(), 'removed');
        $banned = $this->person('Banned');
        $this->group->block($banned);

        $this->actingAs($this->person('Fresh'))->get('/groups/painters')->assertInertia(fn (Assert $p) => $p->where('joining', 'ask'));
        foreach ([$removed, $banned] as $user) {
            $this->actingAs($user)->get('/groups/painters')->assertInertia(fn (Assert $p) => $p->where('joining', 'closed'));
            $this->actingAs($user)->get('/groups/painters/apply')->assertRedirect('/groups/painters')->assertSessionHas('error', __('groups.refused.cannot_join_now'));
            $this->ask($user)->assertRedirect('/groups/painters')->assertSessionHas('error', __('groups.refused.cannot_join_now'));
        }
        $this->assertSame(0, GroupApplication::count());
    }

    public function test_the_apply_screen_sends_the_questions_and_the_rules_and_nothing_about_other_people(): void
    {
        $other = $this->person('Other');
        $this->ask($other);
        $person = $this->person();

        $this->actingAs($person)->get('/groups/painters/apply')->assertInertia(fn (Assert $p) => $p
            ->component('groups/apply')
            ->where('group.name', 'Painters')
            ->where('group.hasRules', true)
            ->where('needsTerms', false)
            ->has('questions', 2)
            ->where('questions.0.label', 'What do you paint?')
            ->where('application', null)
            ->where('declined', null));
        $this->assertStringNotContainsString('Desert skies', $this->actingAs($person)->get('/groups/painters/apply')->getContent());
    }

    public function test_a_request_is_kept_with_its_answers_and_logged(): void
    {
        $person = $this->person();

        $this->ask($person)->assertRedirect('/groups/painters/apply')->assertSessionHas('success');

        $application = GroupApplication::firstOrFail();
        $this->assertSame($person->id, $application->user_id);
        $this->assertSame($this->group->id, $application->community_group_id);
        $this->assertSame('pending', $application->status);
        $this->assertSame('Glad to find you.', $application->note);
        $this->assertSame('Desert skies', $application->answers[0]['answer']);
        $this->assertNotNull($application->rules_agreed_at);
        $this->assertNull($application->answers_hidden_at);
        $this->assertSame(['submitted'], $this->eventKinds());
        $this->assertSame($person->id, GroupApplicationEvent::first()->actor_user_id);
        $this->assertNull($this->group->memberships()->where('user_id', $person->id)->first());

        $this->actingAs($person)->get('/groups/painters/apply')->assertInertia(fn (Assert $p) => $p
            ->where('application.note', 'Glad to find you.')
            ->where('application.rulesAgreed', true)
            ->where('application.answers.'.$this->questionId('What do you paint?'), 'Desert skies'));
    }

    public function test_a_required_question_a_choice_not_offered_and_the_rules_tick_are_checked(): void
    {
        $person = $this->person();
        $kind = $this->questionId('What do you paint?');
        $pace = $this->questionId('How long have you painted?');

        $this->ask($person, ['answers' => []])->assertSessionHasErrors("answers.{$kind}");
        $this->ask($person, ['answers' => [$kind => 'Skies', $pace => 'Forever']])->assertSessionHasErrors("answers.{$pace}");
        $this->ask($person, ['rules_agreed' => false])->assertSessionHasErrors('rules_agreed');
        $this->ask($person, ['note' => str_repeat('a', 501)])->assertSessionHasErrors('note');
        $this->assertSame(0, GroupApplication::count());

        $this->group->update(['rules' => null]);
        $this->ask($person, ['rules_agreed' => false])->assertSessionHasNoErrors();
        $this->assertNull(GroupApplication::first()->rules_agreed_at);
    }

    public function test_a_person_who_has_not_accepted_the_terms_ticks_them_with_the_request(): void
    {
        $person = $this->person('New', null, false);

        $this->ask($person)->assertSessionHasErrors(['adult', 'terms']);
        $this->assertSame(0, GroupApplication::count());

        $this->ask($person, ['adult' => true, 'terms' => true])->assertSessionHasNoErrors();
        $this->assertSame(1, GroupApplication::count());
        $this->assertTrue(Invitations::hasAcceptedTerms($person->fresh()));
    }

    public function test_asking_twice_keeps_one_request_and_a_change_is_logged_only_when_something_differs(): void
    {
        $person = $this->person();
        $this->ask($person);
        $this->ask($person)->assertSessionHasNoErrors();
        $this->assertSame(1, GroupApplication::count());

        $this->actingAs($person)->put('/groups/painters/apply', $this->request())->assertSessionHasNoErrors();
        $this->assertSame(['submitted'], $this->eventKinds());

        $this->actingAs($person)->put('/groups/painters/apply', $this->request(['note' => 'A different note.']))->assertSessionHas('success');
        $this->assertSame(['submitted', 'edited'], $this->eventKinds());
        $this->assertSame('A different note.', GroupApplication::first()->note);
    }

    public function test_a_person_takes_a_request_back_and_may_ask_again_at_once(): void
    {
        $person = $this->person();
        $this->ask($person);

        $this->actingAs($person)->delete('/groups/painters/apply')->assertRedirect('/groups/painters')->assertSessionHas('success');

        $first = GroupApplication::first();
        $this->assertSame('withdrawn', $first->status);
        $this->assertNotNull($first->answers_hidden_at);
        $this->assertSame('Desert skies', $first->answers[0]['answer']);

        $this->ask($person)->assertSessionHasNoErrors();
        $this->assertSame(2, GroupApplication::where('user_id', $person->id)->count());
        $this->assertSame(['submitted', 'withdrawn', 'submitted'], $this->eventKinds());
        $this->actingAs($person)->delete('/groups/painters/apply');
        $this->actingAs($person)->delete('/groups/painters/apply')->assertNotFound();
    }

    public function test_a_waiting_request_is_closed_when_the_person_comes_in_another_way_and_membership_ending_hides_answers(): void
    {
        $person = $this->person();
        $this->ask($person);

        $this->group->appoint($person, 'member');

        $application = GroupApplication::first();
        $this->assertSame('superseded', $application->status);
        $this->assertNotNull($application->answers_hidden_at);
        $this->assertSame(['submitted', 'superseded'], $this->eventKinds());

        $approved = GroupApplication::create(['community_group_id' => $this->group->id, 'user_id' => $person->id, 'status' => 'approved', 'answers' => [['id' => 'x', 'question' => 'Q', 'answer' => 'A']]]);
        $this->group->end($this->group->memberships()->where('user_id', $person->id)->first(), 'left');

        $this->assertNotNull($approved->fresh()->answers_hidden_at);
        $this->assertSame('A', $approved->fresh()->answers[0]['answer']);
    }

    public function test_every_other_group_state_and_person_is_refused_with_the_same_words(): void
    {
        $person = $this->person();
        $refused = fn () => $this->ask($person)->assertRedirect('/groups/painters')->assertSessionHas('error', __('groups.refused.cannot_join_now'));

        $this->group->update(['joins_paused_at' => now()]);
        $this->actingAs($person)->get('/groups/painters/apply')->assertRedirect('/groups/painters')->assertSessionHas('error', __('groups.refused.cannot_join_now'));
        $refused();
        $this->group->update(['joins_paused_at' => null, 'admission' => 'invitation']);
        $refused();
        $this->group->update(['admission' => 'open']);
        $refused();
        $this->group->update(['admission' => 'approval']);
        $this->assertSame(0, GroupApplication::count());

        // A suspended account is signed out before it reaches the page, and the rule refuses it as well.
        $person->forceFill(['suspended_at' => now()])->save();
        $this->assertFalse(Applications::maysApply($this->group->fresh(), $person->fresh()));

        $this->group->update(['visibility' => 'hidden']);
        $this->actingAs($this->person('Other'))->get('/groups/painters/apply')->assertNotFound();
        $this->group->update(['visibility' => 'public', 'status' => 'draft']);
        $this->actingAs($this->person('Another'))->get('/groups/painters/apply')->assertNotFound();
    }

    public function test_a_signed_out_visitor_is_sent_to_log_in_a_member_to_the_group_and_groups_off_is_a_404(): void
    {
        $this->get('/groups/painters/apply')->assertRedirect('/login');
        $this->post('/groups/painters/apply')->assertRedirect('/login');

        $this->actingAs($this->owner)->get('/groups/painters/apply')->assertRedirect('/groups/painters');

        config(['groups.enabled' => false]);
        $person = $this->person();
        $this->actingAs($person)->post('/groups/painters/apply', $this->request())->assertNotFound();
        $this->assertSame(0, GroupApplication::count());
    }

    public function test_requests_are_limited_for_each_person(): void
    {
        $person = $this->person();
        RateLimiter::clear('group-apply:'.$person->id);
        $this->group->update(['admission' => 'invitation']);

        foreach (range(1, 10) as $_) {
            $this->ask($person)->assertSessionHas('error', __('groups.refused.cannot_join_now'));
        }
        $this->ask($person)->assertSessionHas('error', fn ($error) => str_starts_with($error, 'Too many tries'));
    }

    public function test_the_record_of_what_happened_to_a_request_cannot_be_changed_or_removed(): void
    {
        $this->ask($this->person());
        $event = GroupApplicationEvent::firstOrFail();

        $this->assertFalse($event->update(['kind' => 'approved']));
        $this->assertFalse($event->delete());
        $this->assertSame('submitted', $event->fresh()->kind);
    }

    public function test_an_administrator_sets_approval_and_the_questions_and_it_is_written_down(): void
    {
        $this->group->update(['admission' => 'invitation', 'join_questions' => null]);
        $values = fn (array $over = []) => ['name' => 'Painters', 'slug' => 'painters', 'status' => 'active', 'visibility' => 'public', 'admission' => 'approval', ...$over];
        $questions = [['label' => 'Why join?', 'kind' => 'text', 'required' => false]];

        $this->actingAs($this->admin)->put("/admin/groups/{$this->group->id}", $values(['join_questions' => $questions]))->assertSessionHasNoErrors();

        $group = $this->group->fresh();
        $this->assertSame('approval', $group->admission);
        $this->assertSame('Why join?', $group->join_questions[0]['label']);
        $this->assertSame(12, strlen($group->join_questions[0]['id']));
        $this->assertSame(1, ModerationLog::where('action', 'admission_changed')->where('note', 'approval')->count());

        // A save that leaves the questions out keeps them; one that sends an empty list clears them.
        $this->actingAs($this->admin)->put("/admin/groups/{$this->group->id}", $values())->assertSessionHasNoErrors();
        $this->assertCount(1, $this->group->fresh()->join_questions);
        $this->actingAs($this->admin)->put("/admin/groups/{$this->group->id}", $values(['join_questions' => []]))->assertSessionHasNoErrors();
        $this->assertNull($this->group->fresh()->join_questions);
    }

    public function test_a_fourth_question_is_refused_and_events_still_allow_eight(): void
    {
        $values = ['name' => 'Painters', 'slug' => 'painters', 'status' => 'active', 'visibility' => 'public', 'admission' => 'approval'];
        $four = array_map(fn ($n) => ['label' => "Question {$n}", 'kind' => 'text', 'required' => false], range(1, 4));

        $this->actingAs($this->admin)->put("/admin/groups/{$this->group->id}", [...$values, 'join_questions' => $four])->assertSessionHasErrors('join_questions');
        $this->actingAs($this->admin)->put("/admin/groups/{$this->group->id}", [...$values, 'join_questions' => array_slice($four, 0, 3)])->assertSessionHasNoErrors();

        $this->assertArrayHasKey('questions', EventQuestions::rules());
        $this->assertSame('max:8', EventQuestions::rules()['questions'][3]);
        $this->assertSame('max:3', EventQuestions::questionRules('join_questions', 3)['join_questions'][3]);
    }

    public function test_approval_is_allowed_for_listed_refused_for_hidden_and_reset_when_a_group_is_hidden(): void
    {
        $values = fn (array $over = []) => ['name' => 'Painters', 'slug' => 'painters', 'status' => 'active', 'visibility' => 'listed', 'admission' => 'approval', ...$over];

        $this->actingAs($this->admin)->put("/admin/groups/{$this->group->id}", $values())->assertSessionHasNoErrors();
        $this->assertSame('approval', $this->group->fresh()->admission);

        $this->actingAs($this->admin)->put("/admin/groups/{$this->group->id}", $values(['visibility' => 'hidden']))->assertSessionHasErrors('admission');
        $this->actingAs($this->admin)->put("/admin/groups/{$this->group->id}", $values(['visibility' => 'hidden', 'admission' => 'invitation']))->assertSessionHasNoErrors();
        $this->assertSame('invitation', $this->group->fresh()->admission);

        // Moving a group that asks to Hidden resets it, and moving an open group to Listed does too.
        $this->group->update(['visibility' => 'public', 'admission' => 'approval']);
        $this->actingAs($this->admin)->put("/admin/groups/{$this->group->id}", array_diff_key($values(['visibility' => 'hidden']), ['admission' => 1]))->assertSessionHasNoErrors();
        $this->assertSame('invitation', $this->group->fresh()->admission);
        $this->group->update(['visibility' => 'public', 'admission' => 'open']);
        $this->actingAs($this->admin)->put("/admin/groups/{$this->group->id}", array_diff_key($values(['visibility' => 'listed']), ['admission' => 1]))->assertSessionHasNoErrors();
        $this->assertSame('invitation', $this->group->fresh()->admission);
    }

    public function test_a_leader_without_the_permission_cannot_set_approval_but_can_write_the_questions(): void
    {
        $this->group->update(['admission' => 'invitation']);

        $this->actingAs($this->owner)->put('/groups/painters/settings', ['admission' => 'approval'])->assertSessionHasErrors('admission');
        $this->assertSame('invitation', $this->group->fresh()->admission);

        $this->group->update(['admission' => 'approval']);
        $this->actingAs($this->owner)->put('/groups/painters/settings', [
            'admission' => 'approval',
            'join_questions' => [['label' => 'Where are you from?', 'kind' => 'text', 'required' => true]],
        ])->assertSessionHasNoErrors();
        $this->assertSame('Where are you from?', $this->group->fresh()->join_questions[0]['label']);

        $this->owner->givePermissionTo(Permission::findOrCreate(GroupRules::SET_ACCESS, 'web'));
        $this->group->update(['admission' => 'invitation']);
        $this->actingAs($this->owner->fresh())->put('/groups/painters/settings', ['admission' => 'approval'])->assertSessionHasNoErrors();
        $this->assertSame('approval', $this->group->fresh()->admission);
    }

    public function test_who_may_decide_on_requests(): void
    {
        $moderator = $this->person('Mo Moderator', 'moderator');
        $coOrganizer = $this->person('Cora', 'co_organizer');
        $member = $this->person('Mem', 'member');
        $outsider = $this->person('Outsider');
        $group = $this->group->fresh();

        $this->assertTrue(GroupRules::for($group, $this->owner)->decidesJoins());
        $this->assertTrue(GroupRules::for($group, $coOrganizer)->decidesJoins());
        $this->assertTrue(GroupRules::for($group, $moderator)->decidesJoins());
        $this->assertTrue(GroupRules::for($group, $this->admin)->decidesJoins());
        $this->assertFalse(GroupRules::for($group, $member)->decidesJoins());
        $this->assertFalse(GroupRules::for($group, $outsider)->decidesJoins());
    }
}
