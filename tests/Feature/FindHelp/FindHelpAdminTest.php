<?php

namespace Tests\Feature\FindHelp;

use App\Models\HelpResource;
use App\Models\User;
use App\Support\FindHelp\HelpForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The staff screens for Find Help records: who may open them, what a save does, and the rules a save keeps. */
class FindHelpAdminTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $role): User
    {
        Role::findOrCreate($role, 'web');
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    /** @param  array<string, mixed>  $extra */
    private function resource(string $name = 'Valley Pantry', array $extra = []): HelpResource
    {
        return HelpResource::create([
            'source_id' => 'T'.str_pad((string) (HelpResource::count() + 1), 4, '0', STR_PAD_LEFT), 'slug' => str($name)->slug()->toString(), 'name' => $name,
            'scope' => 'local', 'type' => 'direct', 'description' => 'Groceries.', 'phone' => '760-555-0100', 'categories' => ['FOOD.PANTRY'], 'areas' => ['victorville'],
            'status' => 'pending', 'queue_rank' => 100, 'is_hidden' => false, ...$extra,
        ])->fresh();
    }

    /** @return array<string, mixed> */
    private function form(HelpResource $r, array $over = []): array
    {
        return [...HelpForm::values($r), ...$over];
    }

    public function test_only_administrators_and_editors_may_open_the_screens(): void
    {
        $r = $this->resource();

        $this->get('/manage/find-help')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/manage/find-help')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/manage/find-help/create')->assertForbidden();
        $this->actingAs(User::factory()->create())->put("/manage/find-help/{$r->id}", $this->form($r))->assertForbidden();
        $this->actingAs(User::factory()->create())->post("/manage/find-help/{$r->id}/checked")->assertForbidden();
        $this->actingAs($this->staff('editor'))->get('/manage/find-help')->assertOk();
        $this->actingAs($this->staff('administrator'))->get("/manage/find-help/{$r->id}")->assertOk();
    }

    public function test_the_list_orders_what_to_confirm_first_filters_and_matches_wildcards_as_plain_text(): void
    {
        $this->resource('Zebra Shelter', ['queue_rank' => 10, 'categories' => ['HOUSING.SHELTER'], 'areas' => ['barstow'], 'evidence' => ['source' => 'failed', 'phone' => 'no_match']]);
        $this->resource('Alpha Pantry', ['queue_rank' => 15]);
        $this->resource('Beta Benefits', ['queue_rank' => 15, 'scope' => 'county', 'categories' => ['MONEY.BENEFITS'], 'areas' => ['county'], 'phone' => '', 'cta_url' => '']);
        $this->resource('Confirmed One', ['status' => 'ready', 'confirmed_on' => '2026-12-01', 'confirmed_method' => 'phone']);
        $this->resource('Held Lead', ['status' => 'hold', 'is_hidden' => true]);
        $editor = $this->staff('editor');

        $this->actingAs($editor)->get('/manage/find-help')->assertInertia(fn (Assert $p) => $p->component('find-help-admin/index')
            ->has('resources', 3)->where('resources.0.name', 'Zebra Shelter')->where('resources.1.name', 'Alpha Pantry')->where('resources.2.name', 'Beta Benefits')
            ->where('resources.0.attention', ['Source page did not load', 'Phone not found in the source'])->where('resources.2.attention', ['No phone or link'])
            ->where('counts', ['pending' => 3, 'ready' => 1, 'hold' => 1, 'all' => 5, 'notes' => 0]));
        $this->actingAs($editor)->get('/manage/find-help?status=ready')->assertInertia(fn (Assert $p) => $p->has('resources', 1)->where('resources.0.name', 'Confirmed One'));
        $this->actingAs($editor)->get('/manage/find-help?status=hold')->assertInertia(fn (Assert $p) => $p->has('resources', 1)->where('resources.0.attention', []));
        $this->actingAs($editor)->get('/manage/find-help?status=all&need=HOUSING')->assertInertia(fn (Assert $p) => $p->has('resources', 1)->where('resources.0.name', 'Zebra Shelter'));
        $this->actingAs($editor)->get('/manage/find-help?status=all&need=FOOD')->assertInertia(fn (Assert $p) => $p->has('resources', 3));
        $this->actingAs($editor)->get('/manage/find-help?status=all&area=county')->assertInertia(fn (Assert $p) => $p->has('resources', 1)->where('resources.0.name', 'Beta Benefits'));
        $this->actingAs($editor)->get('/manage/find-help?status=all&q=T0004')->assertInertia(fn (Assert $p) => $p->has('resources', 1));
        $this->actingAs($editor)->get('/manage/find-help?status=all&q=%25')->assertInertia(fn (Assert $p) => $p->has('resources', 0));
    }

    public function test_a_record_is_confirmed_only_with_the_date_and_the_way_and_the_editor_is_named_once(): void
    {
        $r = $this->resource();
        $first = $this->staff('editor');
        $second = $this->staff('administrator');

        $this->actingAs($first)->put("/manage/find-help/{$r->id}", $this->form($r, ['status' => 'ready']))->assertSessionHasErrors('status');
        $this->actingAs($first)->put("/manage/find-help/{$r->id}", $this->form($r, ['confirmed_on' => '2026-12-01']))->assertSessionHasErrors('confirmed_method');
        $this->actingAs($first)->put("/manage/find-help/{$r->id}", $this->form($r, ['confirmed_method' => 'phone']))->assertSessionHasErrors('confirmed_on');
        $this->actingAs($first)->put("/manage/find-help/{$r->id}", $this->form($r, ['status' => 'ready', 'confirmed_on' => '2999-01-01', 'confirmed_method' => 'phone']))->assertSessionHasErrors('confirmed_on');
        $this->actingAs($first)->put("/manage/find-help/{$r->id}", $this->form($r, ['status' => 'ready', 'confirmed_on' => '2026-12-01', 'confirmed_method' => 'carrier pigeon']))->assertSessionHasErrors('confirmed_method');
        $this->assertSame('pending', $r->fresh()->status);

        $this->actingAs($first)->put("/manage/find-help/{$r->id}", $this->form($r, ['status' => 'ready', 'confirmed_on' => '2026-12-01', 'confirmed_method' => 'phone']))
            ->assertSessionHasNoErrors()->assertRedirect(route('findhelp.manage.edit', $r));
        $r->refresh();
        $this->assertSame('ready', $r->status);
        $this->assertSame($first->id, $r->confirmed_by);

        // A later edit of something else by someone else does not rename who confirmed it.
        $this->actingAs($second)->put("/manage/find-help/{$r->id}", $this->form($r, ['status' => 'ready', 'confirmed_on' => '2026-12-01', 'confirmed_method' => 'phone', 'hours' => 'Tue 9–noon']))->assertSessionHasNoErrors();
        $r->refresh();
        $this->assertSame($first->id, $r->confirmed_by);
        $this->assertSame($second->id, $r->updated_by);

        // Removing the confirmation clears who confirmed it, and a record with no phone or link cannot be ready.
        $this->actingAs($second)->put("/manage/find-help/{$r->id}", $this->form($r, ['status' => 'pending', 'confirmed_on' => '', 'confirmed_method' => '']))->assertSessionHasNoErrors();
        $this->assertNull($r->fresh()->confirmed_by);
        $this->actingAs($second)->put("/manage/find-help/{$r->id}", $this->form($r, ['status' => 'ready', 'confirmed_on' => '2026-12-01', 'confirmed_method' => 'visit', 'phone' => '', 'cta_url' => '']))->assertSessionHasErrors('phone');
    }

    public function test_a_save_stores_the_form_orders_the_ids_and_checks_every_answer(): void
    {
        $r = $this->resource();
        $editor = $this->staff('editor');

        $this->actingAs($editor)->put("/manage/find-help/{$r->id}", $this->form($r, [
            'categories' => ['MONEY.BENEFITS', 'FOOD.MEALS', 'FOOD.PANTRY'], 'areas' => ['county', 'victorville'], 'audience' => 'older adults, veterans , ',
            'cta_url' => 'example.org/pantry', 'sources' => [['label' => 'Provider', 'url' => 'example.org/about']], 'show_address' => false, 'show_email' => false, 'urgent' => true,
        ]))->assertSessionHasNoErrors();
        $r->refresh();
        $this->assertSame(['FOOD.PANTRY', 'FOOD.MEALS', 'MONEY.BENEFITS'], $r->categories);
        $this->assertSame(['victorville', 'county'], $r->areas);
        $this->assertSame(['older adults', 'veterans'], $r->audience);
        $this->assertSame('https://example.org/pantry', $r->cta_url);
        $this->assertSame('https://example.org/about', $r->sources[0]['url']);
        $this->assertFalse($r->show_address);
        $this->assertTrue($r->urgent);

        foreach ([['categories', []], ['categories', ['NOPE.NOPE']], ['areas', []], ['areas', ['mars']], ['scope', 'world'], ['type', 'magic'], ['status', 'done'], ['priority', 'urgent'],
            ['email', 'not an email'], ['description', ''], ['description', str_repeat('x', 1001)], ['cta_url', 'javascript:alert(1)']] as [$field, $value]) {
            $this->actingAs($editor)->put("/manage/find-help/{$r->id}", $this->form($r, [$field => $value]))->assertSessionHasErrors(is_array($value) && $value !== [] ? "{$field}.0" : $field);
        }
        $this->actingAs($editor)->put("/manage/find-help/{$r->id}", $this->form($r, ['sources' => [['label' => 'Bad', 'url' => 'javascript:alert(1)']]]))->assertSessionHasErrors('sources.0.url');
    }

    public function test_a_record_put_on_hold_stops_reaching_the_public_page(): void
    {
        config(['app.invite_only' => false]);
        $r = $this->resource('Valley Pantry', ['status' => 'ready', 'confirmed_on' => '2026-12-01', 'confirmed_method' => 'phone']);
        $this->get('/find-help/valley-pantry')->assertOk();

        $this->actingAs($this->staff('editor'))->put("/manage/find-help/{$r->id}", $this->form($r, ['status' => 'hold', 'confirmed_on' => '', 'confirmed_method' => '']))->assertSessionHasNoErrors();
        $this->get('/find-help/valley-pantry')->assertNotFound();
    }

    public function test_marking_as_checked_sets_today_and_confirms_nothing(): void
    {
        $r = $this->resource();

        $this->actingAs($this->staff('editor'))->post("/manage/find-help/{$r->id}/checked")->assertSessionHas('success');

        $r->refresh();
        $this->assertSame(now('America/Los_Angeles')->toDateString(), $r->checked_on->toDateString());
        $this->assertSame('pending', $r->status);
        $this->assertNull($r->confirmed_on);
    }

    public function test_the_add_screen_starts_hidden_and_a_new_record_is_numbered_and_stays_off_the_page_until_unhidden(): void
    {
        config(['app.invite_only' => false]);
        $editor = $this->staff('editor');
        $this->actingAs($editor)->get('/manage/find-help/create')->assertInertia(fn (Assert $p) => $p->component('find-help-admin/edit')
            ->where('resource', null)->where('review.canPublish', false)->where('values.status', 'pending')->where('values.show_address', true)->has('options.needs', 19));

        $fields = [...HelpForm::values(null), 'name' => 'New Clinic', 'description' => 'Primary care.', 'categories' => ['HEALTH.CARE'], 'areas' => ['hesperia'], 'phone' => '760-555-0111'];
        $this->actingAs($editor)->post('/manage/find-help', $fields)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->actingAs($editor)->post('/manage/find-help', $fields)->assertSessionHasNoErrors();

        $first = HelpResource::where('source_id', 'MRV-H001')->firstOrFail();
        $this->assertSame('new-clinic', $first->slug);
        $this->assertSame('new-clinic-2', HelpResource::where('source_id', 'MRV-H002')->value('slug'));
        $this->assertTrue($first->is_hidden);
        $this->assertSame('pending', $first->status);
        $this->assertSame('in_progress', $first->review_state);
        $this->get('/find-help/new-clinic')->assertNotFound();

        $this->actingAs($editor)->post('/manage/find-help', HelpForm::values(null))->assertSessionHasErrors(['name', 'description', 'categories', 'areas']);
        $this->assertSame(2, HelpResource::count());
    }

    public function test_the_edit_screen_sends_the_research_notes_the_lookup_and_related_records_to_staff(): void
    {
        $other = $this->resource('Other Pantry');
        $r = $this->resource('Valley Pantry', [
            'editorial_note' => 'Confirm hours.', 'evidence' => ['source' => 'failed', 'phone' => 'match'], 'related' => [['id' => $other->source_id, 'reason' => 'Shared phone']],
        ]);

        $this->actingAs($this->staff('editor'))->get("/manage/find-help/{$r->id}")->assertInertia(fn (Assert $p) => $p->component('find-help-admin/edit')
            ->where('resource.editorial_note', 'Confirm hours.')->where('resource.evidence.source', 'failed')->where('resource.related.0.name', 'Other Pantry')
            ->where('resource.related.0.id', $other->id)->where('resource.onPage', false)->where('values.show_address', true));
    }
}
