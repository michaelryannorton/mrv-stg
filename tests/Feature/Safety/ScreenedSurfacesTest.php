<?php

namespace Tests\Feature\Safety;

use App\Models\CommunityGroup;
use App\Models\ContentHold;
use App\Models\Event;
use App\Models\EventFeedback;
use App\Models\GroupApplication;
use App\Models\GroupNotice;
use App\Models\GroupPhoto;
use App\Models\GroupQuestion;
use App\Models\SafetyLog;
use App\Models\User;
use App\Models\UserProfile;
use App\Notifications\GroupQuestionReceived;
use App\Support\Account\AccountRemoval;
use App\Support\Account\PersonalData;
use App\Support\Groups\Applications;
use App\Support\Groups\Feedback;
use App\Support\Groups\Invitations;
use App\Support\Groups\Photos;
use App\Support\Groups\Questions;
use App\Support\Safety\ContentHolds;
use App\Support\Safety\SafetySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Photo captions, questions to organizers, event feedback, requests to join and the two introductions are held like topics. */
class ScreenedSurfacesTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    private User $admin;

    private User $newcomer;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        Notification::fake();
        Storage::fake('local');
        foreach (['resident', 'administrator'] as $role) {
            Role::findOrCreate($role);
        }
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        $this->owner = $this->person('owner', 60);
        $this->admin = User::factory()->create()->assignRole('administrator');
        $this->newcomer = $this->person(null);
    }

    private function person(?string $role = 'member', int $ageDays = 0): User
    {
        $user = User::factory()->create(['created_at' => now()->subDays($ageDays)])->assignRole('resident');
        Invitations::recordTerms($user);
        if ($role !== null) {
            $this->group->appoint($user, $role);
        }

        return $user;
    }

    private function holdOf(string $kind): ContentHold
    {
        return ContentHold::where('kind', $kind)->firstOrFail();
    }

    public function test_a_question_with_a_phone_number_is_not_mailed_or_shown_until_approved(): void
    {
        $this->actingAs($this->newcomer);
        $question = Questions::ask($this->group, $this->newcomer, 'Call me on 760-555-0142 about the walk');

        $this->assertNotNull($question);
        $this->assertCount(1, Questions::mine($this->group, $this->newcomer), 'its writer still sees it');
        Notification::assertNotSentTo($this->owner, GroupQuestionReceived::class);
        $this->actingAs($this->owner);
        $this->assertSame(0, Questions::waiting($this->group, $this->owner));
        $this->assertSame(0, GroupQuestion::count());
        $this->assertSame(['phone'], $this->holdOf('question')->rules);

        $this->actingAs($this->admin);
        ContentHolds::approve($this->holdOf('question'), $this->admin);

        Notification::assertSentTo($this->owner, GroupQuestionReceived::class);
        $this->actingAs($this->owner);
        $this->assertSame(1, Questions::waiting($this->group, $this->owner));
    }

    public function test_an_ordinary_question_goes_straight_to_the_organizers(): void
    {
        $this->actingAs($this->newcomer);
        Questions::ask($this->group, $this->newcomer, 'Are dogs welcome?');

        Notification::assertSentTo($this->owner, GroupQuestionReceived::class);
        $this->assertSame(0, ContentHold::count());
    }

    public function test_a_photo_with_a_web_address_in_its_caption_is_shown_to_its_author_only_until_approved(): void
    {
        $member = $this->person('member', 60);
        $this->newcomer = $this->person('member');
        $this->actingAs($this->newcomer)->post('/groups/walkers/photos', [
            'no_ai' => true, 'picture' => UploadedFile::fake()->image('walk.jpg', 1200, 800), 'caption' => 'Photos at www.example.com/walk', 'consent' => true,
        ])->assertSessionHas('success', __('groups.done.photo_added'));

        $this->assertSame(1, GroupPhoto::count(), 'the author sees it');
        $this->actingAs($member);
        $this->assertSame(0, GroupPhoto::count());
        $this->actingAs($this->owner);
        $this->assertSame(0, GroupPhoto::count());
        $photo = GroupPhoto::withoutGlobalScopes()->firstOrFail();
        $this->actingAs($member)->get("/groups/walkers/photos/{$photo->uuid}/small")->assertNotFound();

        $this->actingAs($this->admin);
        ContentHolds::approve($this->holdOf('photo'), $this->admin);
        $this->actingAs($member);
        $this->assertSame(1, GroupPhoto::count());
        $this->assertNull($photo->fresh()->screened_at);
    }

    public function test_feedback_with_an_email_address_is_hidden_from_the_hosts_and_a_clean_edit_releases_it(): void
    {
        $event = Event::create([
            'uuid' => (string) Str::uuid(), 'community_group_id' => $this->group->id, 'title' => 'Walk', 'slug' => 'walk',
            'start_at' => now()->subDays(2), 'status' => 'scheduled', 'group_audience' => 'group',
        ]);
        $member = $this->person('member');
        $this->actingAs($member);
        Feedback::give($event, $member, 5, 'Great, write to me at sam@example.com', false);

        $this->assertSame(1, EventFeedback::count(), 'its writer sees it');
        $this->actingAs($this->owner);
        $this->assertSame(0, EventFeedback::count());
        $this->assertContains('email', $this->holdOf('feedback')->rules);

        $this->actingAs($member);
        Feedback::give($event, $member, 5, 'Great walk', false);
        $this->actingAs($this->owner);
        $this->assertSame(1, EventFeedback::count(), 'released when its writer changed it');
        $this->assertSame(ContentHold::REPLACED, $this->holdOf('feedback')->status);
        $this->assertSame(0, ContentHolds::queue()->where('status', ContentHold::PENDING)->count());

        $this->actingAs($member);
        Feedback::give($event, $member, 5, 'Great walk. Call 760 555 0142', false);
        $this->actingAs($this->owner);
        $this->assertSame(0, EventFeedback::count(), 'held again when changed again');
        $this->assertSame(ContentHold::PENDING, $this->holdOf('feedback')->status);
    }

    public function test_a_request_to_join_with_contact_details_is_not_shown_or_announced_to_the_leaders_until_approved(): void
    {
        $this->group->update(['admission' => 'approval']);
        $this->actingAs($this->newcomer)->post('/groups/walkers/apply', ['rules_agreed' => true, 'note' => 'I am Sam. My email is sam@example.com'])->assertSessionHasNoErrors();

        $this->assertSame(1, GroupApplication::count(), 'its writer sees it');
        $this->assertNotNull(Applications::pending($this->group, $this->newcomer));
        $this->actingAs($this->owner);
        $this->assertSame(0, Applications::waiting($this->group));
        $this->assertSame(0, GroupNotice::where('kind', 'application_received')->count());

        $this->actingAs($this->admin);
        ContentHolds::approve($this->holdOf('request'), $this->admin);

        $this->actingAs($this->owner);
        $this->assertSame(1, Applications::waiting($this->group));
        $this->assertSame(1, GroupNotice::where('kind', 'application_received')->count());
    }

    public function test_a_waiting_request_changed_to_clean_text_reaches_the_leaders_then(): void
    {
        $this->group->update(['admission' => 'approval']);
        $this->actingAs($this->newcomer)->post('/groups/walkers/apply', ['rules_agreed' => true, 'note' => 'sam@example.com'])->assertSessionHasNoErrors();
        $this->actingAs($this->newcomer)->put('/groups/walkers/apply', ['rules_agreed' => true, 'note' => 'I like walking'])->assertSessionHasNoErrors();

        $this->actingAs($this->owner);
        $this->assertSame(1, Applications::waiting($this->group));
        $this->assertSame(1, GroupNotice::where('kind', 'application_received')->count());
        $this->assertSame(ContentHold::REPLACED, $this->holdOf('request')->status);
    }

    public function test_a_new_accounts_introduction_waits_and_its_writer_is_shown_the_new_text(): void
    {
        $profile = UserProfile::create(['user_id' => $this->newcomer->id, 'bio' => 'I walk early.']);

        $this->actingAs($this->newcomer)->post('/settings/about', ['bio' => 'Text me on 760-555-0142', 'no_ai' => true])->assertSessionHasNoErrors();
        $this->assertSame('I walk early.', $profile->fresh()->bio, 'what others see has not changed');
        $this->actingAs($this->newcomer)->get('/settings/profile')->assertInertia(fn ($page) => $page->where('profile.bio', 'Text me on 760-555-0142'));

        // Sent again as it was shown: still waiting.
        $this->actingAs($this->newcomer)->post('/settings/about', ['bio' => 'Text me on 760-555-0142', 'no_ai' => true]);
        $this->assertSame(1, ContentHold::where('kind', 'bio')->count());
        $this->assertSame(ContentHold::PENDING, $this->holdOf('bio')->status);

        $this->actingAs($this->admin);
        ContentHolds::approve($this->holdOf('bio'), $this->admin);
        $this->assertSame('Text me on 760-555-0142', $profile->fresh()->bio);
    }

    public function test_a_persons_data_file_holds_the_introductions_they_are_shown_even_while_they_wait(): void
    {
        $this->group->appoint($this->newcomer, 'member');
        UserProfile::create(['user_id' => $this->newcomer->id, 'bio' => 'I walk early.']);
        $this->actingAs($this->newcomer)->post('/settings/about', ['bio' => 'Text me on 760-555-0142', 'no_ai' => true]);
        $this->actingAs($this->newcomer)->put('/groups/walkers/profile', ['introduction' => 'Email me at sam@example.com', 'nickname' => 'Sam']);

        $file = PersonalData::for($this->newcomer);

        $this->assertSame('Text me on 760-555-0142', $file['profile'][0]['bio']);
        $this->assertSame('Email me at sam@example.com', $file['group_memberships'][0]['introduction']);
    }

    public function test_a_clean_introduction_replaces_a_waiting_one(): void
    {
        $this->actingAs($this->newcomer)->post('/settings/about', ['bio' => 'Text me on 760-555-0142', 'no_ai' => true]);
        $this->actingAs($this->newcomer)->post('/settings/about', ['bio' => 'I walk early.', 'no_ai' => true]);

        $this->assertSame('I walk early.', UserProfile::where('user_id', $this->newcomer->id)->value('bio'));
        $this->assertSame(ContentHold::REPLACED, $this->holdOf('bio')->status);
        $this->assertNull(ContentHolds::pendingText('bio', $this->newcomer->id));
        $this->actingAs($this->admin);
        ContentHolds::approve($this->holdOf('bio'), $this->admin);
        $this->assertSame('I walk early.', UserProfile::where('user_id', $this->newcomer->id)->value('bio'), 'a replaced item cannot be approved over the newer text');
    }

    public function test_an_introduction_in_a_group_waits_and_its_writer_is_shown_the_new_text(): void
    {
        $member = $this->person('member');
        $membership = $this->group->membershipFor($member);
        $membership->update(['introduction' => 'Hello']);

        $this->actingAs($member)->put('/groups/walkers/profile', ['introduction' => 'Visit example.org', 'nickname' => 'Sam'])->assertSessionHasNoErrors();
        $this->assertSame('Hello', $membership->fresh()->introduction);
        $this->assertSame('Sam', $membership->fresh()->nickname, 'the other fields are saved');
        $this->actingAs($member)->get('/groups/walkers/profile')->assertInertia(fn ($page) => $page->where('values.introduction', 'Visit example.org'));

        $this->actingAs($this->admin);
        ContentHolds::approve($this->holdOf('intro'), $this->admin);
        $this->assertSame('Visit example.org', $membership->fresh()->introduction);
    }

    public function test_an_established_account_and_a_switched_off_kind_are_not_held(): void
    {
        $this->actingAs($this->owner);
        $this->assertNull(ContentHolds::screen($this->owner, 'sam@example.com', 'question'));

        $contact = SafetySettings::get('contact');
        $contact['surfaces']['question'] = false;
        SafetySettings::saveContact($contact, $this->admin);
        $this->assertNull(ContentHolds::screen($this->newcomer, 'sam@example.com', 'question'));
        $this->assertContains('email', ContentHolds::screen($this->newcomer, 'sam@example.com', 'feedback'));
    }

    public function test_the_queue_names_each_kind_and_the_settings_screen_can_switch_a_kind_off(): void
    {
        $this->actingAs($this->newcomer);
        Questions::ask($this->group, $this->newcomer, 'Call 760-555-0142');
        $this->actingAs($this->admin)->get('/admin/safety/queue')->assertInertia(fn ($page) => $page
            ->where('holds.0.kind', 'question')->where('holds.0.kindLabel', 'A question to the organizers')->where('holds.0.group', 'Walkers'));

        $contact = SafetySettings::get('contact');
        $payload = [
            'new_account_hours' => 24, 'new_account_posts' => 3, 'allowed_hosts' => '', 'rules' => $contact['rules'],
            'surfaces' => ['question' => false, 'photo' => true],
        ];
        $this->actingAs($this->admin)->put('/admin/safety/settings/contact', $payload)->assertSessionHasNoErrors();
        $this->assertFalse(SafetySettings::get('contact.surfaces.question'));
        $this->assertTrue(SafetySettings::get('contact.surfaces.photo'), 'a kind that was sent as on stays on');
        $this->assertTrue(SafetySettings::get('contact.surfaces.topic'), 'a kind that was not sent keeps its value');
        $this->actingAs($this->admin)->get('/admin/safety/settings')->assertInertia(fn ($page) => $page
            ->where('contact.surfaces', fn ($rows) => collect($rows)->firstWhere('key', 'question')['on'] === false));
        $this->assertSame(1, SafetyLog::where('action', 'setting_changed')->count());
    }

    public function test_removing_an_account_also_erases_its_held_photo(): void
    {
        $this->newcomer = $this->person('member');
        $this->actingAs($this->newcomer)->post('/groups/walkers/photos', [
            'no_ai' => true, 'picture' => UploadedFile::fake()->image('walk.jpg', 1200, 800), 'caption' => 'sam@example.com', 'consent' => true,
        ]);
        $photo = GroupPhoto::withoutGlobalScopes()->firstOrFail();
        $path = Photos::path($this->group->id, $photo->key, 'small');
        Storage::disk('local')->assertExists($path);

        $this->actingAs($this->admin);
        app(AccountRemoval::class)->remove($this->newcomer);

        Storage::disk('local')->assertMissing($path);
        $this->assertSame(0, GroupPhoto::withoutGlobalScopes()->count());
        $this->assertSame(0, ContentHold::count());
    }
}
