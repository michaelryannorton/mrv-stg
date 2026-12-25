<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\GroupAppeal;
use App\Models\GroupFile;
use App\Models\GroupGuide;
use App\Models\GroupPhoto;
use App\Models\ModerationLog;
use App\Models\Report;
use App\Models\User;
use App\Support\Account\AccountRemoval;
use App\Support\Groups\Appeals;
use App\Support\Groups\GroupFiles;
use App\Support\Groups\Invitations;
use App\Support\Groups\Photos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Photos, files and guides: who may add them, who is sent them, and what becomes of them. */
class GroupLibraryTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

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
    }

    private function person(?string $role = null, string $account = 'resident'): User
    {
        $user = User::factory()->create()->assignRole($account);
        Invitations::recordTerms($user);
        if ($role !== null) {
            $this->group->appoint($user, $role);
        }

        return $user;
    }

    private function add(User $by, array $extra = [])
    {
        return $this->actingAs($by)->post('/groups/walkers/photos', [
            'no_ai' => true, 'picture' => UploadedFile::fake()->image('walk.jpg', 1200, 800),
            'caption' => 'At the river',
            'consent' => true,
            ...$extra,
        ]);
    }

    private function event(array $settings = []): Event
    {
        $event = Event::create([
            'uuid' => (string) Str::uuid(), 'community_group_id' => $this->group->id, 'title' => 'Walk', 'slug' => 'walk',
            'start_at' => now()->addWeek(), 'status' => 'scheduled', 'group_audience' => 'group',
        ]);
        if ($settings !== []) {
            $event->settings()->create($settings);
        }

        return $event;
    }

    private function image(GroupPhoto $photo, string $size = 'small'): string
    {
        return "/groups/walkers/photos/{$photo->uuid}/{$size}";
    }

    public function test_a_photo_is_redrawn_stored_privately_and_sent_to_members_only(): void
    {
        [$member, $other] = [$this->person('member'), $this->person('member')];
        $this->add($member)->assertSessionHas('success');
        $photo = GroupPhoto::sole();

        Storage::disk('local')->assertExists(Photos::path($this->group->id, $photo->key, 'small'));
        Storage::disk('local')->assertExists(Photos::path($this->group->id, $photo->key, 'large'));
        $this->actingAs($other)->get($this->image($photo, 'large'))->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->actingAs($other)->get('/groups/walkers/photos')->assertInertia(fn ($page) => $page
            ->component('groups/photos')->has('photos', 1)->where('photos.0.small', $this->image($photo))->where('photos.0.canReport', true));
        $this->actingAs($this->person())->get($this->image($photo))->assertNotFound();
        auth()->logout();
        $this->get($this->image($photo))->assertRedirect();
    }

    public function test_the_sites_upload_settings_cover_what_the_app_allows(): void
    {
        preg_match_all('/php_value (\w+) (\S+)/', (string) file_get_contents(public_path('.htaccess')), $found);
        $settings = array_combine($found[1], $found[2]);
        $upload = ini_parse_quantity($settings['upload_max_filesize']);

        $this->assertGreaterThanOrEqual(Photos::MAX_KILOBYTES * 1024, $upload);
        $this->assertGreaterThanOrEqual(GroupFiles::MAX_KILOBYTES * 1024, $upload);
        // The rest of the form needs room too.
        $this->assertGreaterThan($upload, ini_parse_quantity($settings['post_max_size']));
        // The forms are told what this server takes, never more than the app allows.
        $member = $this->person('member');
        $this->actingAs($member)->get('/groups/walkers/photos')->assertInertia(fn ($page) => $page->where('maxBytes', Photos::maxBytes()));
        $this->actingAs($member)->get('/groups/walkers/files')->assertInertia(fn ($page) => $page->where('maxBytes', GroupFiles::maxBytes()));
        $this->assertLessThanOrEqual(Photos::MAX_KILOBYTES * 1024, Photos::maxBytes());
    }

    public function test_consent_and_a_picture_are_needed(): void
    {
        $member = $this->person('member');

        $this->add($member, ['consent' => false])->assertSessionHasErrors('consent');
        $this->add($member, ['no_ai' => true, 'picture' => UploadedFile::fake()->create('notes.jpg', 5, 'text/plain')])->assertSessionHasErrors('picture');
        $this->add($this->person())->assertNotFound();
        $this->assertDatabaseCount('group_photos', 0);
    }

    public function test_an_events_photos_follow_who_may_see_the_event(): void
    {
        [$owner, $member] = [$this->person('owner'), $this->person('member')];
        $event = $this->event(['invite_only' => true]);
        $this->add($owner, ['event' => $event->uuid]);
        $photo = GroupPhoto::sole();

        $this->actingAs($member)->get($this->image($photo))->assertNotFound();
        $this->actingAs($member)->get('/groups/walkers/photos')->assertInertia(fn ($page) => $page->has('photos', 0));
        $this->add($member, ['event' => $event->uuid])->assertNotFound();
        $this->actingAs($owner)->get('/groups/walkers/photos')->assertInertia(fn ($page) => $page->where('photos.0.event.title', 'Walk'));
        $this->actingAs($owner)->get("/groups/walkers/events/{$event->uuid}")->assertInertia(fn ($page) => $page->has('album.photos', 1));
    }

    public function test_approval_holds_a_photo_and_moderation_settles_it(): void
    {
        $this->group->update(['post_approval' => 'all']);
        [$writer, $other, $moderator] = [$this->person('member'), $this->person('member'), $this->person('moderator')];
        $this->add($writer);
        $photo = GroupPhoto::sole();

        $this->assertSame('approval', $photo->held_reason);
        $this->actingAs($other)->get($this->image($photo))->assertNotFound();
        $this->actingAs($writer)->get($this->image($photo))->assertOk();
        $this->actingAs($moderator)->get('/groups/walkers')->assertInertia(fn ($page) => $page->where('manage.held', 1));
        $this->actingAs($moderator)->get('/groups/walkers/moderation')
            ->assertInertia(fn ($page) => $page->where('held.0.kind', 'photo')->where('held.0.picture', $this->image($photo)));
        $this->actingAs($other)->put("/groups/walkers/moderation/photos/{$photo->uuid}", ['approve' => true])->assertForbidden();
        $this->actingAs($moderator)->put("/groups/walkers/moderation/photos/{$photo->uuid}", ['approve' => true])->assertSessionHas('success');
        $this->actingAs($other)->get($this->image($photo))->assertOk();
    }

    public function test_removing_ones_own_photo_deletes_its_files(): void
    {
        $member = $this->person('member');
        $this->add($member);
        $photo = GroupPhoto::sole();

        $this->actingAs($this->person('member'))->delete("/groups/walkers/photos/{$photo->uuid}")->assertForbidden();
        $this->actingAs($member)->delete("/groups/walkers/photos/{$photo->uuid}")->assertSessionHas('success');

        $this->assertDatabaseCount('group_photos', 0);
        Storage::disk('local')->assertMissing(Photos::path($this->group->id, $photo->key, 'large'));
    }

    public function test_a_moderators_removal_is_kept_and_can_be_appealed_and_undone(): void
    {
        [$writer, $other, $moderator, $coOrganizer] = [
            $this->person('member'), $this->person('member'), $this->person('moderator'), $this->person('co_organizer'),
        ];
        $this->add($writer);
        $photo = GroupPhoto::sole();
        $this->actingAs($moderator)->delete("/groups/walkers/photos/{$photo->uuid}");

        $this->actingAs($other)->get($this->image($photo))->assertNotFound();
        $decision = ModerationLog::where('action', 'photo_removed')->sole();
        $this->actingAs($writer)->get('/groups/decisions')->assertInertia(fn ($page) => $page
            ->where('decisions.0.what', 'Your photo was removed')->where('decisions.0.picture', $this->image($photo))
            ->where('decisions.0.canAppeal', true));
        $this->actingAs($writer)->post("/groups/decisions/{$decision->id}", ['body' => 'Please'])->assertSessionHas('success');
        $this->actingAs($coOrganizer)->put('/groups/appeals/'.GroupAppeal::sole()->id, ['outcome' => 'overturned']);

        $this->actingAs($other)->get($this->image($photo))->assertOk();
    }

    public function test_a_reported_photo_stays_on_disk_and_an_administrator_removes_it(): void
    {
        [$writer, $pictured] = [$this->person('member'), $this->person('member')];
        $admin = $this->person(account: 'administrator');
        $this->add($writer);
        $photo = GroupPhoto::sole();

        $this->actingAs($writer)->post("/groups/walkers/photos/{$photo->uuid}/report", ['category' => 'photo_of_me'])->assertForbidden();
        $this->actingAs($pictured)->post("/groups/walkers/photos/{$photo->uuid}/report", ['category' => 'photo_of_me'])->assertSessionHas('success');
        $report = Report::sole();
        $this->assertSame('photo', $report->subject_type);
        $this->actingAs($writer)->delete("/groups/walkers/photos/{$photo->uuid}");

        // The writer took it down, but the report still has it to look at.
        $this->assertNotNull($photo->refresh()->removed_at);
        Storage::disk('local')->assertExists(Photos::path($this->group->id, $photo->key, 'large'));
        $this->actingAs($admin)->get("/admin/reports/{$report->id}")->assertInertia(fn ($page) => $page
            ->where('picture', $this->image($photo, 'large'))->etc())->assertOk();
    }

    public function test_an_administrator_removes_a_reported_photo(): void
    {
        [$writer, $pictured] = [$this->person('member'), $this->person('member')];
        $admin = $this->person(account: 'administrator');
        $this->add($writer);
        $photo = GroupPhoto::sole();
        $this->actingAs($pictured)->post("/groups/walkers/photos/{$photo->uuid}/report", ['category' => 'photo_of_me']);
        $report = Report::sole();

        $this->actingAs($admin)->put("/admin/reports/{$report->id}", ['status' => 'actioned', 'action' => 'remove_post'])->assertSessionHas('success');

        $this->assertNotNull($photo->refresh()->removed_at);
        $this->actingAs($pictured)->get($this->image($photo))->assertNotFound();
    }

    public function test_deleting_an_account_removes_its_photos(): void
    {
        $member = $this->person('member');
        $this->add($member);
        $photo = GroupPhoto::sole();

        app(AccountRemoval::class)->remove($member);

        $this->assertDatabaseCount('group_photos', 0);
        Storage::disk('local')->assertMissing(Photos::path($this->group->id, $photo->key, 'small'));
    }

    public function test_leaders_add_files_and_members_download_them(): void
    {
        [$moderator, $member] = [$this->person('moderator'), $this->person('member')];
        $pdf = fn (string $name = 'Release form.pdf') => ['file' => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n")];

        $this->actingAs($member)->post('/groups/walkers/files', $pdf())->assertForbidden();
        $this->actingAs($moderator)->post('/groups/walkers/files', ['file' => UploadedFile::fake()->create('run.php', 2, 'text/x-php')])
            ->assertSessionHasErrors('file');
        $this->actingAs($moderator)->post('/groups/walkers/files', ['file' => UploadedFile::fake()->create('page.html', 2, 'text/html')])
            ->assertSessionHasErrors('file');
        $this->actingAs($moderator)->post('/groups/walkers/files', $pdf())->assertSessionHas('success');
        $file = GroupFile::sole();

        $this->actingAs($member)->get("/groups/walkers/files/{$file->uuid}")->assertOk()
            ->assertDownload('Release form.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($this->person())->get("/groups/walkers/files/{$file->uuid}")->assertNotFound();
        $this->actingAs($member)->delete("/groups/walkers/files/{$file->uuid}")->assertForbidden();
        $this->actingAs($moderator)->delete("/groups/walkers/files/{$file->uuid}")->assertSessionHas('success');
        $this->assertDatabaseCount('group_files', 0);
        $this->assertSame([], Storage::disk('local')->allFiles("groups/{$this->group->id}/files"));
    }

    /** A real file on disk, so that its kind is read from its contents and not from its name. */
    private function plainFile(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'txt');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    /** @param array<string, string> $parts */
    private function zipFile(string $name, array $parts): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::OVERWRITE);
        foreach ($parts as $part => $content) {
            $zip->addFromString($part, $content);
        }
        $zip->close();

        return new UploadedFile($path, $name, null, null, true);
    }

    public function test_a_file_must_be_what_its_ending_says_and_hold_no_macro(): void
    {
        $moderator = $this->person('moderator');
        $upload = fn (UploadedFile $file) => $this->actingAs($moderator)->post('/groups/walkers/files', ['file' => $file]);

        // A zip renamed to .pdf, plain text renamed to .docx, and a program renamed to .txt are refused.
        $upload($this->zipFile('plan.pdf', ['a.txt' => 'x']))->assertSessionHasErrors('file');
        $upload($this->plainFile('plan.docx', 'just words'))->assertSessionHasErrors('file');
        $upload($this->plainFile('notes.txt', "MZ\x90\x00\x03\x00\x00\x00\x04\x00\x00\x00\xff\xff\x00\x00"))->assertSessionHasErrors('file');
        // A document that holds a macro project is refused; one without is taken.
        $upload($this->zipFile('plan.docx', ['[Content_Types].xml' => '<Types/>', 'word/vbaProject.bin' => 'x']))->assertSessionHasErrors('file');
        $this->assertDatabaseCount('group_files', 0);

        $upload($this->zipFile('plan.docx', ['[Content_Types].xml' => '<Types/>', 'word/document.xml' => '<w/>']))->assertSessionHas('success');
        $upload($this->plainFile('list.txt', "milk\neggs\n"))->assertSessionHas('success');
        $this->assertDatabaseCount('group_files', 2);
    }

    public function test_guides_are_written_by_those_who_run_the_group_and_read_by_members(): void
    {
        [$owner, $moderator, $member] = [$this->person('owner'), $this->person('moderator'), $this->person('member')];
        $data = ['title' => 'First walk', 'body' => "## Bring\n\n- water <script>alert(1)</script>"];

        $this->actingAs($moderator)->post('/groups/walkers/guides', $data)->assertForbidden();
        $this->actingAs($owner)->post('/groups/walkers/guides', $data)->assertSessionHas('success');
        $guide = GroupGuide::sole();

        $response = $this->actingAs($member)->get("/groups/walkers/guides/{$guide->uuid}")->assertOk();
        $this->assertStringNotContainsString('<script>alert', $response->getContent());
        $this->actingAs($member)->get('/groups/walkers/guides')->assertInertia(fn ($page) => $page->has('guides', 1)->where('canWrite', false));
        $this->actingAs($member)->put("/groups/walkers/guides/{$guide->uuid}", $data)->assertForbidden();
        $this->actingAs($this->person())->get("/groups/walkers/guides/{$guide->uuid}")->assertNotFound();
        $this->actingAs($owner)->delete("/groups/walkers/guides/{$guide->uuid}")->assertSessionHas('success');
        $this->assertDatabaseCount('group_guides', 0);
    }

    public function test_uploads_are_limited_to_thirty_a_minute_for_one_person(): void
    {
        $member = $this->person('member');

        foreach (range(1, 30) as $number) {
            $this->add($member)->assertSessionHasNoErrors();
        }

        $this->add($member)->assertStatus(429);
    }

    public function test_only_an_administrator_sees_removed_photos_and_deletes_their_pictures(): void
    {
        [$writer, $moderator, $owner] = [$this->person('member'), $this->person('moderator'), $this->person('owner')];
        $admin = $this->person(account: 'administrator');
        $this->add($writer, ['caption' => 'Gone']);
        $this->add($writer, ['caption' => 'Kept']);
        [$gone, $kept] = [GroupPhoto::where('caption', 'Gone')->sole(), GroupPhoto::where('caption', 'Kept')->sole()];
        $this->actingAs($moderator)->delete("/groups/walkers/photos/{$gone->uuid}");

        // The screen and the picture are for administrators, not the author, the owner or the moderator who removed it.
        foreach ([$writer, $owner, $moderator] as $other) {
            $this->actingAs($other)->get('/admin/photos')->assertRedirect();
            $this->actingAs($other)->get("/admin/photos/{$gone->uuid}/small")->assertRedirect();
            $this->actingAs($other)->post('/admin/photos/delete', ['photos' => [$gone->uuid]])->assertForbidden();
        }
        $this->actingAs($admin)->get('/admin/photos')->assertOk()->assertInertia(fn ($page) => $page
            ->component('admin/photos/index')->has('photos', 1)->where('photos.0.caption', 'Gone')->where('photos.0.removedBy', $moderator->name)
            ->where('photos.0.underReview', false)->where('total', 1));
        $this->actingAs($admin)->get("/admin/photos/{$gone->uuid}/small")->assertOk();
        // A photo still on show is not here, and its picture is not served here.
        $this->actingAs($admin)->get("/admin/photos/{$kept->uuid}/small")->assertNotFound();
        $this->actingAs($admin)->post('/admin/photos/delete', ['photos' => [$kept->uuid]])->assertSessionHasNoErrors();
        Storage::disk('local')->assertExists(Photos::path($this->group->id, $kept->key, 'large'));

        $this->actingAs($admin)->post('/admin/photos/delete', ['photos' => [$gone->uuid]])->assertSessionHas('success');

        $gone->refresh();
        $this->assertNotNull($gone->erased_at);
        $this->assertNull($gone->caption);
        $this->assertNotNull($gone->removed_at);
        Storage::disk('local')->assertMissing(Photos::path($this->group->id, $gone->key, 'large'));
        Storage::disk('local')->assertMissing(Photos::path($this->group->id, $gone->key, 'small'));
        $this->assertSame(1, ModerationLog::where(['action' => 'photo_erased', 'group_photo_id' => $gone->id, 'actor_id' => $admin->id])->count());
        $this->assertSame(1, ModerationLog::where('action', 'photo_removed')->where('group_photo_id', $gone->id)->count());
        $this->actingAs($admin)->get('/admin/photos')->assertInertia(fn ($page) => $page->has('photos', 0));
        $this->actingAs($admin)->get("/admin/photos/{$gone->uuid}/small")->assertNotFound();
    }

    public function test_a_photo_with_an_open_appeal_or_report_is_deleted_only_after_a_second_confirmation_and_cannot_then_be_appealed(): void
    {
        [$writer, $moderator, $pictured] = [$this->person('member'), $this->person('moderator'), $this->person('member')];
        $admin = $this->person(account: 'administrator');
        $this->add($writer);
        $photo = GroupPhoto::sole();
        $this->actingAs($pictured)->post("/groups/walkers/photos/{$photo->uuid}/report", ['category' => 'photo_of_me']);
        $this->actingAs($moderator)->delete("/groups/walkers/photos/{$photo->uuid}");
        $decision = ModerationLog::where('action', 'photo_removed')->sole();
        $this->actingAs($writer)->post("/groups/decisions/{$decision->id}", ['body' => 'Please'])->assertSessionHas('success');

        $this->actingAs($admin)->get('/admin/photos')->assertInertia(fn ($page) => $page->where('photos.0.underReview', true));
        $this->actingAs($admin)->post('/admin/photos/delete', ['photos' => [$photo->uuid]])->assertSessionHas('error');
        $this->assertNull($photo->refresh()->erased_at);
        Storage::disk('local')->assertExists(Photos::path($this->group->id, $photo->key, 'large'));

        $this->actingAs($admin)->post('/admin/photos/delete', ['photos' => [$photo->uuid], 'confirm_open' => true])->assertSessionHas('success');
        $this->assertNotNull($photo->refresh()->erased_at);
        Storage::disk('local')->assertMissing(Photos::path($this->group->id, $photo->key, 'large'));

        // Nothing shows a picture any more, and the decision can no longer be appealed on its own.
        $this->actingAs($admin)->get('/admin/reports/'.Report::sole()->id)->assertOk()->assertInertia(fn ($page) => $page->where('picture', null)->etc());
        $this->actingAs($writer)->get('/groups/decisions')->assertInertia(fn ($page) => $page->where('decisions.0.picture', null));
        $this->assertFalse(Appeals::mayAppeal($decision->fresh(), $writer));
    }
}
