<?php

namespace Tests\Feature\Outdoors;

use App\Models\Outing;
use App\Models\User;
use App\Support\Outdoors\OutingForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\Concerns\PublishesImports;
use Tests\TestCase;

/** The staff screens for outdoor places: who may open them, what a save does, and the rules a save keeps. */
class OutdoorsAdminTest extends TestCase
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

    private function outing(string $name = 'Mojave Narrows', array $extra = []): Outing
    {
        $record = Outing::create([
            'source_id' => 'T'.str_pad((string) (Outing::count() + 1), 4, '0', STR_PAD_LEFT), 'slug' => str($name)->slug()->toString(), 'name' => $name,
            'locality' => 'Victorville', 'region' => 'Victor Valley', 'reach' => 'local', 'kind' => 'Park', 'activities' => ['Walk'],
            'access' => 'listed', 'research_note' => 'A note.', 'is_hidden' => false, ...$extra,
        ]);
        $this->givePlacePicture($record);

        return $record;
    }

    /** @return array<string, mixed> */
    private function form(Outing $o, array $over = []): array
    {
        return [...OutingForm::values($o), ...$over];
    }

    public function test_only_administrators_and_editors_may_open_the_screens(): void
    {
        $o = $this->outing();

        $this->get('/manage/outdoors')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/manage/outdoors')->assertForbidden();
        $this->actingAs($this->staff('editor'))->get('/manage/outdoors')->assertOk();
        $this->actingAs($this->staff('administrator'))->get("/manage/outdoors/{$o->id}")->assertOk();
        $this->actingAs(User::factory()->create())->put("/manage/outdoors/{$o->id}", $this->form($o))->assertForbidden();
        $this->actingAs(User::factory()->create())->post("/manage/outdoors/{$o->id}/checked")->assertForbidden();
    }

    public function test_the_list_filters_and_pages_and_names_what_needs_attention(): void
    {
        $this->outing('Alpha Park', ['summary' => 'Wording.', 'checked_on' => now()->toDateString()]);
        $this->outing('Beta Park');
        $this->outing('Gamma Park', ['is_hidden' => true]);
        $this->outing('Delta Trail', ['access' => 'hold', 'is_hidden' => true]);
        $editor = $this->staff('editor');

        $this->actingAs($editor)->get('/manage/outdoors')->assertInertia(fn (Assert $p) => $p->component('outdoors-admin/index')
            ->has('outings', 2)->where('outings.0.name', 'Alpha Park')->where('outings.0.attention', [])
            ->where('outings.1.attention', ['Never checked', 'No visitor wording']));
        $this->actingAs($editor)->get('/manage/outdoors?status=wording')->assertInertia(fn (Assert $p) => $p->has('outings', 1)->where('outings.0.name', 'Beta Park'));
        $this->actingAs($editor)->get('/manage/outdoors?status=hidden')->assertInertia(fn (Assert $p) => $p->has('outings', 2));
        $this->actingAs($editor)->get('/manage/outdoors?status=hold')->assertInertia(fn (Assert $p) => $p->has('outings', 1)->where('outings.0.name', 'Delta Trail'));
        $this->actingAs($editor)->get('/manage/outdoors?status=all&q=gamma')->assertInertia(fn (Assert $p) => $p->has('outings', 1));
        $this->actingAs($editor)->get('/manage/outdoors?status=all&q=T0003')->assertInertia(fn (Assert $p) => $p->has('outings', 1)->where('outings.0.name', 'Gamma Park'));
        // A search with wildcard characters matches them as plain text.
        $this->actingAs($editor)->get('/manage/outdoors?status=all&q=%25')->assertInertia(fn (Assert $p) => $p->has('outings', 0));
    }

    public function test_a_save_stores_the_form_and_puts_the_place_on_the_page(): void
    {
        $o = $this->outing();
        $editor = $this->staff('editor');

        $this->actingAs($editor)->put("/manage/outdoors/{$o->id}", $this->form($o, [
            'summary' => 'A lakeside park with trails.', 'activities' => "Fishing\n Hike \nFishing\n", 'miles' => '2.46', 'gain_ft' => '120',
            'sources' => [['label' => 'County', 'url' => 'example.org/narrows']], 'checked_on' => '2026-12-20',
        ]))->assertRedirect(route('outdoors.manage.edit', $o))->assertSessionHas('success');

        $o->refresh();
        $this->assertSame('A lakeside park with trails.', $o->summary);
        $this->assertSame(['Fishing', 'Hike'], $o->activities);
        $this->assertSame(2.5, $o->miles);
        $this->assertSame(120, $o->gain_ft);
        $this->assertSame('https://example.org/narrows', $o->sources[0]['url']);
        $this->assertSame($editor->id, $o->updated_by);

        $this->get('/outdoors/mojave-narrows')->assertInertia(fn (Assert $p) => $p->where('outing.name', 'Mojave Narrows'));
    }

    public function test_a_place_put_on_hold_comes_off_the_page_and_a_bad_source_is_refused(): void
    {
        $o = $this->outing();
        $editor = $this->staff('editor');

        $this->actingAs($editor)->put("/manage/outdoors/{$o->id}", $this->form($o, ['access' => 'hold']))->assertSessionHasNoErrors();
        $this->assertSame('hold', $o->fresh()->access);
        $this->assertTrue($o->fresh()->is_hidden);
        $this->assertSame('hidden', $o->fresh()->review_state);
        $o->forceFill(['access' => 'listed'])->saveQuietly();

        $this->actingAs($editor)->put("/manage/outdoors/{$o->id}", $this->form($o, ['sources' => [['label' => 'Bad', 'url' => 'javascript:alert(1)']]]))->assertSessionHasErrors('sources.0.url');
        $this->actingAs($editor)->put("/manage/outdoors/{$o->id}", $this->form($o, ['access' => 'open']))->assertSessionHasErrors('access');
        $this->actingAs($editor)->put("/manage/outdoors/{$o->id}", $this->form($o, ['summary' => str_repeat('x', 501)]))->assertSessionHasErrors('summary');

        $this->actingAs($editor)->put("/manage/outdoors/{$o->id}", $this->form($o->fresh(), ['access' => 'hold']))->assertSessionHasNoErrors();
        $this->get('/outdoors/mojave-narrows')->assertNotFound();
    }

    public function test_marking_as_checked_sets_today_and_keeps_the_notice_about_unconfirmed_details(): void
    {
        $o = $this->outing('Mojave Narrows', ['needs_check' => true]);

        $this->actingAs($this->staff('editor'))->post("/manage/outdoors/{$o->id}/checked")->assertSessionHas('success');

        $o->refresh();
        $this->assertSame(now('America/Los_Angeles')->toDateString(), $o->checked_on->toDateString());
        $this->assertTrue($o->needs_check);
    }

    public function test_the_edit_screen_sends_the_record_and_its_parent_and_never_the_map_point(): void
    {
        $park = $this->outing('Mojave Narrows');
        $trail = $this->outing('Lake Trail', ['parent_id' => $park->id, 'latitude' => 34.5, 'longitude' => -117.3, 'internal_notes' => 'Staff note']);

        $this->actingAs($this->staff('editor'))->get("/manage/outdoors/{$trail->id}")->assertInertia(fn (Assert $p) => $p->component('outdoors-admin/edit')
            ->where('outing.parent.name', 'Mojave Narrows')->where('values.internal_notes', 'Staff note')->missing('values.latitude'));
        $this->actingAs($this->staff('editor'))->get("/manage/outdoors/{$park->id}")->assertInertia(fn (Assert $p) => $p->where('outing.parts', 1));
    }

    public function test_the_add_screen_opens_for_staff_only_and_starts_hidden_and_not_confirmed(): void
    {
        $this->actingAs(User::factory()->create())->get('/manage/outdoors/create')->assertForbidden();
        $this->actingAs(User::factory()->create())->post('/manage/outdoors', [])->assertForbidden();

        $this->actingAs($this->staff('editor'))->get('/manage/outdoors/create')->assertInertia(fn (Assert $p) => $p->component('outdoors-admin/edit')
            ->where('outing', null)->where('values.confirmed_on', '')->where('review.canPublish', false)->where('values.reach', 'local')->where('values.access', 'check'));
    }

    public function test_adding_a_place_numbers_it_makes_a_page_address_and_keeps_it_off_the_page_until_unhidden(): void
    {
        $editor = $this->staff('editor');
        $blank = OutingForm::values(null);
        $fields = [...$blank, 'name' => 'Sunset Park', 'locality' => 'Hesperia', 'region' => 'Victor Valley', 'kind' => 'Park', 'activities' => "Walk\nPicnic"];

        $this->actingAs($editor)->post('/manage/outdoors', $fields)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->actingAs($editor)->post('/manage/outdoors', $fields)->assertSessionHasNoErrors();

        $first = Outing::where('source_id', 'MRV0001')->firstOrFail();
        $this->assertSame('sunset-park-hesperia', $first->slug);
        $this->assertSame('sunset-park-hesperia-2', Outing::where('source_id', 'MRV0002')->value('slug'));
        $this->assertTrue($first->is_hidden);
        $this->assertSame('in_progress', $first->review_state);
        $this->assertSame($editor->id, $first->updated_by);
        $this->get('/outdoors/sunset-park-hesperia')->assertNotFound();

        // An editor's save never publishes; only an administrator makes the place Public.
        $this->actingAs($editor)->put("/manage/outdoors/{$first->id}", [...OutingForm::values($first), 'access' => 'listed'])->assertSessionHasNoErrors();
        $this->assertTrue($first->fresh()->is_hidden);
        $this->actingAs($editor)->post("/manage/outdoors/{$first->id}/review", ['action' => 'publish'])->assertSessionHas('error');
        $this->get('/outdoors/sunset-park-hesperia')->assertNotFound();
        $this->givePlacePicture($first);
        $this->actingAs($this->staff('administrator'))->post("/manage/outdoors/{$first->id}/review", ['action' => 'publish'])->assertSessionHas('success');
        $this->get('/outdoors/sunset-park-hesperia')->assertOk();
    }

    public function test_adding_refuses_the_same_things_as_saving(): void
    {
        $editor = $this->staff('editor');
        $blank = OutingForm::values(null);

        $this->actingAs($editor)->post('/manage/outdoors', $blank)->assertSessionHasErrors(['name', 'locality', 'region', 'kind']);
        $this->assertSame(0, Outing::count());
    }

    public function test_a_place_can_be_put_inside_a_park_but_only_one_level_deep(): void
    {
        $editor = $this->staff('editor');
        $park = $this->outing('Mojave Narrows');
        $trail = $this->outing('Lake Trail');
        $loop = $this->outing('Loop');

        $this->actingAs($editor)->put("/manage/outdoors/{$trail->id}", $this->form($trail, ['parent_id' => (string) $park->id]))->assertSessionHasNoErrors();
        $this->assertSame($park->id, $trail->fresh()->parent_id);

        // Not inside itself, not inside a place that is itself inside one, and a place with parts cannot be put inside another.
        $this->actingAs($editor)->put("/manage/outdoors/{$loop->id}", $this->form($loop, ['parent_id' => (string) $loop->id]))->assertSessionHasErrors('parent_id');
        $this->actingAs($editor)->put("/manage/outdoors/{$loop->id}", $this->form($loop, ['parent_id' => (string) $trail->id]))->assertSessionHasErrors('parent_id');
        $this->actingAs($editor)->put("/manage/outdoors/{$park->id}", $this->form($park, ['parent_id' => (string) $loop->id]))->assertSessionHasErrors('parent_id');
        $this->actingAs($editor)->put("/manage/outdoors/{$loop->id}", $this->form($loop, ['parent_id' => '99999']))->assertSessionHasErrors('parent_id');

        // Taking it out of the park makes it a card again.
        $this->actingAs($editor)->put("/manage/outdoors/{$trail->id}", $this->form($trail, ['parent_id' => '']))->assertSessionHasNoErrors();
        $this->assertNull($trail->fresh()->parent_id);

        // The edit screen offers only top-level places, and not the place itself.
        $this->actingAs($editor)->get("/manage/outdoors/{$park->id}")->assertInertia(fn (Assert $p) => $p->has('parents', 2));
    }
}
