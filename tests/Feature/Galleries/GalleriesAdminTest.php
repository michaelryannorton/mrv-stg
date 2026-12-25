<?php

namespace Tests\Feature\Galleries;

use App\Models\Gallery;
use App\Models\User;
use App\Support\Galleries\GalleryForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\Concerns\PublishesImports;
use Tests\TestCase;

/** The staff screens for art gallery records: who may open them, what a save does, and the rules a save keeps. */
class GalleriesAdminTest extends TestCase
{
    use PublishesImports;
    use RefreshDatabase;

    private function staff(string $role): User
    {
        Role::findOrCreate($role, 'web');
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    /** @param  array<string, mixed>  $extra */
    private function gallery(string $name = 'HeyThere Projects', array $extra = []): Gallery
    {
        $record = Gallery::create([
            'source_id' => 'T'.str_pad((string) (Gallery::count() + 1), 4, '0', STR_PAD_LEFT), 'slug' => str($name)->slug()->toString(), 'name' => $name,
            'city' => 'Joshua Tree', 'area' => 'Morongo Basin', 'kind' => 'gallery', 'state' => 'gallery_candidate', 'visit' => 'posted',
            'is_hidden' => false, ...$extra,
        ]);
        $this->givePlacePicture($record);

        return $record;
    }

    /** @return array<string, mixed> */
    private function form(Gallery $g, array $over = []): array
    {
        return [...GalleryForm::values($g), ...$over];
    }

    public function test_only_administrators_and_editors_may_open_the_screens(): void
    {
        $g = $this->gallery();

        $this->get('/manage/galleries')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/manage/galleries')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/manage/galleries/create')->assertForbidden();
        $this->actingAs(User::factory()->create())->put("/manage/galleries/{$g->id}", $this->form($g))->assertForbidden();
        $this->actingAs(User::factory()->create())->post("/manage/galleries/{$g->id}/checked")->assertForbidden();
        $this->actingAs($this->staff('editor'))->get('/manage/galleries')->assertOk();
        $this->actingAs($this->staff('administrator'))->get("/manage/galleries/{$g->id}")->assertOk();
    }

    public function test_the_list_filters_names_what_needs_attention_and_matches_wildcards_as_plain_text(): void
    {
        $this->gallery('Alpha Gallery', ['summary' => 'Wording.', 'needs_check' => false, 'checked_on' => now()->toDateString()]);
        $this->gallery('Beta Gallery', ['needs_check' => true]);
        $this->gallery('Gamma Gallery', ['is_hidden' => true, 'area' => 'Inland Empire']);
        $this->gallery('Delta Gallery', ['state' => 'hold', 'is_hidden' => true]);
        $editor = $this->staff('editor');

        $this->actingAs($editor)->get('/manage/galleries')->assertInertia(fn (Assert $p) => $p->component('galleries-admin/index')
            ->has('galleries', 2)->where('galleries.0.name', 'Alpha Gallery')->where('galleries.0.attention', [])
            ->where('galleries.1.attention', ['Never checked', 'Details not confirmed', 'No visitor wording']));
        $this->actingAs($editor)->get('/manage/galleries?status=wording')->assertInertia(fn (Assert $p) => $p->has('galleries', 1)->where('galleries.0.name', 'Beta Gallery'));
        $this->actingAs($editor)->get('/manage/galleries?status=hidden')->assertInertia(fn (Assert $p) => $p->has('galleries', 2));
        $this->actingAs($editor)->get('/manage/galleries?status=hold')->assertInertia(fn (Assert $p) => $p->has('galleries', 1)->where('galleries.0.name', 'Delta Gallery')->where('galleries.0.attention', []));
        $this->actingAs($editor)->get('/manage/galleries?status=all&area=Inland%20Empire')->assertInertia(fn (Assert $p) => $p->has('galleries', 1));
        $this->actingAs($editor)->get('/manage/galleries?status=all&q=T0003')->assertInertia(fn (Assert $p) => $p->has('galleries', 1)->where('galleries.0.name', 'Gamma Gallery'));
        $this->actingAs($editor)->get('/manage/galleries?status=all&q=%25')->assertInertia(fn (Assert $p) => $p->has('galleries', 0));
    }

    public function test_a_save_stores_the_form_maps_the_type_to_state_and_kind_and_puts_the_record_on_the_page(): void
    {
        $g = $this->gallery('Rainbowland', ['state' => 'hold', 'kind' => 'gallery', 'is_hidden' => true]);
        $editor = $this->staff('editor');

        $this->actingAs($editor)->put("/manage/galleries/{$g->id}", $this->form($g, [
            'type' => 'adjacent', 'summary' => 'An artist studio with a walk-through installation.', 'visit' => 'check',
            'sources' => [['label' => 'Artist', 'url' => 'example.org/studio']], 'confirmed_on' => '2026-12-20', 'confirmed_method' => 'page', 'checked_on' => '2026-12-20',
            'phone' => '323-555-0100', 'show_contact' => false,
        ]))->assertRedirect(route('galleries.manage.edit', $g))->assertSessionHas('success');

        $g->refresh();
        $this->assertSame('adjacent_candidate', $g->state);
        $this->assertSame('adjacent', $g->kind);
        $this->assertSame('https://example.org/studio', $g->sources[0]['url']);
        $this->assertSame($editor->id, $g->updated_by);
        $this->assertFalse($g->show_contact);
        $this->assertFalse($g->needs_check);
        // An editor's save does not put the record on the page; an administrator makes it Public.
        $this->assertTrue($g->is_hidden);
        $this->actingAs($this->staff('administrator'))->post("/manage/galleries/{$g->id}/review", ['action' => 'publish'])->assertSessionHas('success');

        $this->get('/galleries/rainbowland')->assertInertia(fn (Assert $p) => $p->where('gallery.phone', null)->where('gallery.kind', 'adjacent'));
    }

    public function test_a_record_given_a_type_that_is_never_shown_comes_off_the_page_and_bad_answers_are_refused(): void
    {
        $g = $this->gallery();
        $editor = $this->staff('editor');

        foreach (['hold', 'historical', 'group', 'related'] as $type) {
            $this->actingAs($editor)->put("/manage/galleries/{$g->id}", $this->form($g->fresh(), ['type' => $type]))->assertSessionHasNoErrors();
            $this->assertTrue($g->fresh()->is_hidden);
            $this->assertSame('hidden', $g->fresh()->review_state);
            $this->actingAs($this->staff('administrator'))->post("/manage/galleries/{$g->id}/review", ['action' => 'publish'])->assertSessionHas('error');
        }
        $g->forceFill(['state' => 'gallery_candidate'])->saveQuietly();

        $this->actingAs($editor)->put("/manage/galleries/{$g->id}", $this->form($g, ['sources' => [['label' => 'Bad', 'url' => 'javascript:alert(1)']]]))->assertSessionHasErrors('sources.0.url');
        $this->actingAs($editor)->put("/manage/galleries/{$g->id}", $this->form($g, ['type' => 'museum']))->assertSessionHasErrors('type');
        $this->actingAs($editor)->put("/manage/galleries/{$g->id}", $this->form($g, ['visit' => 'open']))->assertSessionHasErrors('visit');
        $this->actingAs($editor)->put("/manage/galleries/{$g->id}", $this->form($g, ['email' => 'not an email']))->assertSessionHasErrors('email');
        $this->actingAs($editor)->put("/manage/galleries/{$g->id}", $this->form($g, ['summary' => str_repeat('x', 501)]))->assertSessionHasErrors('summary');
        $this->actingAs($editor)->put("/manage/galleries/{$g->id}", $this->form($g, ['elsewhere_kind' => 'art']))->assertSessionHasErrors('elsewhere_kind');

        $this->actingAs($editor)->put("/manage/galleries/{$g->id}", $this->form($g, ['type' => 'hold']))->assertSessionHasNoErrors();
        $this->assertSame('hold', $g->fresh()->state);
        $this->get('/galleries/heythere-projects')->assertNotFound();
    }

    public function test_marking_as_checked_sets_today_and_keeps_the_notice_about_unconfirmed_details(): void
    {
        $g = $this->gallery('HeyThere Projects', ['needs_check' => true]);

        $this->actingAs($this->staff('editor'))->post("/manage/galleries/{$g->id}/checked")->assertSessionHas('success');

        $g->refresh();
        $this->assertSame(now('America/Los_Angeles')->toDateString(), $g->checked_on->toDateString());
        $this->assertTrue($g->needs_check);
    }

    public function test_the_add_screen_starts_hidden_and_a_new_record_is_numbered_and_stays_off_the_page_until_unhidden(): void
    {
        $editor = $this->staff('editor');
        $this->actingAs($editor)->get('/manage/galleries/create')->assertInertia(fn (Assert $p) => $p->component('galleries-admin/edit')
            ->where('gallery', null)->where('values.confirmed_on', '')->where('review.canPublish', false)->where('values.type', 'gallery')->where('values.visit', 'check'));

        $fields = [...GalleryForm::values(null), 'name' => 'Sunset Gallery', 'city' => 'Hesperia', 'area' => 'Victor Valley'];
        $this->actingAs($editor)->post('/manage/galleries', $fields)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->actingAs($editor)->post('/manage/galleries', $fields)->assertSessionHasNoErrors();

        $first = Gallery::where('source_id', 'MRV-G001')->firstOrFail();
        $this->assertSame('sunset-gallery-hesperia', $first->slug);
        $this->assertSame('sunset-gallery-hesperia-2', Gallery::where('source_id', 'MRV-G002')->value('slug'));
        $this->assertSame('gallery_candidate', $first->state);
        $this->assertTrue($first->is_hidden);
        $this->get('/galleries/sunset-gallery-hesperia')->assertNotFound();

        $this->actingAs($editor)->put("/manage/galleries/{$first->id}", GalleryForm::values($first))->assertSessionHasNoErrors();
        $this->assertTrue($first->fresh()->is_hidden);
        $this->givePlacePicture($first);
        $this->actingAs($this->staff('administrator'))->post("/manage/galleries/{$first->id}/review", ['action' => 'publish'])->assertSessionHas('success');
        $this->get('/galleries/sunset-gallery-hesperia')->assertOk();

        $this->actingAs($editor)->post('/manage/galleries', GalleryForm::values(null))->assertSessionHasErrors(['name', 'city', 'area']);
        $this->assertSame(2, Gallery::count());
    }

    public function test_a_record_can_be_put_inside_another_but_only_one_level_deep(): void
    {
        $editor = $this->staff('editor');
        $campus = $this->gallery('Campus Galleries');
        $north = $this->gallery('North Gallery');
        $south = $this->gallery('South Gallery');

        $this->actingAs($editor)->put("/manage/galleries/{$north->id}", $this->form($north, ['parent_id' => (string) $campus->id]))->assertSessionHasNoErrors();
        $this->assertSame($campus->id, $north->fresh()->parent_id);

        $this->actingAs($editor)->put("/manage/galleries/{$south->id}", $this->form($south, ['parent_id' => (string) $south->id]))->assertSessionHasErrors('parent_id');
        $this->actingAs($editor)->put("/manage/galleries/{$south->id}", $this->form($south, ['parent_id' => (string) $north->id]))->assertSessionHasErrors('parent_id');
        $this->actingAs($editor)->put("/manage/galleries/{$campus->id}", $this->form($campus, ['parent_id' => (string) $south->id]))->assertSessionHasErrors('parent_id');
        $this->actingAs($editor)->put("/manage/galleries/{$south->id}", $this->form($south, ['parent_id' => '99999']))->assertSessionHasErrors('parent_id');

        $this->actingAs($editor)->get("/manage/galleries/{$campus->id}")->assertInertia(fn (Assert $p) => $p->where('gallery.parts', 1)->has('parents', 1));
    }

    public function test_the_edit_screen_sends_the_research_notes_to_staff_and_never_the_map_point(): void
    {
        $g = $this->gallery('HeyThere Projects', ['editorial_note' => 'Confirm hours.', 'verification_note' => 'Gallery site lists hours.', 'latitude' => 34.1, 'longitude' => -116.3]);

        $this->actingAs($this->staff('editor'))->get("/manage/galleries/{$g->id}")->assertInertia(fn (Assert $p) => $p->component('galleries-admin/edit')
            ->where('gallery.editorial_note', 'Confirm hours.')->where('gallery.verification_note', 'Gallery site lists hours.')->missing('values.latitude')->where('values.type', 'gallery'));
    }
}
