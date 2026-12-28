<?php

namespace App\Http\Controllers\Leaders;

use App\Http\Controllers\Concerns\ReviewsCollection;
use App\Http\Controllers\Controller;
use App\Models\LeaderGuide;
use App\Models\User;
use App\Support\Collections\CollectionAccess;
use App\Support\Collections\CollectionFilters;
use App\Support\Collections\Collections;
use App\Support\Collections\Review;
use App\Support\Collections\Revisions;
use App\Support\Collections\Visibility;
use App\Support\Leaders\LeaderGuideForm;
use App\Support\Leaders\LeaderGuides;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Editors of Lead a Group: the guides behind /lead-a-group. A guide reaches the page only when an administrator makes it Public. */
class LeaderGuideController extends Controller
{
    use ReviewsCollection;

    private const STATUSES = ['draft' => 'To review', 'ready' => 'Reviewed', 'hidden' => 'Hidden', 'all' => 'All'];

    protected function collectionKey(): string
    {
        return 'lead-a-group';
    }

    protected function filteredQuery(Request $request): Builder
    {
        $status = array_key_exists((string) $request->query('status'), self::STATUSES) ? (string) $request->query('status') : 'draft';
        $stage = array_key_exists((string) $request->query('stage'), LeaderGuides::STAGES) ? (string) $request->query('stage') : '';
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 80);
        $like = '%'.addcslashes($q, '%_\\').'%';

        $query = LeaderGuide::query()
            ->when($status === 'draft', fn ($b) => $b->where('status', 'draft')->where('is_hidden', false))
            ->when($status === 'ready', fn ($b) => $b->where('status', 'ready'))
            ->when($status === 'hidden', fn ($b) => $b->where('is_hidden', true))
            ->when($stage !== '', fn ($b) => $b->where('stage', $stage))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('summary', 'like', $like)));

        return CollectionFilters::apply($query, 'lead-a-group', $request, $request->user());
    }

    public function index(Request $request): Response
    {
        $status = array_key_exists((string) $request->query('status'), self::STATUSES) ? (string) $request->query('status') : 'draft';
        $stage = array_key_exists((string) $request->query('stage'), LeaderGuides::STAGES) ? (string) $request->query('stage') : '';
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 80);
        $order = array_flip(array_keys(LeaderGuides::STAGES));

        $guides = $this->filteredQuery($request)->with(['assignee:id,name', 'checker:id,name'])
            ->get()
            ->sortBy(fn (LeaderGuide $g) => sprintf('%02d-%04d', $order[$g->stage] ?? 99, $g->position))
            ->values();

        return Inertia::render('lead-a-group-admin/index', [
            'guides' => $guides->map(fn (LeaderGuide $g) => [
                'id' => $g->id,
                'title' => $g->title,
                'stage' => LeaderGuides::STAGES[$g->stage][0] ?? $g->stage,
                'status' => LeaderGuideForm::STATUSES[$g->status] ?? $g->status,
                'status_key' => $g->status,
                'hidden' => $g->is_hidden,
                'minutes' => LeaderGuides::minutes($g->body),
                'reviewed' => $g->reviewed_on ? $g->reviewed_on->format('M j, Y') : 'Never',
                ...$this->reviewRow($g),
            ])->values(),
            'choices' => [
                'status' => $status, 'stage' => $stage, 'q' => $q,
                'attention' => (string) $request->query('attention', ''), 'state' => (string) $request->query('state', ''),
            ],
            'statuses' => self::STATUSES,
            'options' => LeaderGuideForm::options(),
            'counts' => [
                'draft' => LeaderGuide::where('status', 'draft')->where('is_hidden', false)->count(),
                'ready' => LeaderGuide::where('status', 'ready')->count(),
                'all' => LeaderGuide::count(),
            ],
            'review' => $this->reviewProps($request),
        ]);
    }

    /** A new guide starts hidden and as a draft, so nothing reaches the page until an editor decides. */
    public function create(Request $request): Response
    {
        return Inertia::render('lead-a-group-admin/edit', ['options' => LeaderGuideForm::options(), 'values' => LeaderGuideForm::values(null), 'guide' => null, 'review' => $this->reviewProps($request)]);
    }

    public function edit(Request $request, LeaderGuide $guide, LeaderGuides $guides): Response
    {
        $name = fn (?int $id) => $id ? User::find($id)?->name : null;
        $editor = $name($guide->updated_by);

        return Inertia::render('lead-a-group-admin/edit', [
            'options' => LeaderGuideForm::options(),
            'values' => LeaderGuideForm::values($guide),
            'guide' => [
                'id' => $guide->id,
                'title' => $guide->title,
                'slug' => $guide->slug,
                'onPage' => $guides->shows($guide),
                'saved' => $editor ? "Last saved {$guide->updated_at->timezone('America/Los_Angeles')->format('M j, Y')} by {$editor}." : null,
                'reviewed_by' => $name($guide->reviewed_by),
                'version' => $guide->updated_at?->toIso8601String(),
                ...$this->reviewRow($guide->loadMissing(['assignee:id,name', 'checker:id,name'])),
                'unmet' => Collections::get('lead-a-group')->unmet($guide),
                'blockers' => [],
                'visibility' => Visibility::sentence($guide),
            ],
            'review' => $this->reviewProps($request),
            'history' => Revisions::recent($guide, CollectionAccess::canReadNotes($request->user(), 'lead-a-group')),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $record = LeaderGuideForm::record($this->validated($request));
        $guide = LeaderGuide::create([
            ...$record,
            'slug' => $this->slug($record['title']),
            'reviewed_by' => $record['reviewed_on'] ? $request->user()->id : null,
            'updated_by' => $request->user()->id,
            'review_state' => 'in_progress',
        ]);
        Revisions::record($guide, 'created', $request->user());

        return redirect()->route('lead.manage.edit', $guide)->with('success', 'Added. It is In progress and is not on the page. Mark it Complete when it is ready for an administrator to review.');
    }

    public function update(Request $request, LeaderGuide $guide): RedirectResponse
    {
        $record = LeaderGuideForm::record($this->validated($request));
        // The editor who first records or changes a review is the one named as the reviewer.
        $changed = ($record['reviewed_on'] ?? null) !== $guide->reviewed_on?->format('Y-m-d');
        if ($stale = $this->changedSince($request, $guide)) {
            return back()->withInput()->with('error', $stale);
        }
        $saved = Revisions::save($guide, [
            ...$record,
            'reviewed_by' => $record['reviewed_on'] === null ? null : ($changed ? $request->user()->id : $guide->reviewed_by),
            'updated_by' => $request->user()->id,
        ], $request->user());

        return redirect()->route('lead.manage.edit', $guide)->with('success', $saved ? 'Saved.' : 'Nothing had changed.');
    }

    /** For when the guide was read again and nothing changed. It is not a review. */
    public function checked(Request $request, LeaderGuide $guide): RedirectResponse
    {
        $refusal = Review::apply($guide, 'checked', $request->user());

        return $refusal ? back()->with('error', $refusal) : back()->with('success', "{$guide->title}: marked as checked today.");
    }

    /** @return array<string, mixed> A guide is reviewed only with a review date. */
    private function validated(Request $request): array
    {
        $validator = Validator::make($request->all(), LeaderGuideForm::rules(), LeaderGuideForm::messages());
        $validator->after(function ($v) use ($request) {
            $on = $request->filled('reviewed_on');
            if ($request->input('status') === 'ready' && ! $on) {
                $v->errors()->add('status', 'A guide is reviewed only with the date of the review. Fill in the date, or choose Draft.');
            } elseif ($on && $request->input('status') !== 'ready') {
                $v->errors()->add('reviewed_on', 'Clear the date, or choose Reviewed by an editor.');
            }
        });

        return $validator->validate();
    }

    private function slug(string $title): string
    {
        $base = Str::limit(Str::slug($title) ?: 'guide', 110, '');
        $slug = $base;
        for ($n = 2; LeaderGuide::where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }
}
