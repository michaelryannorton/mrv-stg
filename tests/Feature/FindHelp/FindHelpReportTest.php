<?php

namespace Tests\Feature\FindHelp;

use App\Models\HelpReport;
use App\Models\HelpResource;
use App\Models\User;
use App\Support\SubmissionFormGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** A visitor's note that a listing is wrong: what is kept, what is refused, and how editors work through the notes. */
class FindHelpReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => false]);
        RateLimiter::clear('help-report');
    }

    private function resource(string $name = 'Valley Pantry', array $extra = []): HelpResource
    {
        return HelpResource::create([
            'source_id' => 'T'.str_pad((string) (HelpResource::count() + 1), 4, '0', STR_PAD_LEFT), 'slug' => str($name)->slug()->toString(), 'name' => $name,
            'scope' => 'local', 'type' => 'direct', 'description' => 'Groceries.', 'categories' => ['FOOD.PANTRY'], 'areas' => ['victorville'],
            'status' => 'ready', 'confirmed_on' => '2026-12-01', 'confirmed_method' => 'phone', 'is_hidden' => false, ...$extra,
        ]);
    }

    /** @param  array<string, mixed>  $more */
    private function send(string $slug, array $more = []): TestResponse
    {
        return $this->post("/find-help/{$slug}/report", [
            'kind' => 'hours', 'description' => 'It now opens at ten.', 'website' => '', 'form_token' => SubmissionFormGuard::issue(now()->subMinute()), ...$more,
        ]);
    }

    private function staff(string $role): User
    {
        Role::findOrCreate($role, 'web');
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_the_detail_page_carries_a_token_and_the_choices(): void
    {
        $this->resource();

        $this->get('/find-help/valley-pantry')->assertOk()->assertInertia(fn (Assert $p) => $p->component('find-help/show')
            ->has('formToken')->has('reportKinds', 5)->where('reportKinds.closed', 'It has closed or moved'));
    }

    public function test_a_note_is_kept_with_nothing_about_the_visitor(): void
    {
        $r = $this->resource();

        $this->send('valley-pantry')->assertRedirect()->assertSessionHas('success');

        $this->assertSame(1, HelpReport::count());
        $note = HelpReport::first();
        $this->assertSame($r->id, $note->help_resource_id);
        $this->assertSame('open', $note->status);
        $this->assertSame(['id', 'help_resource_id', 'kind', 'description', 'status', 'handled_on', 'handled_by', 'created_at', 'updated_at'], array_keys($note->getAttributes()));
    }

    public function test_a_script_is_told_nothing_and_nothing_is_kept(): void
    {
        $this->resource();

        $this->send('valley-pantry', ['website' => 'http://spam.example'])->assertRedirect()->assertSessionHas('success');
        $this->assertSame(0, HelpReport::count());
    }

    public function test_a_form_sent_too_fast_or_expired_is_refused(): void
    {
        $this->resource();

        $this->send('valley-pantry', ['form_token' => SubmissionFormGuard::issue()])->assertSessionHasErrors('form');
        $this->send('valley-pantry', ['form_token' => 'garbage'])->assertSessionHasErrors('form');
        $this->assertSame(0, HelpReport::count());
    }

    public function test_the_answers_are_checked(): void
    {
        $this->resource();

        $this->send('valley-pantry', ['kind' => 'nonsense'])->assertSessionHasErrors('kind');
        $this->send('valley-pantry', ['description' => ''])->assertSessionHasErrors('description');
        $this->send('valley-pantry', ['description' => 'no'])->assertSessionHasErrors('description');
        $this->send('valley-pantry', ['description' => str_repeat('x', 1001)])->assertSessionHasErrors('description');
        $this->assertSame(0, HelpReport::count());
    }

    public function test_a_hidden_or_unknown_listing_cannot_be_reported(): void
    {
        $this->resource('Hidden One', ['is_hidden' => true]);
        $this->resource('On Hold', ['status' => 'hold']);

        $this->send('hidden-one')->assertNotFound();
        $this->send('on-hold')->assertNotFound();
        $this->send('no-such-listing')->assertNotFound();
        $this->assertSame(0, HelpReport::count());
    }

    public function test_one_address_can_send_only_a_few_an_hour(): void
    {
        $this->resource();

        for ($i = 0; $i < 5; $i++) {
            $this->send('valley-pantry')->assertSessionHas('success');
        }
        $this->send('valley-pantry')->assertRedirect()->assertSessionHas('error');
        $this->assertSame(5, HelpReport::count());
    }

    public function test_only_administrators_and_editors_may_open_the_notes(): void
    {
        $note = HelpReport::create(['help_resource_id' => $this->resource()->id, 'kind' => 'closed', 'description' => 'It closed.']);

        $this->get('/manage/find-help/reports')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/manage/find-help/reports')->assertForbidden();
        $this->actingAs(User::factory()->create())->post("/manage/find-help/reports/{$note->id}/handled")->assertForbidden();
        $this->actingAs($this->staff('editor'))->get('/manage/find-help/reports')->assertOk();
    }

    public function test_the_notes_list_open_first_and_handling_one_records_who_and_when(): void
    {
        $r = $this->resource();
        $old = HelpReport::create(['help_resource_id' => $r->id, 'kind' => 'closed', 'description' => 'First note.']);
        HelpReport::create(['help_resource_id' => $r->id, 'kind' => 'hours', 'description' => 'Second note.']);
        $editor = $this->staff('editor');

        $this->actingAs($editor)->get('/manage/find-help/reports')->assertInertia(fn (Assert $p) => $p->component('find-help-admin/reports')
            ->has('reports', 2)->where('reports.0.description', 'First note.')->where('counts.open', 2));
        $this->actingAs($editor)->get('/manage/find-help')->assertInertia(fn (Assert $p) => $p->where('counts.notes', 2));

        $this->actingAs($editor)->post("/manage/find-help/reports/{$old->id}/handled")->assertRedirect();
        $old->refresh();
        $this->assertSame('handled', $old->status);
        $this->assertSame($editor->id, $old->handled_by);
        $this->assertNotNull($old->handled_on);

        $this->actingAs($editor)->get('/manage/find-help/reports')->assertInertia(fn (Assert $p) => $p->has('reports', 1)->where('counts.handled', 1));
        $this->actingAs($editor)->get('/manage/find-help/reports?status=all')->assertInertia(fn (Assert $p) => $p->has('reports', 2));
    }
}
