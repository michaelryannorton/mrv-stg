<?php

namespace App\Http\Controllers\FindHelp;

use App\Http\Controllers\Concerns\ReviewsCollection;
use App\Http\Controllers\Controller;
use App\Models\HelpReport;
use App\Models\HelpResource;
use App\Models\User;
use App\Support\Collections\CollectionAccess;
use App\Support\Collections\CollectionFilters;
use App\Support\Collections\Collections;
use App\Support\Collections\Review;
use App\Support\Collections\Revisions;
use App\Support\Collections\Visibility;
use App\Support\FindHelp\HelpAttention;
use App\Support\FindHelp\HelpCategories;
use App\Support\FindHelp\HelpDirectory;
use App\Support\FindHelp\HelpForm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Editors of Find Help: the records behind /find-help. A record reaches the page only when an administrator makes it Public. */
class HelpResourceController extends Controller
{
    use ReviewsCollection;

    private const PER_PAGE = 40;

    /** The choices on the list, as they come in the address. */
    private const STATUSES = [
        'queue' => 'To confirm, in the order to do them', 'ready' => 'Confirmed', 'hold' => 'On hold or closed', 'hidden' => 'Hidden', 'all' => 'All',
    ];

    protected function collectionKey(): string
    {
        return 'find-help';
    }

    protected function filteredQuery(Request $request): Builder
    {
        $status = array_key_exists((string) $request->query('status'), self::STATUSES) ? (string) $request->query('status') : 'queue';
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 80);
        $need = (string) $request->query('need', '');
        $need = in_array($need, array_column(HelpCategories::tree(), 'id'), true) ? $need : '';
        $area = array_key_exists((string) $request->query('area'), HelpDirectory::AREAS) ? (string) $request->query('area') : '';
        $like = '%'.addcslashes($q, '%_\\').'%';

        $query = HelpResource::query()
            ->when($status === 'queue', fn ($b) => $b->where('status', 'pending')->where('is_hidden', false)->orderBy('queue_rank'))
            ->when($status === 'ready', fn ($b) => $b->where('status', 'ready'))
            ->when($status === 'hold', fn ($b) => $b->whereIn('status', ['hold', 'closed']))
            ->when($status === 'hidden', fn ($b) => $b->where('is_hidden', true))
            // The categories column is a JSON list of ids; a group matches the ids that start with it (FOOD, FOOD.PANTRY).
            ->when($need !== '', fn ($b) => $b->where(fn ($w) => $w->where('categories', 'like', '%"'.$need.'"%')->orWhere('categories', 'like', '%"'.$need.'.%')))
            ->when($area !== '', fn ($b) => $b->where('areas', 'like', '%"'.$area.'"%'))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('organization', 'like', $like)->orWhere('source_id', $q)));

        return CollectionFilters::apply($query, 'find-help', $request, $request->user());
    }

    public function index(Request $request): Response
    {
        $status = array_key_exists((string) $request->query('status'), self::STATUSES) ? (string) $request->query('status') : 'queue';
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 80);
        $need = (string) $request->query('need', '');
        $need = in_array($need, array_column(HelpCategories::tree(), 'id'), true) ? $need : '';
        $area = array_key_exists((string) $request->query('area'), HelpDirectory::AREAS) ? (string) $request->query('area') : '';

        $page = $this->filteredQuery($request)->with(['assignee:id,name', 'checker:id,name'])->orderBy('name')->paginate(self::PER_PAGE)->withQueryString();

        return Inertia::render('find-help-admin/index', [
            'resources' => $page->getCollection()->map(fn (HelpResource $r) => [
                'id' => $r->id,
                'name' => $r->name,
                'source_id' => $r->source_id,
                'status' => HelpForm::STATUSES[$r->status] ?? $r->status,
                'status_key' => $r->status,
                'priority' => $r->priority,
                'scope' => HelpDirectory::SCOPES[$r->scope] ?? $r->scope,
                'needs' => array_values(array_unique(array_filter(array_map(fn ($id) => HelpCategories::label(explode('.', (string) $id)[0]), $r->categories ?? [])))),
                'hidden' => $r->is_hidden,
                'confirmed' => $r->confirmed_on ? $r->confirmed_on->format('M j, Y') : 'Never',
                'attention' => HelpAttention::reasons($r),
                ...$this->reviewRow($r),
            ])->values(),
            'page' => ['current' => $page->currentPage(), 'last' => $page->lastPage(), 'total' => $page->total()],
            'choices' => [
                'status' => $status, 'q' => $q, 'need' => $need, 'area' => $area,
                'attention' => (string) $request->query('attention', ''), 'state' => (string) $request->query('state', ''),
            ],
            'statuses' => self::STATUSES,
            'options' => HelpForm::options(),
            'counts' => [
                'pending' => HelpResource::where('status', 'pending')->where('is_hidden', false)->count(),
                'ready' => HelpResource::where('status', 'ready')->count(),
                'hold' => HelpResource::whereIn('status', ['hold', 'closed'])->count(),
                'all' => HelpResource::count(),
                'notes' => HelpReport::where('status', 'open')->count(),
            ],
            'review' => $this->reviewProps($request),
        ]);
    }

    /** A new record starts hidden and listed (not confirmed), so nothing reaches the page until an editor decides. */
    public function create(Request $request): Response
    {
        return Inertia::render('find-help-admin/edit', [
            'options' => HelpForm::options(),
            'values' => HelpForm::values(null),
            'resource' => null,
            'review' => $this->reviewProps($request),
        ]);
    }

    public function edit(Request $request, HelpResource $resource, HelpDirectory $directory): Response
    {
        $names = fn (?int $id) => $id ? User::find($id)?->name : null;
        $editor = $names($resource->updated_by);
        $confirmer = $names($resource->confirmed_by);
        $others = HelpResource::whereIn('source_id', array_column($resource->related ?? [], 'id'))->get(['id', 'source_id', 'name'])->keyBy('source_id');

        return Inertia::render('find-help-admin/edit', [
            'options' => HelpForm::options(),
            'values' => HelpForm::values($resource),
            'resource' => [
                'id' => $resource->id,
                'name' => $resource->name,
                'slug' => $resource->slug,
                'source_id' => $resource->source_id,
                'onPage' => $directory->shows($resource),
                'evidence' => $resource->evidence ?? [],
                'editorial_note' => $resource->editorial_note,
                'related' => collect($resource->related ?? [])->map(fn (array $row) => [
                    'source_id' => $row['id'], 'reason' => $row['reason'],
                    'id' => $others[$row['id']]->id ?? null, 'name' => $others[$row['id']]->name ?? $row['id'],
                ])->values(),
                'saved' => $editor ? "Last saved {$resource->updated_at->timezone('America/Los_Angeles')->format('M j, Y')} by {$editor}." : null,
                'confirmed_by' => $confirmer,
                'version' => $resource->updated_at?->toIso8601String(),
                ...$this->reviewRow($resource->loadMissing(['assignee:id,name', 'checker:id,name'])),
                'unmet' => Collections::get('find-help')->unmet($resource),
                'blockers' => Collections::get('find-help')->blockers($resource),
                'visibility' => Visibility::sentence($resource),
            ],
            'review' => $this->reviewProps($request),
            'history' => Revisions::recent($resource, CollectionAccess::canReadNotes($request->user(), 'find-help')),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $record = HelpForm::record($data);
        $resource = HelpResource::create([
            ...$record,
            'source_id' => $this->nextSourceId(),
            'slug' => $this->slug($record['name']),
            'confirmed_by' => $record['confirmed_on'] ? $request->user()->id : null,
            'updated_by' => $request->user()->id,
            'review_state' => 'in_progress',
        ]);
        Revisions::record($resource, 'created', $request->user());

        return redirect()->route('findhelp.manage.edit', $resource)->with('success', 'Added. It is In progress and is not on the page. Mark it Complete when it is ready for an administrator to review.');
    }

    public function update(Request $request, HelpResource $resource): RedirectResponse
    {
        $data = $this->validated($request);
        $record = HelpForm::record($data);
        // The editor who first records or changes a confirmation is the one named as confirming it.
        $changed = ($record['confirmed_on'] ?? null) !== ($resource->confirmed_on?->format('Y-m-d')) || $record['confirmed_method'] !== $resource->confirmed_method;
        if ($stale = $this->changedSince($request, $resource)) {
            return back()->withInput()->with('error', $stale);
        }
        $saved = Revisions::save($resource, [
            ...$record,
            'confirmed_by' => $record['confirmed_on'] === null ? null : ($changed ? $request->user()->id : $resource->confirmed_by),
            'updated_by' => $request->user()->id,
        ], $request->user());

        return redirect()->route('findhelp.manage.edit', $resource)->with('success', $saved ? 'Saved.' : 'Nothing had changed.');
    }

    /** For when the listing was looked at again and nothing changed. It is not a confirmation with the provider. */
    public function checked(Request $request, HelpResource $resource): RedirectResponse
    {
        $refusal = Review::apply($resource, 'checked', $request->user());

        return $refusal ? back()->with('error', $refusal) : back()->with('success', "{$resource->name}: marked as checked today.");
    }

    /**
     * The form's answers, checked. A record is ready only with a confirmation date and the way it was confirmed, and a
     * confirmation needs both. Its date cannot be in the future.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $request->merge(HelpForm::withSchemes($request->only('sources', 'cta_url')));
        $validator = Validator::make($request->all(), HelpForm::rules(), HelpForm::messages());
        $validator->after(function ($v) use ($request) {
            $on = $request->filled('confirmed_on');
            $method = $request->filled('confirmed_method');
            if ($request->input('status') === 'ready' && ! ($on && $method)) {
                $v->errors()->add('status', 'A record is confirmed only with the date and the way it was confirmed. Fill in both, or choose another status.');
            } elseif ($on xor $method) {
                $v->errors()->add($on ? 'confirmed_method' : 'confirmed_on', 'Give both the date and the way it was confirmed, or neither.');
            }
            if ($request->input('status') === 'ready' && ! $request->filled('phone') && ! $request->filled('cta_url')) {
                $v->errors()->add('phone', 'A confirmed record needs a phone number or a web address for the provider.');
            }
        });

        return $validator->validate();
    }

    /** Records added here are numbered MRV-H001 and up, apart from the research records (HD-001 and up). */
    private function nextSourceId(): string
    {
        $last = HelpResource::where('source_id', 'like', 'MRV-H%')->pluck('source_id')->map(fn (string $id) => (int) substr($id, 5))->max() ?? 0;

        return 'MRV-H'.str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT);
    }

    private function slug(string $name): string
    {
        $base = Str::limit(Str::slug($name) ?: 'help', 110, '');
        $slug = $base;
        for ($n = 2; HelpResource::where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }
}
