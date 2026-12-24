<?php

namespace Tests\Feature\Collections;

use App\Models\Outing;
use App\Models\RecordRevision;
use App\Support\Collections\CollectionFilters;
use App\Support\Outdoors\OutingAttention;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Bulk actions on selected rows or on everything a filter matches, and the attention filters that feed them. */
class BulkAndFilterTest extends CollectionTestCase
{
    public function test_selected_records_are_marked_checked_in_one_batch_with_a_history_line_each(): void
    {
        $a = $this->outing('Alpha');
        $b = $this->outing('Beta');
        $c = $this->outing('Gamma');
        $editor = $this->person('editor');

        $this->actingAs($editor)->post('/manage/outdoors/bulk', ['action' => 'checked', 'ids' => [$a->id, $b->id]])
            ->assertSessionHas('success', 'Marked 2 records as checked.');

        $this->assertNotNull($a->fresh()->checked_on);
        $this->assertSame($editor->id, $b->fresh()->checked_by);
        $this->assertNull($c->fresh()->checked_on);
        $lines = RecordRevision::where('action', 'checked')->get();
        $this->assertCount(2, $lines);
        $this->assertSame(1, $lines->pluck('batch_id')->unique()->count());
    }

    public function test_all_that_match_the_filter_are_changed_and_the_filter_is_run_again_on_the_server(): void
    {
        foreach (['A', 'B', 'C'] as $name) {
            $this->outing("Never {$name}");
        }
        $this->outing('Checked', ['checked_on' => now()->toDateString()]);
        $editor = $this->person('editor');

        $this->actingAs($editor)->post('/manage/outdoors/bulk', ['action' => 'take', 'all' => true, 'filters' => ['status' => 'all', 'attention' => 'never_checked']])
            ->assertSessionHas('success', 'Assigned 3 records to you.');

        $this->assertSame(3, Outing::where('assigned_to', $editor->id)->count());
        $this->assertNull(Outing::where('name', 'Checked')->value('assigned_to'));
    }

    public function test_a_bulk_action_changes_at_most_one_thousand_and_says_to_narrow_the_filter(): void
    {
        $rows = [];
        for ($i = 1; $i <= 1001; $i++) {
            $rows[] = ['source_id' => "B{$i}", 'slug' => "b-{$i}", 'name' => "Bulk {$i}", 'locality' => 'X', 'region' => 'Y', 'reach' => 'local', 'kind' => 'Park', 'access' => 'listed', 'activities' => '[]', 'sources' => '[]', 'related' => '[]', 'review_state' => 'in_progress', 'is_hidden' => 1];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('outings')->insert($chunk);
        }

        $this->actingAs($this->person('editor'))->post('/manage/outdoors/bulk', ['action' => 'checked', 'all' => true, 'filters' => ['status' => 'all']])
            ->assertSessionHas('error', fn ($m) => str_contains($m, '1001') && str_contains($m, '1000'));
        $this->assertSame(0, Outing::whereNotNull('checked_on')->count());
    }

    public function test_records_the_person_may_not_change_are_skipped_and_the_reason_is_given(): void
    {
        $ready = $this->readyOuting();
        $notReady = $this->outing('Not Ready');
        $editor = $this->person('editor');

        $this->actingAs($editor)->post('/manage/outdoors/bulk', ['action' => 'complete', 'ids' => [$ready->id, $notReady->id]])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Marked 1 record Complete') && str_contains($m, '1 skipped'));
        $this->assertSame('complete', $ready->fresh()->review_state);
        $this->assertSame('in_progress', $notReady->fresh()->review_state);

        $this->actingAs($editor)->post('/manage/outdoors/bulk', ['action' => 'publish', 'ids' => [$ready->id]])->assertSessionHas('error', fn ($m) => str_contains($m, 'Only an administrator'));
        $this->assertTrue($ready->fresh()->is_hidden);
    }

    public function test_an_administrator_publishes_many_complete_records_in_one_action(): void
    {
        $ids = [];
        foreach (range(1, 5) as $n) {
            $ids[] = $this->readyOuting("Ready {$n}")->id;
        }
        $this->actingAs($this->person('editor'))->post('/manage/outdoors/bulk', ['action' => 'complete', 'ids' => $ids])->assertSessionHas('success');

        $this->actingAs($this->person('administrator'))->post('/manage/outdoors/bulk', ['action' => 'publish', 'all' => true, 'filters' => ['status' => 'all', 'state' => 'complete']])
            ->assertSessionHas('success', 'Made 5 records Public.');
        $this->assertSame(5, Outing::where('review_state', 'public')->where('is_hidden', false)->count());
    }

    public function test_every_attention_choice_matches_the_reasons_printed_beside_the_record(): void
    {
        $never = $this->outing('Never checked');
        $stale = $this->outing('Stale', ['checked_on' => now()->subDays(120)->toDateString(), 'summary' => 'Words.', 'confirmed_on' => '2026-01-01']);
        $fresh = $this->outing('Fresh', ['checked_on' => now()->toDateString(), 'summary' => 'Words.', 'confirmed_on' => '2026-12-01']);
        $request = fn (string $attention) => Request::create('/', 'GET', ['attention' => $attention]);
        $names = fn (string $attention) => CollectionFilters::apply(Outing::query(), 'outdoors', $request($attention))->orderBy('name')->pluck('name')->all();
        $hasReason = fn (string $reason) => Outing::orderBy('name')->get()->filter(fn (Outing $o) => in_array($reason, OutingAttention::reasons($o), true))->pluck('name')->all();

        $this->assertSame($hasReason('Never checked'), $names('never_checked'));
        $this->assertSame($hasReason('Not checked for 90 days'), $names('stale'));
        $this->assertSame($hasReason('No visitor wording'), $names('no_wording'));
        $this->assertSame(['Fresh', 'Stale'], array_values(array_diff(Outing::orderBy('name')->pluck('name')->all(), $names('unconfirmed'))));
        $this->assertSame(['Never checked'], $names('never_checked'));
        $this->assertSame(['Stale'], $names('stale'));
    }

    public function test_the_list_sends_the_counts_for_each_choice_and_the_filters_by_state_and_assignment_work(): void
    {
        $editor = $this->person('editor');
        $this->outing('One', ['assigned_to' => $editor->id]);
        $this->readyOuting('Two');
        $this->actingAs($editor)->post('/manage/outdoors/bulk', ['action' => 'complete', 'ids' => [Outing::where('name', 'Two')->value('id')]]);

        $this->actingAs($editor)->get('/manage/outdoors?status=all')->assertInertia(fn ($p) => $p->where('review.attentionCounts.mine', 1)
            ->where('review.attentionCounts.awaiting_review', 1)->where('review.attentionCounts.unassigned', 1)->has('review.attentionOptions'));
        $this->actingAs($editor)->get('/manage/outdoors?status=all&attention=mine')->assertInertia(fn ($p) => $p->has('outings', 1)->where('outings.0.name', 'One'));
        $this->actingAs($editor)->get('/manage/outdoors?status=all&state=complete')->assertInertia(fn ($p) => $p->has('outings', 1)->where('outings.0.name', 'Two'));
    }

    public function test_the_other_three_collections_take_the_same_bulk_actions(): void
    {
        $editor = $this->person('editor');
        $gallery = $this->gallery();
        $guide = $this->guide();
        $help = $this->help();

        foreach ([['galleries', $gallery], ['lead-a-group', $guide], ['find-help', $help]] as [$key, $record]) {
            $this->actingAs($editor)->post("/manage/{$key}/bulk", ['action' => 'checked', 'ids' => [$record->id]])->assertSessionHas('success');
            $this->assertNotNull($record->fresh()->checked_on, $key);
            $this->actingAs($editor)->get("/manage/{$key}?status=all&attention=never_checked")->assertOk();
        }
    }
}
