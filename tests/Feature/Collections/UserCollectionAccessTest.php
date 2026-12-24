<?php

namespace Tests\Feature\Collections;

use App\Models\ModerationLog;
use App\Models\User;
use App\Notifications\UserInvitation;
use App\Support\Collections\CollectionGrants;
use Illuminate\Support\Facades\Notification;

/** Inviting a member and giving them one collection at a time from their screen under Users. */
class UserCollectionAccessTest extends CollectionTestCase
{
    public function test_an_invitation_can_grant_a_collection_and_the_email_names_it(): void
    {
        Notification::fake();

        $this->actingAs($this->person('administrator'))->post(route('admin.users.store'), ['name' => 'Pat', 'email' => 'pat@example.test', 'roles' => [], 'collections' => ['galleries']])
            ->assertSessionHasNoErrors();

        $user = User::where('email', 'pat@example.test')->firstOrFail();
        $this->assertEqualsCanonicalizing(['resident', 'collection_editor'], $user->getRoleNames()->all());
        $this->assertTrue($user->hasPermissionTo('collection.galleries.edit'));
        $this->assertFalse($user->hasPermissionTo('collection.outdoors.edit'));
        Notification::assertSentTo($user, UserInvitation::class, fn (UserInvitation $n) => $n->collections === ['Art Galleries']
            && str_contains(implode(' ', $n->toMail($user)->introLines), 'help with Art Galleries'));
    }

    public function test_an_administrator_ticks_and_unticks_collections_and_each_change_is_logged(): void
    {
        $admin = $this->person('administrator');
        $member = $this->person('resident');

        $this->actingAs($admin)->put(route('admin.users.collections.update', $member), ['collections' => ['outdoors', 'find-help']])->assertSessionHas('success');
        $member = $member->fresh();
        $this->assertTrue($member->hasRole('collection_editor'));
        $this->assertSame(['outdoors', 'find-help'], CollectionGrants::granted($member));
        $this->assertSame(2, ModerationLog::where('action', 'permission_granted')->where('target_user_id', $member->id)->count());

        $this->actingAs($admin)->put(route('admin.users.collections.update', $member), ['collections' => ['find-help']]);
        $this->assertSame(['find-help'], CollectionGrants::granted($member->fresh()));
        $this->assertSame(1, ModerationLog::where('action', 'permission_revoked')->where('target_user_id', $member->id)->count());

        $this->actingAs($admin)->put(route('admin.users.collections.update', $member), ['collections' => []]);
        $this->assertFalse($member->fresh()->hasRole('collection_editor'));
        $this->assertTrue($member->fresh()->hasRole('resident'));
    }

    public function test_saving_roles_does_not_drop_the_collection_role_and_the_screen_shows_the_ticks(): void
    {
        $admin = $this->person('administrator');
        $member = $this->collectionEditor(['outdoors']);

        $this->actingAs($admin)->put(route('admin.users.update', $member), ['roles' => ['editor']])->assertSessionHasNoErrors();
        $this->assertTrue($member->fresh()->hasRole('collection_editor'));

        $this->actingAs($admin)->get(route('admin.users.edit', $member))->assertInertia(fn ($p) => $p->where('collections_granted', ['outdoors'])
            ->where('collection_options.outdoors', 'Outdoors')->has('collection_options', 7));
    }

    public function test_only_an_administrator_may_change_collection_access_and_never_an_administrators_own(): void
    {
        $member = $this->person('resident');
        $target = $this->person('administrator');

        $this->actingAs($this->person('editor'))->put(route('admin.users.collections.update', $member), ['collections' => ['outdoors']])->assertForbidden();
        $this->actingAs($this->collectionEditor(['outdoors']))->put(route('admin.users.collections.update', $member), ['collections' => ['outdoors']])->assertForbidden();
        $this->actingAs($this->person('administrator'))->put(route('admin.users.collections.update', $target), ['collections' => ['outdoors']])->assertNotFound();
        $this->actingAs($this->person('administrator'))->put(route('admin.users.collections.update', $member), ['collections' => ['not-a-collection']])->assertSessionHasErrors('collections.0');
        $this->assertFalse($member->fresh()->hasRole('collection_editor'));
    }
}
