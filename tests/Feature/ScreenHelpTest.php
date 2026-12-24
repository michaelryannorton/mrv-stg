<?php

namespace Tests\Feature;

use App\Models\CommunityGroup;
use App\Models\User;
use App\Support\Groups\Invitations;
use App\Support\Manual;
use App\Support\ScreenHelp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ScreenHelpTest extends TestCase
{
    use RefreshDatabase;

    /** The starts of the addresses that signed-in screens live under. */
    private const SIGNED_IN = ['dashboard', 'admin', 'content', 'manage', 'curate', 'my-artist-page', 'my-markets', 'my-organization', 'settings', 'groups'];

    /** Routes under them that have no help link, and why: not a screen in the signed-in layout. */
    private const NONE = [
        'groups.index', 'groups.help', 'groups.accept', 'groups.concern.create', // the public layout, or help itself
        'content.media.list', 'content.pages.preview', 'profile.data', // data, or a page as a visitor sees it
        'groups.public-calendar', 'groups.events.public-calendar', 'groups.events.calendar', 'groups.events.join', // files and redirects
        'collections.export', // a download, not a screen
        'groups.events.export', 'groups.members.export', 'groups.files.download', 'groups.photos.image', 'groups.public-photo',
        'groups.events.flyer', 'groups.events.sheet', // pages to print
        'holiday.manage.index', 'holiday.manage.edit', // hidden until 2027-09-01 (held/holiday-lights/README.md); its manual text was removed with it
    ];

    private function userWith(string $role): User
    {
        $user = User::factory()->create()->assignRole($role);
        Invitations::recordTerms($user);

        return $user;
    }

    private function group(): CommunityGroup
    {
        return CommunityGroup::create(['name' => 'Test group', 'slug' => 'test-group', 'status' => 'active']);
    }

    private function join(CommunityGroup $group, User $user, string $role): User
    {
        $group->memberships()->create(['user_id' => $user->id, 'role' => $role, 'status' => 'active', 'joined_at' => now()]);

        return $user;
    }

    private function assertHelp(User $user, string $address, ?string $help): void
    {
        $this->actingAs($user)->get($address)->assertOk()->assertInertia(fn (Assert $page) => $page->where('screen_help', $help));
    }

    public function test_every_signed_in_screen_has_help_or_is_listed_as_having_none(): void
    {
        $missing = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = $route->getName();
            if (! $name || ! in_array('GET', $route->methods(), true) || ! in_array(explode('/', $route->uri())[0], self::SIGNED_IN, true)) {
                continue;
            }
            $mapped = collect(array_keys(ScreenHelp::SCREENS))->contains(fn (string $pattern) => Str::is($pattern, $name));
            if (! $mapped && ! in_array($name, self::NONE, true)) {
                $missing[] = $name;
            }
        }

        $this->assertSame([], $missing);
    }

    public function test_every_section_named_is_in_the_manual(): void
    {
        $all = (new Manual)->sectionIdsFor($this->userWith('administrator'));

        foreach (ScreenHelp::SCREENS as $route => $sections) {
            foreach ($sections as $section) {
                $this->assertContains($section, $all, "{$route} names {$section}");
            }
        }
    }

    public function test_the_heading_only_reading_matches_the_rendered_parts(): void
    {
        config(['groups.enabled' => true]);
        $viewers = [null, ...array_map(fn (string $role) => $this->userWith($role), ['artist', 'curator', 'editor', 'administrator', 'resident'])];

        foreach ($viewers as $viewer) {
            $rendered = array_column(array_merge(...array_column((new Manual)->partsFor($viewer), 'sections')), 'id');
            $read = (new Manual)->sectionIdsFor($viewer);
            sort($rendered);
            sort($read);
            $this->assertSame($rendered, $read);
        }
    }

    public function test_staff_screens_link_to_their_section(): void
    {
        config(['app.invite_only' => true]);

        $admin = $this->userWith('administrator');
        $this->assertHelp($admin, '/dashboard', '/manual#help-account');
        $this->assertHelp($admin, '/admin/users', '/manual#help-admin-accounts');
        $this->assertHelp($admin, '/admin/reports', '/manual#help-admin-groups');
        $this->assertHelp($admin, '/content/menu', '/manual#help-editor-menu');

        $editor = $this->userWith('editor');
        $this->assertHelp($editor, '/content/pages', '/manual#help-editor-pages');
        $this->assertHelp($editor, '/manage/markets', '/manual#help-editor-markets');
        $this->assertHelp($this->userWith('curator'), '/curate', '/manual#help-curator-channels');
    }

    public function test_an_account_limited_to_groups_is_linked_to_the_groups_help_page(): void
    {
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        $group = $this->group();
        $member = $this->join($group, $this->userWith('resident'), 'member');

        $this->assertHelp($member, '/settings/profile', '/groups/help#help-groups-account');
        $this->assertHelp($member, '/groups/test-group', '/groups/help#help-groups-pages');
        $this->assertHelp($member, '/groups/test-group/topics', '/groups/help#help-groups-conversations');
    }

    public function test_leaders_help_is_offered_for_the_group_they_lead_and_no_other(): void
    {
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        $group = $this->group();
        $leader = $this->join($group, $this->userWith('resident'), 'co_organizer');
        $other = CommunityGroup::create(['name' => 'Other group', 'slug' => 'other-group', 'status' => 'active']);
        $this->join($other, $leader, 'member');

        $this->assertHelp($leader, '/groups/test-group/topics', '/groups/help#help-leaders-conversations');
        $this->assertHelp($leader, '/groups/other-group/topics', '/groups/help#help-groups-conversations');
    }
}
