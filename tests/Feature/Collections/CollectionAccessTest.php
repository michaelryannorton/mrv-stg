<?php

namespace Tests\Feature\Collections;

use App\Support\Collections\CollectionAccess;
use App\Support\Collections\Collections;
use App\Support\Groups\MemberAccess;

/** Who may open which collection, who may publish, and who may download: one row per kind of person. */
class CollectionAccessTest extends CollectionTestCase
{
    public function test_each_kind_of_person_reaches_exactly_the_collections_they_were_given(): void
    {
        $o = $this->outing();
        $g = $this->guide();
        $administrator = $this->person('administrator');
        $editor = $this->person('editor');
        $museumsOnly = $this->collectionEditor(['galleries']);
        $outdoorsOnly = $this->collectionEditor(['outdoors']);
        $nobody = $this->person('resident');

        foreach ([$administrator, $editor] as $person) {
            $this->actingAs($person)->get('/manage/outdoors')->assertOk();
            $this->actingAs($person)->get('/manage/lead-a-group')->assertOk();
        }
        $this->actingAs($outdoorsOnly)->get('/manage/outdoors')->assertOk();
        $this->actingAs($outdoorsOnly)->get("/manage/outdoors/{$o->id}")->assertOk();
        $this->actingAs($outdoorsOnly)->get('/manage/galleries')->assertForbidden();
        $this->actingAs($outdoorsOnly)->get("/manage/lead-a-group/{$g->id}")->assertForbidden();
        $this->actingAs($outdoorsOnly)->post('/manage/lead-a-group/bulk', ['action' => 'checked', 'ids' => [$g->id]])->assertForbidden();
        $this->actingAs($museumsOnly)->get('/manage/outdoors')->assertForbidden();
        $this->actingAs($museumsOnly)->put("/manage/outdoors/{$o->id}", [])->assertForbidden();
        $this->actingAs($nobody)->get('/manage/outdoors')->assertForbidden();
    }

    public function test_a_signed_out_visitor_is_sent_to_sign_in(): void
    {
        $this->get('/manage/outdoors')->assertRedirect(route('login'));
        $this->post('/manage/outdoors/bulk', [])->assertRedirect(route('login'));
        $this->get('/manage/outdoors/export')->assertRedirect(route('login'));
    }

    public function test_only_administrators_may_publish_and_only_administrators_may_export(): void
    {
        foreach (Collections::keys() as $key) {
            $this->assertTrue(CollectionAccess::canPublish($this->person('administrator'), $key));
            $this->assertFalse(CollectionAccess::canPublish($this->person('editor'), $key));
            $this->assertTrue(CollectionAccess::canEdit($this->person('editor'), $key));
        }
        $everything = $this->collectionEditor(Collections::keys());
        $this->assertCount(count(Collections::keys()), CollectionAccess::editable($everything));
        $this->assertSame([], CollectionAccess::publishable($everything));
        $this->assertFalse(CollectionAccess::canExport($everything));
        $this->assertFalse(CollectionAccess::canExport($this->person('editor')));
        $this->assertFalse(CollectionAccess::canExport($this->person('curator')));
        $this->assertTrue(CollectionAccess::canExport($this->person('administrator')));
    }

    public function test_a_collection_editor_is_not_treated_as_a_limited_account_and_the_sidebar_lists_only_their_collections(): void
    {
        $user = $this->collectionEditor(['outdoors']);

        $this->assertTrue($user->hasRole('collection_editor'));
        $this->assertFalse(MemberAccess::isLimited($user));
        $this->actingAs($user)->get('/dashboard')->assertInertia(fn ($p) => $p->where('auth.roles', ['resident', 'collection_editor'])
            ->where('auth.permissions', fn ($permissions) => collect($permissions)->contains('collection.outdoors.edit') && ! collect($permissions)->contains('collection.galleries.edit')
                && ! collect($permissions)->contains('collection.outdoors.publish') && ! collect($permissions)->contains('data.export')));
    }
}
