<?php

namespace Tests\Feature\Leaders;

use App\Models\LeaderGuide;
use App\Models\User;
use App\Support\Leaders\LeaderGuideForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The staff screens for leader guides: who may open them, what a save does, and the rules a save keeps. */
class LeaderGuideAdminTest extends TestCase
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
    private function guide(string $title = 'Share the work', array $extra = []): LeaderGuide
    {
        return LeaderGuide::create([
            'slug' => str($title)->slug()->toString(), 'title' => $title, 'summary' => 'Asking for help.', 'stage' => 'share', 'position' => 10,
            'body' => "## Start small\n\nAsk one person.", 'status' => 'draft', 'is_hidden' => false, ...$extra,
        ])->fresh();
    }

    /** @return array<string, mixed> */
    private function form(LeaderGuide $g, array $over = []): array
    {
        return [...LeaderGuideForm::values($g), ...$over];
    }

    public function test_only_administrators_and_editors_may_open_the_screens(): void
    {
        $g = $this->guide();

        $this->get('/manage/lead-a-group')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/manage/lead-a-group')->assertForbidden();
        $this->actingAs(User::factory()->create())->put("/manage/lead-a-group/{$g->id}", $this->form($g))->assertForbidden();
        $this->actingAs($this->staff('editor'))->get('/manage/lead-a-group')->assertOk();
        $this->actingAs($this->staff('administrator'))->get('/manage/lead-a-group/create')->assertOk();
    }

    public function test_the_list_starts_with_the_drafts_in_the_order_of_a_groups_life_and_filters(): void
    {
        $this->guide('Late draft', ['stage' => 'trouble']);
        $this->guide('Early draft', ['stage' => 'start']);
        $this->guide('Done', ['status' => 'ready', 'reviewed_on' => '2026-12-22']);
        $editor = $this->staff('editor');

        $this->actingAs($editor)->get('/manage/lead-a-group')->assertInertia(fn (Assert $p) => $p->component('lead-a-group-admin/index')->has('guides', 2)
            ->where('guides.0.title', 'Early draft')->where('guides.1.title', 'Late draft')->where('counts.draft', 2)->where('counts.ready', 1));
        $this->actingAs($editor)->get('/manage/lead-a-group?status=ready')->assertInertia(fn (Assert $p) => $p->has('guides', 1)->where('guides.0.title', 'Done'));
        $this->actingAs($editor)->get('/manage/lead-a-group?status=all&stage=trouble&q=late')->assertInertia(fn (Assert $p) => $p->has('guides', 1));
    }

    public function test_a_save_records_the_editor_and_the_reviewer_once(): void
    {
        $one = $this->staff('editor');
        $two = $this->staff('editor');
        $g = $this->guide();

        $this->actingAs($one)->put("/manage/lead-a-group/{$g->id}", $this->form($g, ['status' => 'ready', 'reviewed_on' => '2026-12-20']))->assertRedirect();
        $g->refresh();
        $this->assertSame('ready', $g->status);
        $this->assertSame($one->id, $g->reviewed_by);

        $this->actingAs($two)->put("/manage/lead-a-group/{$g->id}", $this->form($g, ['summary' => 'A new summary.']))->assertRedirect();
        $g->refresh();
        $this->assertSame($two->id, $g->updated_by);
        $this->assertSame($one->id, $g->reviewed_by);

        $this->actingAs($two)->put("/manage/lead-a-group/{$g->id}", $this->form($g, ['status' => 'draft', 'reviewed_on' => '']))->assertRedirect();
        $this->assertNull($g->refresh()->reviewed_by);
        $this->assertNull($g->reviewed_on);
    }

    public function test_a_guide_is_reviewed_only_with_a_date_that_is_not_in_the_future(): void
    {
        $editor = $this->staff('editor');
        $g = $this->guide();

        $this->actingAs($editor)->put("/manage/lead-a-group/{$g->id}", $this->form($g, ['status' => 'ready', 'reviewed_on' => '']))->assertSessionHasErrors('status');
        $this->actingAs($editor)->put("/manage/lead-a-group/{$g->id}", $this->form($g, ['status' => 'draft', 'reviewed_on' => '2026-12-20']))->assertSessionHasErrors('reviewed_on');
        $this->actingAs($editor)->put("/manage/lead-a-group/{$g->id}", $this->form($g, ['status' => 'ready', 'reviewed_on' => now()->addDays(3)->toDateString()]))->assertSessionHasErrors('reviewed_on');
        $this->assertSame('draft', $g->refresh()->status);
    }

    public function test_other_answers_are_checked(): void
    {
        $editor = $this->staff('editor');
        $g = $this->guide();

        $this->actingAs($editor)->put("/manage/lead-a-group/{$g->id}", $this->form($g, ['title' => '', 'stage' => 'nowhere', 'tool' => 'surprise', 'position' => 500, 'body' => '']))
            ->assertSessionHasErrors(['title', 'stage', 'tool', 'position', 'body']);
        $this->actingAs($editor)->put("/manage/lead-a-group/{$g->id}", $this->form($g, ['summary' => str_repeat('x', 401)]))->assertSessionHasErrors('summary');
    }

    public function test_an_added_guide_starts_hidden_with_its_own_slug(): void
    {
        $editor = $this->staff('editor');
        $this->guide('A new idea');

        $this->actingAs($editor)->get('/manage/lead-a-group/create')->assertInertia(fn (Assert $p) => $p->where('review.canPublish', false)->where('values.status', 'draft'));
        $this->actingAs($editor)->post('/manage/lead-a-group', $this->form($this->guide('Other'), ['title' => 'A new idea', 'summary' => 'Another.', 'body' => 'Words.']))->assertRedirect();

        $second = LeaderGuide::where('title', 'A new idea')->orderByDesc('id')->first();
        $this->assertSame('a-new-idea-2', $second->slug);
        $this->assertSame($editor->id, $second->updated_by);
        $this->assertSame('in_progress', $second->review_state);
        $this->assertTrue($second->is_hidden);
    }

    public function test_mark_as_checked_is_not_a_review(): void
    {
        $editor = $this->staff('editor');
        $g = $this->guide();

        $this->actingAs($editor)->post("/manage/lead-a-group/{$g->id}/checked")->assertRedirect();
        $g->refresh();
        $this->assertNotNull($g->checked_on);
        $this->assertSame('draft', $g->status);
        $this->assertNull($g->reviewed_on);
    }
}
