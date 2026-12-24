<?php

namespace Tests\Feature\Collections;

use App\Models\Outing;
use App\Models\RecordRevision;
use App\Support\Outdoors\OutingForm;

/** In progress, Complete, Returned, Public and Hidden: who may move a record between them, and what each state shows visitors. */
class ReviewWorkflowTest extends CollectionTestCase
{
    public function test_an_editor_marks_a_record_complete_and_that_does_not_make_it_public(): void
    {
        $o = $this->readyOuting();
        $editor = $this->person('editor');

        $this->actingAs($editor)->post("/manage/outdoors/{$o->id}/review", ['action' => 'complete', 'note' => 'Checked with the county.'])->assertSessionHas('success');

        $o->refresh();
        $this->assertSame('complete', $o->review_state);
        $this->assertTrue($o->is_hidden);
        $this->get('/outdoors/ready-park')->assertNotFound();
        $this->assertSame('Checked with the county.', RecordRevision::where('record_id', $o->id)->where('action', 'state')->value('note'));
    }

    public function test_complete_is_refused_with_the_missing_items_listed(): void
    {
        $o = $this->outing();

        $this->actingAs($this->person('editor'))->post("/manage/outdoors/{$o->id}/review", ['action' => 'complete'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'visitor wording') && str_contains($m, 'confirmed') && str_contains($m, 'source'));
        $this->assertSame('in_progress', $o->fresh()->review_state);
    }

    public function test_only_an_administrator_makes_a_record_public_returns_or_hides_it(): void
    {
        $o = $this->readyOuting();
        $editor = $this->collectionEditor(['outdoors']);
        $administrator = $this->person('administrator');
        $this->actingAs($editor)->post("/manage/outdoors/{$o->id}/review", ['action' => 'complete'])->assertSessionHas('success');

        foreach (['publish', 'return', 'hide'] as $action) {
            $this->actingAs($editor)->post("/manage/outdoors/{$o->id}/review", ['action' => $action, 'note' => 'x'])->assertSessionHas('error');
        }
        $this->assertSame('complete', $o->fresh()->review_state);

        $this->actingAs($administrator)->post("/manage/outdoors/{$o->id}/review", ['action' => 'return'])->assertSessionHas('error');
        $this->actingAs($administrator)->post("/manage/outdoors/{$o->id}/review", ['action' => 'return', 'note' => 'Wrong hours.'])->assertSessionHas('success');
        $this->assertSame('returned', $o->fresh()->review_state);

        $this->actingAs($administrator)->post("/manage/outdoors/{$o->id}/review", ['action' => 'publish'])->assertSessionHas('success');
        $o->refresh();
        $this->assertSame('public', $o->review_state);
        $this->assertFalse($o->is_hidden);
        $this->assertSame($administrator->id, $o->published_by);
        $this->get('/outdoors/ready-park')->assertOk();

        $this->actingAs($administrator)->post("/manage/outdoors/{$o->id}/review", ['action' => 'hide'])->assertSessionHas('success');
        $this->assertSame('hidden', $o->fresh()->review_state);
        $this->get('/outdoors/ready-park')->assertNotFound();
    }

    public function test_a_place_on_hold_cannot_be_made_public(): void
    {
        $o = $this->outing('Held Place', ['access' => 'hold']);

        $this->actingAs($this->person('administrator'))->post("/manage/outdoors/{$o->id}/review", ['action' => 'publish'])->assertSessionHas('error');
        $this->assertTrue($o->fresh()->is_hidden);
    }

    public function test_an_edit_to_a_public_record_keeps_it_public_and_lists_it_as_changed_since_public(): void
    {
        $o = $this->readyOuting();
        $administrator = $this->person('administrator');
        $editor = $this->person('editor');
        $this->actingAs($administrator)->post("/manage/outdoors/{$o->id}/review", ['action' => 'publish']);

        $this->travel(1)->minute();
        $form = [...OutingForm::values($o->fresh()), 'summary' => 'A park with a larger lake.'];
        $this->actingAs($editor)->put("/manage/outdoors/{$o->id}", $form)->assertSessionHas('success');

        $this->assertSame('public', $o->fresh()->review_state);
        $this->actingAs($editor)->get('/manage/outdoors?status=all&attention=changed_since_public')->assertInertia(fn ($p) => $p->has('outings', 1));
    }

    public function test_the_edit_screen_names_the_state_who_has_it_and_what_is_missing(): void
    {
        $o = $this->outing();

        $this->actingAs($this->person('editor'))->get("/manage/outdoors/{$o->id}")->assertInertia(fn ($p) => $p->where('outing.state', 'in_progress')
            ->where('outing.stateLabel', 'In progress')->has('outing.unmet', 3)->where('review.canPublish', false));
    }

    public function test_taking_a_record_assigns_it_and_an_editor_cannot_take_one_someone_else_holds(): void
    {
        $o = $this->outing();
        $first = $this->person('editor');
        $second = $this->person('editor');

        $this->actingAs($first)->post("/manage/outdoors/{$o->id}/review", ['action' => 'take'])->assertSessionHas('success');
        $this->assertSame($first->id, $o->fresh()->assigned_to);
        $this->actingAs($second)->post("/manage/outdoors/{$o->id}/review", ['action' => 'take'])->assertSessionHas('error');

        $administrator = $this->person('administrator');
        $this->actingAs($administrator)->post("/manage/outdoors/{$o->id}/review", ['action' => 'assign', 'assignee_id' => $second->id])->assertSessionHas('success');
        $this->assertSame($second->id, $o->fresh()->assigned_to);
        $this->actingAs($administrator)->post("/manage/outdoors/{$o->id}/review", ['action' => 'assign', 'assignee_id' => $this->person('resident')->id])->assertSessionHas('error');
    }

    public function test_code_that_sets_the_old_hidden_flag_alone_still_leaves_the_state_in_step(): void
    {
        $o = $this->outing('Old Way', ['is_hidden' => false]);
        $this->assertSame('public', $o->review_state);

        $o->update(['is_hidden' => true]);
        $this->assertSame('hidden', $o->fresh()->review_state);
        $this->assertSame(0, Outing::where('is_hidden', false)->count());
    }
}
