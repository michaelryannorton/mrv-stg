<?php

namespace Tests\Feature\Collections;

use App\Models\Outing;
use App\Models\RecordRevision;
use App\Support\Collections\FileUpdate;
use App\Support\Collections\ImportedRecord;
use App\Support\Outdoors\OutingForm;

/** The edit history, the warning when two people edit one record, and updating records from a file without undoing anyone's work. */
class HistoryAndUpdateTest extends CollectionTestCase
{
    public function test_a_save_writes_one_history_line_with_the_changed_fields_and_nothing_when_nothing_changed(): void
    {
        $o = $this->outing();
        $editor = $this->person('editor');
        $form = [...OutingForm::values($o), 'summary' => 'New wording.', 'internal_notes' => 'A note.'];

        $this->actingAs($editor)->put("/manage/outdoors/{$o->id}", $form)->assertSessionHas('success');

        $line = RecordRevision::where('record_id', $o->id)->where('action', 'updated')->firstOrFail();
        $this->assertSame($editor->id, $line->user_id);
        $this->assertSame([null, 'New wording.'], $line->changes['summary']);
        $this->assertArrayHasKey('internal_notes', $line->changes);
        $this->assertArrayNotHasKey('name', $line->changes);

        $this->actingAs($editor)->put("/manage/outdoors/{$o->id}", [...OutingForm::values($o->fresh())])->assertSessionHas('success', 'Nothing had changed.');
        $this->assertSame(1, RecordRevision::where('record_id', $o->id)->where('action', 'updated')->count());
    }

    public function test_the_edit_screen_lists_the_history_newest_first(): void
    {
        $o = $this->outing();
        $editor = $this->person('editor');
        $this->actingAs($editor)->put("/manage/outdoors/{$o->id}", [...OutingForm::values($o), 'summary' => 'One.']);
        $this->actingAs($editor)->post("/manage/outdoors/{$o->id}/checked");

        $this->actingAs($editor)->get("/manage/outdoors/{$o->id}")->assertInertia(fn ($p) => $p->has('history', 2)->where('history.0.action', 'checked')
            ->where('history.1.action', 'updated')->where('history.1.changes.0.field', 'summary')->where('history.1.who', $editor->name));
    }

    public function test_a_save_made_after_someone_elses_is_refused_and_names_them(): void
    {
        $o = $this->outing();
        $first = $this->person('editor');
        $second = $this->person('editor');
        $opened = $o->fresh()->updated_at->toIso8601String();

        $this->travel(2)->minutes();
        $this->actingAs($first)->put("/manage/outdoors/{$o->id}", [...OutingForm::values($o), 'summary' => 'First.', 'version' => $opened])->assertSessionHas('success');
        $this->actingAs($second)->put("/manage/outdoors/{$o->id}", [...OutingForm::values($o), 'summary' => 'Second.', 'version' => $opened])
            ->assertSessionHas('error', fn ($m) => str_contains($m, $first->name) && str_contains($m, 'Nothing was saved'));

        $this->assertSame('First.', $o->fresh()->summary);
    }

    public function test_an_update_from_a_file_changes_untouched_fields_keeps_edited_ones_and_lists_the_conflicts(): void
    {
        $a = Outing::create($this->imported('VV1', ['cost_note' => 'Free', 'access_note' => 'Gate at 8.']));
        $this->actingAs($this->person('editor'))->put("/manage/outdoors/{$a->id}", [...OutingForm::values($a), 'access_note' => 'Gate at 9 (called).']);

        $rows = [['source_id' => 'VV1', 'cost_note' => '$5', 'access_note' => 'Gate at 7.'], ['source_id' => 'VV2', 'cost_note' => 'x']];
        $recordFor = fn (array $row) => array_diff_key($row, ['source_id' => 1]);

        $dry = FileUpdate::run('outdoors', $rows, $recordFor, 'source_id', false);
        $this->assertSame('Free', $a->fresh()->cost_note, 'a dry run writes nothing');
        $this->assertSame(['VV2'], $dry['missing']);
        $this->assertSame([['id' => 'VV1', 'fields' => ['cost_note']]], $dry['updated']);
        $this->assertSame('access_note', $dry['conflicts'][0]['field']);

        $done = FileUpdate::run('outdoors', $rows, $recordFor, 'source_id', true, $this->person('administrator'));
        $a->refresh();
        $this->assertSame('$5', $a->cost_note);
        $this->assertSame('Gate at 9 (called).', $a->access_note);
        $this->assertCount(1, $done['updated']);
        $this->assertSame('file_update', RecordRevision::where('record_id', $a->id)->latest('id')->value('action'));
        $this->assertSame('$5', $a->import_snapshot['cost_note']);
    }

    public function test_a_record_with_no_snapshot_is_only_filled_where_empty_and_a_blank_in_the_file_never_blanks_a_field(): void
    {
        $o = $this->outing('Old', ['summary' => 'Ours.', 'cost_note' => '']);
        $report = FileUpdate::run('outdoors', [['source_id' => $o->source_id, 'summary' => 'Theirs.', 'cost_note' => 'Free', 'access_note' => '']], fn ($r) => array_diff_key($r, ['source_id' => 1]), 'source_id', true);

        $o->refresh();
        $this->assertSame('Ours.', $o->summary);
        $this->assertSame('Free', $o->cost_note);
        $this->assertSame('summary', $report['conflicts'][0]['field']);
    }

    public function test_the_command_is_a_dry_run_unless_apply_is_given(): void
    {
        $this->artisan('outings:import')->assertSuccessful();
        $this->artisan('collections:update', ['collection' => 'outdoors'])->expectsOutputToContain('Nothing was written')->assertSuccessful();
        $this->artisan('collections:update', ['collection' => 'nowhere'])->assertFailed();
    }

    /** @return array<string, mixed> */
    private function imported(string $id, array $fields): array
    {
        $base = ['source_id' => $id, 'slug' => strtolower($id), 'name' => "Place {$id}", 'locality' => 'X', 'region' => 'Y', 'reach' => 'local', 'kind' => 'Park', 'access' => 'listed', 'activities' => []];

        return ImportedRecord::stamp([...$base, ...$fields], true);
    }
}
