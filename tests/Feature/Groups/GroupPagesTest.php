<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\User;
use App\Support\Groups\Invitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GroupPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['groups.enabled' => true]);
    }

    private function person(string $role = 'resident'): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        Invitations::recordTerms($user);

        return $user;
    }

    private function group(array $attributes = []): CommunityGroup
    {
        static $n = 0;
        $n++;

        return CommunityGroup::create(['name' => "Group {$n}", 'slug' => "group-{$n}", 'status' => 'active', ...$attributes]);
    }

    public function test_a_person_sees_only_their_own_groups(): void
    {
        $resident = $this->person();
        $mine = $this->group();
        $theirs = $this->group();
        $mine->appoint($resident, 'member');

        $this->actingAs($resident)->get('/groups')->assertInertia(fn (Assert $page) => $page
            ->has('groups', 1)->where('groups.0.slug', $mine->slug)->has('others', 0));
        $this->actingAs($resident)->get("/groups/{$mine->slug}")->assertOk();
        $this->actingAs($resident)->get("/groups/{$theirs->slug}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('groups/public')->missing('members')->missing('messages')->missing('topics'));
    }

    public function test_an_administrator_sees_every_group(): void
    {
        $group = $this->group(['status' => 'draft']);
        $admin = $this->person('administrator');

        $this->actingAs($admin)->get('/groups')->assertInertia(fn (Assert $page) => $page->has('others', 1));
        $this->actingAs($admin)->get("/groups/{$group->slug}")->assertOk();
    }

    public function test_a_draft_group_is_open_to_its_leaders_only(): void
    {
        $group = $this->group(['status' => 'draft']);
        [$owner, $member] = [$this->person(), $this->person()];
        $group->appoint($owner, 'owner');
        $group->appoint($member, 'member');

        $this->actingAs($owner)->get("/groups/{$group->slug}")->assertOk();
        $this->actingAs($member)->get("/groups/{$group->slug}")->assertNotFound();
        $this->actingAs($member)->get('/groups')->assertInertia(fn (Assert $page) => $page->has('groups', 0));
    }

    public function test_the_member_list_holds_names_and_no_addresses_and_can_be_hidden(): void
    {
        $group = $this->group();
        [$owner, $member] = [$this->person(), $this->person()];
        $group->appoint($owner, 'owner');
        $group->appoint($member, 'member');

        $response = $this->actingAs($member)->get("/groups/{$group->slug}");
        $response->assertInertia(fn (Assert $page) => $page->has('members', 2)->where('members.0.role', 'Owner')->where('memberCount', 2));
        $this->assertStringNotContainsString($owner->email, json_encode($response->viewData('page')['props']['members']));

        $group->update(['show_member_list' => false]);
        $this->actingAs($member)->get("/groups/{$group->slug}")->assertInertia(fn (Assert $page) => $page->where('members', null));
        $this->actingAs($owner)->get("/groups/{$group->slug}")->assertInertia(fn (Assert $page) => $page->has('members', 2));
    }

    public function test_an_unsafe_stored_link_is_not_sent_to_the_page(): void
    {
        $group = $this->group(['links' => [['label' => 'Bad', 'url' => 'javascript:alert(1)'], ['label' => 'Site', 'url' => 'https://example.org']]]);

        $this->actingAs($this->person('administrator'))->get("/groups/{$group->slug}")
            ->assertInertia(fn (Assert $page) => $page->has('group.links', 1)->where('group.links.0.label', 'Site'));
    }

    public function test_a_removed_member_loses_the_group(): void
    {
        $group = $this->group();
        $resident = $this->person();
        $membership = $group->appoint($resident, 'member');
        $admin = $this->person('administrator');

        $this->actingAs($admin)->delete("/admin/groups/{$group->id}/members/{$membership->id}")->assertRedirect();

        $this->assertSame('removed', $membership->fresh()->status);
        $this->actingAs($resident)->get("/groups/{$group->slug}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('groups/public')->missing('members')->missing('messages')->missing('topics'));
    }

    public function test_the_admin_screens_are_for_administrators(): void
    {
        $this->actingAs($this->person('editor'))->get('/admin/groups')->assertForbidden();
        $this->actingAs($this->person('editor'))->post('/admin/groups', ['name' => 'No', 'status' => 'draft'])->assertForbidden();
        $this->assertSame(0, CommunityGroup::count());
    }

    public function test_an_administrator_creates_a_group_with_a_picture_that_is_drawn_again(): void
    {
        Storage::fake('public');

        $this->actingAs($this->person('administrator'))->post('/admin/groups', [
            'name' => 'River Walkers',
            'status' => 'active',
            'links' => [['label' => 'Site', 'url' => 'https://example.org']],
            'no_ai' => true, 'picture' => UploadedFile::fake()->image('cover.jpg', 1200, 675),
        ])->assertSessionHasNoErrors();

        $group = CommunityGroup::firstOrFail();
        $this->assertSame('river-walkers', $group->slug);
        $this->assertSame([480, 960, 1200], $group->picture_widths);
        Storage::disk('public')->assertExists("groups/{$group->picture_key}/960.webp");
    }

    public function test_a_link_that_is_not_a_web_address_and_a_reserved_name_are_refused(): void
    {
        $this->actingAs($this->person('administrator'))->post('/admin/groups', [
            'name' => 'Join', 'status' => 'active', 'links' => [['label' => 'x', 'url' => 'javascript:alert(1)']],
        ])->assertSessionHasErrors(['slug', 'links.0.url']);
    }

    public function test_appointing_a_new_owner_makes_the_old_one_a_co_organizer(): void
    {
        $group = $this->group();
        [$first, $second] = [$this->person(), $this->person()];
        $group->appoint($first, 'owner');
        $admin = $this->person('administrator');

        $this->actingAs($admin)->post("/admin/groups/{$group->id}/members", ['email' => strtoupper($second->email), 'role' => 'owner'])->assertRedirect();

        $this->assertSame('co_organizer', $group->membershipFor($first)->role);
        $this->assertSame('owner', $group->membershipFor($second)->role);
        $this->actingAs($admin)->post("/admin/groups/{$group->id}/members", ['email' => 'nobody@example.org', 'role' => 'member'])
            ->assertSessionHasErrors('email');
    }

    public function test_the_pages_are_off_with_the_switch(): void
    {
        config(['groups.enabled' => false]);
        $group = $this->group();
        $resident = $this->person();
        $group->appoint($resident, 'member');

        $this->actingAs($resident)->get("/groups/{$group->slug}")->assertNotFound();
    }

    public function test_the_seed_import_creates_each_group_once(): void
    {
        Storage::fake('public');
        $directory = storage_path('framework/testing/groups-seed');
        File::ensureDirectoryExists("{$directory}/images");
        imagejpeg(imagecreatetruecolor(600, 338), "{$directory}/images/a.jpeg");
        file_put_contents("{$directory}/groups.json", json_encode(['groups' => [[
            'name' => 'Seed Group', 'slug' => 'seed-group', 'description' => 'About us.', 'image' => 'images/a.jpeg',
            'links' => ['website' => 'https://example.org', 'x' => 'http://'],
        ]]]));
        $owner = $this->person('administrator');

        $this->artisan('groups:import-seed', ['directory' => $directory, '--owner-id' => $owner->id, '--sample-members' => true])->assertSuccessful();
        $this->artisan('groups:import-seed', ['directory' => $directory])->assertSuccessful();

        $group = CommunityGroup::firstOrFail();
        $this->assertSame(1, CommunityGroup::count());
        $this->assertSame([['label' => 'Website', 'url' => 'https://example.org']], $group->links);
        $this->assertNotNull($group->picture_key);
        $this->assertSame('owner', $group->membershipFor($owner)->role);
        $this->assertSame(3, $group->activeMemberships()->count());
        File::deleteDirectory($directory);
    }

    public function test_the_seed_import_takes_the_extra_fields_and_a_draft_status(): void
    {
        $directory = storage_path('framework/testing/groups-seed-draft');
        File::ensureDirectoryExists($directory);
        file_put_contents("{$directory}/groups.json", json_encode(['groups' => [
            ['name' => 'Draft Group', 'slug' => 'draft-group', 'status' => 'draft', 'topic' => 'Writing', 'summary' => 'A short line.', 'rules' => 'No critiques.', 'who_for' => 'All writers.', 'access_note' => 'Free WiFi.'],
            ['name' => 'Odd Status', 'slug' => 'odd-status', 'status' => 'archived'],
        ]]));

        $this->artisan('groups:import-seed', ['directory' => $directory])->assertSuccessful();

        $draft = CommunityGroup::where('slug', 'draft-group')->firstOrFail();
        $this->assertSame('draft', $draft->status);
        $this->assertSame(['A short line.', 'No critiques.', 'All writers.', 'Free WiFi.'], [$draft->summary, $draft->rules, $draft->who_for, $draft->access_note]);
        $this->assertSame('active', CommunityGroup::where('slug', 'odd-status')->firstOrFail()->status);
        File::deleteDirectory($directory);
    }

    public function test_sample_members_are_refused_on_a_server(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('groups:import-seed', ['directory' => '/nowhere', '--sample-members' => true])->assertFailed();
        $this->app['env'] = 'testing';
    }
}
