<?php

namespace App\Http\Controllers\Concerns;

use App\Models\User;
use App\Support\Collections\CollectionAccess;
use App\Support\Collections\CollectionFilters;
use App\Support\Collections\Collections;
use App\Support\Collections\Review;
use App\Support\Collections\Revisions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The review actions every staff controller of a curated collection shares: one record's state change, assignment and check, and the bulk
 * actions on selected rows or on everything a filter matches. The controller says which collection it is and how its list is filtered.
 */
trait ReviewsCollection
{
    /** The most records one bulk action changes. */
    private const BULK_LIMIT = 1000;

    abstract protected function collectionKey(): string;

    /** The list's query for the filters in this request (the same one the list screen shows). @return Builder<Model> */
    abstract protected function filteredQuery(Request $request): Builder;

    /** The list's query for a download (used by the export controller, which has already checked the permission). @return Builder<Model> */
    public function exportQuery(Request $request): Builder
    {
        return $this->filteredQuery($request);
    }

    /** One record: a state change, a check, taking or assigning it. */
    public function review(Request $request, int $record): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:'.implode(',', Review::ACTIONS)],
            'note' => ['nullable', 'string', 'max:2000'],
            'assignee_id' => ['nullable', 'integer'],
        ]);
        $model = Collections::get($this->collectionKey())->model::findOrFail($record);
        $assignee = ($data['assignee_id'] ?? null) ? User::find($data['assignee_id']) : null;
        $refusal = Review::apply($model, $data['action'], $request->user(), $data['note'] ?? null, null, $assignee);

        return $refusal ? back()->with('error', $refusal) : back()->with('success', $this->doneMessage($data['action'], $model->recordTitle()));
    }

    /** Selected rows, or everything the filter matches (at most BULK_LIMIT), in one transaction with one batch id. */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:'.implode(',', Review::ACTIONS)],
            'ids' => ['nullable', 'array', 'max:'.self::BULK_LIMIT],
            'ids.*' => ['integer'],
            'all' => ['nullable', 'boolean'],
            'filters' => ['nullable', 'array'],
            'note' => ['nullable', 'string', 'max:2000'],
            'assignee_id' => ['nullable', 'integer'],
        ]);
        $key = $this->collectionKey();
        $model = Collections::get($key)->model;
        if ($request->boolean('all')) {
            $sub = Request::create('/', 'GET', (array) ($data['filters'] ?? []));
            $sub->setUserResolver(fn () => $request->user());
            $query = $this->filteredQuery($sub);
        } else {
            $query = $model::query()->whereIn('id', $data['ids'] ?? []);
        }
        $matched = (clone $query)->count();
        if ($matched === 0) {
            return back()->with('error', 'Nothing was selected.');
        }
        if ($matched > self::BULK_LIMIT) {
            return back()->with('error', "That is {$matched} records. A bulk action changes at most ".self::BULK_LIMIT.' at a time; narrow the filter first.');
        }
        $assignee = ($data['assignee_id'] ?? null) ? User::find($data['assignee_id']) : null;
        $batch = Review::batch();
        $done = 0;
        $skipped = [];
        DB::transaction(function () use ($query, $request, $data, $assignee, $batch, &$done, &$skipped) {
            foreach ($query->orderBy('id')->get() as $record) {
                $refusal = Review::apply($record, $data['action'], $request->user(), $data['note'] ?? null, $batch, $assignee);
                if ($refusal === null) {
                    $done++;
                } else {
                    $skipped[$refusal] = ($skipped[$refusal] ?? 0) + 1;
                }
            }
        });

        $message = ucfirst($this->bulkPhrase($data['action'], $done));
        if ($skipped !== []) {
            arsort($skipped);
            $reasons = collect($skipped)->take(3)->map(fn ($n, $why) => "{$n} — {$why}")->implode('; ');
            $message .= ' '.array_sum($skipped)." skipped ({$reasons}).";
        }

        return back()->with($done > 0 ? 'success' : 'error', $message);
    }

    /**
     * What the list and edit screens need to show the review controls for this person.
     *
     * @return array<string, mixed>
     */
    protected function reviewProps(Request $request): array
    {
        $user = $request->user();
        $key = $this->collectionKey();

        return [
            'key' => $key,
            'label' => Collections::get($key)->label,
            'canPublish' => CollectionAccess::canPublish($user, $key),
            'canExport' => CollectionAccess::canExport($user),
            'states' => CollectionFilters::stateOptions(),
            'attentionOptions' => CollectionFilters::attentionOptions($key),
            'attentionCounts' => CollectionFilters::counts($key, $user),
            'people' => CollectionAccess::canPublish($user, $key) ? $this->assignable($key) : [],
            'notes' => CollectionAccess::notesAudience($key),
            'me' => $user->id,
        ];
    }

    /** @return list<array{id: int, name: string}> */
    private function assignable(string $key): array
    {
        return User::query()
            ->where(fn ($q) => $q->role(CollectionAccess::ADMIN_ROLE)->orWhere(fn ($w) => $w->permission("collection.{$key}.edit")))
            ->orderBy('name')->get(['id', 'name'])->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->all();
    }

    /** What a list row shows of the review state. @return array<string, mixed> */
    protected function reviewRow(Model $record): array
    {
        return [
            'state' => $record->review_state,
            'stateLabel' => $record::STATES[$record->review_state] ?? $record->review_state,
            'assignee' => $record->assignee?->name,
            'assigneeId' => $record->assigned_to,
            'checkedBy' => $record->checker?->name,
        ];
    }

    /** Two editors on one record: the form carries the time the record had when it was opened, and a save made after someone else's is refused. */
    protected function changedSince(Request $request, Model $record): ?string
    {
        $version = $request->input('version');
        if (! is_string($version) || $version === '' || $record->updated_at === null || $record->updated_at->toIso8601String() === $version) {
            return null;
        }
        $who = $record->updated_by ? (User::find($record->updated_by)?->name ?? 'Someone') : 'Someone';
        $when = $record->updated_at->timezone('America/Los_Angeles')->format('M j, Y g:i a');

        return "{$who} saved this record at {$when} PST, after you opened it. Nothing was saved. Reload the page to see their changes, then make yours again.";
    }

    /** Mark-checked and a new record's first history line, shared by the controllers' own save. */
    protected function logSave(Model $record, array $values, Request $request): void
    {
        Revisions::save($record, $values, $request->user());
    }

    private function doneMessage(string $action, string $title): string
    {
        return match ($action) {
            'checked' => "{$title}: marked as checked today.",
            'complete' => "{$title}: marked Complete. It is not public; an administrator will review it.",
            'return' => "{$title}: returned to the editor.",
            'publish' => "{$title}: now Public.",
            'hide' => "{$title}: hidden from the page.",
            'take' => "{$title}: assigned to you.",
            'release' => "{$title}: no longer assigned.",
            'assign' => "{$title}: assigned.",
            default => "{$title}: done.",
        };
    }

    private function bulkPhrase(string $action, int $n): string
    {
        $records = $n === 1 ? '1 record' : "{$n} records";

        return match ($action) {
            'checked' => "marked {$records} as checked.",
            'complete' => "marked {$records} Complete (not public; waiting for review).",
            'return' => "returned {$records} to their editors.",
            'publish' => "made {$records} Public.",
            'hide' => "hid {$records}.",
            'take' => "assigned {$records} to you.",
            'release' => "released {$records}.",
            'assign' => "assigned {$records}.",
            default => "changed {$records}.",
        };
    }
}
