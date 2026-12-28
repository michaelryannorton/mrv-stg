<?php

namespace App\Http\Controllers\Arts;

use App\Http\Controllers\Concerns\ReviewsCollection;
use App\Http\Controllers\Controller;
use App\Models\Artist;
use App\Models\ArtPicture;
use App\Models\Artwork;
use App\Support\Art\ArtworkAttention;
use App\Support\ArtForm;
use App\Support\Collections\CollectionAccess;
use App\Support\Collections\CollectionFilters;
use App\Support\Collections\Collections;
use App\Support\Collections\Review;
use App\Support\Collections\Revisions;
use App\Support\Collections\Visibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Editors of Public Art: the artworks. A work reaches the pages only when an administrator makes it Public; nothing is deleted here.
 * Whether a work is withheld (shown only while the site is invite-only) is a separate setting that only an administrator changes.
 */
class ArtworkController extends Controller
{
    use ReviewsCollection;

    private const PER_PAGE = 40;

    /** The choices on the list, as they come in the address. */
    private const STATUSES = ['all' => 'All', 'shown' => 'Shown on the pages', 'hidden' => 'Not shown', 'withheld' => 'Withheld'];

    private const TEXT_FIELDS = [
        'subtype' => 150, 'venue' => 200, 'address' => 250, 'access' => 150, 'access_notes' => 500, 'setting' => 80, 'year' => 20,
        'materials' => 250, 'dimensions' => 200, 'credit' => 200, 'program' => 200, 'commissioned_by' => 250, 'hosted_by' => 200,
        'funded_by' => 250,
    ];

    protected function collectionKey(): string
    {
        return 'public-art';
    }

    protected function filteredQuery(Request $request): Builder
    {
        $status = array_key_exists((string) $request->query('status'), self::STATUSES) ? (string) $request->query('status') : 'all';
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 80);
        $town = mb_substr(trim((string) $request->query('town', '')), 0, 80);
        $type = in_array((string) $request->query('type'), Artwork::TYPES, true) ? (string) $request->query('type') : '';

        $query = Collections::get('public-art')->query()
            ->when($status === 'shown', fn ($b) => $b->where('is_hidden', false))
            ->when($status === 'hidden', fn ($b) => $b->where('is_hidden', true))
            ->when($status === 'withheld', fn ($b) => $b->where('is_withheld', true))
            ->when($town !== '', fn ($b) => $b->where('town', $town))
            ->when($type !== '', fn ($b) => $b->where('type', $type))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('title', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('town', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('code', $q)));

        return CollectionFilters::apply($query, 'public-art', $request, $request->user());
    }

    public function index(Request $request): Response
    {
        $status = array_key_exists((string) $request->query('status'), self::STATUSES) ? (string) $request->query('status') : 'all';
        $page = $this->filteredQuery($request)->with(['pictures', 'artists:artists.id,name', 'assignee:id,name', 'checker:id,name'])->orderBy('title')->paginate(self::PER_PAGE)->withQueryString();
        $all = Collections::get('public-art')->query();

        return Inertia::render('arts/artworks/index', [
            'artworks' => $page->getCollection()->map(fn (Artwork $work) => [
                'id' => $work->id,
                'code' => $work->code,
                'title' => $work->title,
                'town' => $work->town,
                'type' => $work->type,
                'artists' => $work->artists->pluck('name')->implode(', ') ?: $work->credit,
                'pictures' => $work->pictures->count(),
                'attention' => ArtworkAttention::reasons($work),
                'hidden' => $work->is_hidden,
                'withheld' => $work->is_withheld,
                'checked' => $work->checked_on ? $work->checked_on->format('M j, Y') : 'Never',
                ...$this->reviewRow($work),
            ])->values(),
            'page' => ['current' => $page->currentPage(), 'last' => $page->lastPage(), 'total' => $page->total()],
            'choices' => [
                'status' => $status, 'q' => mb_substr(trim((string) $request->query('q', '')), 0, 80), 'town' => (string) $request->query('town', ''),
                'type' => (string) $request->query('type', ''), 'attention' => (string) $request->query('attention', ''), 'state' => (string) $request->query('state', ''),
            ],
            'statuses' => self::STATUSES,
            'types' => Artwork::TYPES,
            'towns' => Artwork::distinct()->orderBy('town')->pluck('town'),
            'counts' => ['shown' => (clone $all)->where('is_hidden', false)->count(), 'all' => (clone $all)->count()],
            'review' => $this->reviewProps($request),
        ]);
    }

    /** For when the details were confirmed and nothing changed. */
    public function checked(Request $request, Artwork $artwork): RedirectResponse
    {
        $refusal = Review::apply($artwork, 'checked', $request->user());

        return $refusal ? back()->with('error', $refusal) : back()->with('success', "{$artwork->title}: marked as checked today.");
    }

    public function create(Request $request): Response
    {
        return $this->form($request, null);
    }

    public function edit(Request $request, Artwork $artwork): Response
    {
        return $this->form($request, $artwork);
    }

    public function store(Request $request): RedirectResponse
    {
        $artwork = DB::transaction(function () use ($request) {
            [$columns, $artists] = $this->validated($request);
            if (! CollectionAccess::isAdministrator($request->user())) {
                unset($columns['is_withheld']);
            }

            $work = Artwork::create($columns + ['code' => Str::upper(Str::random(12)), 'updated_by' => $request->user()->id, 'review_state' => 'in_progress']);
            $work->update(['code' => 'W'.str_pad((string) $work->id, 4, '0', STR_PAD_LEFT)]);
            $this->link($work, $artists);
            Revisions::record($work, 'created', $request->user());

            return $work;
        });

        return redirect()->route('arts.artworks.edit', $artwork)->with('success', 'Artwork added. It is In progress and is not on the pages. Add its pictures below, and mark it Complete when it is ready for an administrator to review.');
    }

    public function update(Request $request, Artwork $artwork): RedirectResponse
    {
        if ($stale = $this->changedSince($request, $artwork)) {
            return back()->withInput()->with('error', $stale);
        }
        DB::transaction(function () use ($request, $artwork) {
            [$columns, $artists] = $this->validated($request);
            if (! CollectionAccess::isAdministrator($request->user())) {
                unset($columns['is_withheld']);
            }
            Revisions::save($artwork, [...$columns, 'updated_by' => $request->user()->id], $request->user());
            $this->link($artwork, $artists);
        });

        return back()->with('success', 'Artwork saved.');
    }

    private function form(Request $request, ?Artwork $work): Response
    {
        $work?->load(['artists:artists.id,name', 'pictures.media', 'assignee:id,name', 'checker:id,name']);

        return Inertia::render('arts/artworks/edit', [
            'artwork' => $work ? [
                'id' => $work->id,
                'code' => $work->code,
                'title' => $work->title,
                'type' => $work->type,
                'town' => $work->town,
                ...array_combine(array_keys(self::TEXT_FIELDS), array_map(fn (string $field) => (string) $work->{$field}, array_keys(self::TEXT_FIELDS))),
                'latitude' => $work->latitude === null ? '' : (string) $work->latitude,
                'longitude' => $work->longitude === null ? '' : (string) $work->longitude,
                'precision' => $work->precision ?? '',
                'status' => $work->status,
                'description' => (string) $work->description,
                'themes' => implode(', ', $work->themes ?? []),
                'sources' => ArtForm::toText($work->sources, 'title'),
                'route66' => $work->route66,
                'is_withheld' => $work->is_withheld,
                'checked_on' => $work->checked_on?->format('Y-m-d') ?? '',
                'internal_notes' => (string) $work->internal_notes,
                'artist_ids' => $work->artists->pluck('id'),
                'version' => $work->updated_at?->toIso8601String(),
                'onPage' => ! $work->is_hidden,
                ...$this->reviewRow($work),
                'unmet' => Collections::get('public-art')->unmet($work),
                'blockers' => Collections::get('public-art')->blockers($work),
                'visibility' => Visibility::sentence($work),
            ] : null,
            'review' => $this->reviewProps($request),
            'history' => $work ? Revisions::recent($work, CollectionAccess::canReadNotes($request->user(), 'public-art')) : [],
            'canWithhold' => CollectionAccess::isAdministrator($request->user()),
            'pictures' => $work ? $work->pictures->map(fn (ArtPicture $picture) => PictureController::row($picture)) : [],
            'artists' => Artist::orderBy('name')->get(['id', 'name']),
            'types' => Artwork::TYPES,
            'statuses' => array_map(fn (string $words) => $words ?: 'There (as far as we know)', Artwork::STATUSES),
            'towns' => Artwork::distinct()->orderBy('town')->pluck('town'),
        ]);
    }

    /** @return array{0: array<string, mixed>, 1: list<int>} the artwork's columns and the ids of its artists, in order */
    private function validated(Request $request): array
    {
        $rules = [
            'title' => 'required|string|max:200',
            'type' => ['required', Rule::in(Artwork::TYPES)],
            'town' => 'required|string|max:80',
            'status' => ['required', Rule::in(array_keys(Artwork::STATUSES))],
            'latitude' => 'nullable|numeric|between:-90,90|required_with:longitude',
            'longitude' => 'nullable|numeric|between:-180,180|required_with:latitude',
            'precision' => ['nullable', Rule::in(Artwork::PRECISIONS)],
            'description' => 'nullable|string|max:5000',
            'themes' => 'nullable|string|max:500',
            'sources' => 'nullable|string|max:5000',
            'route66' => 'boolean',
            'is_withheld' => 'boolean',
            'checked_on' => 'nullable|date',
            'internal_notes' => 'nullable|string|max:5000',
            'artist_ids' => 'array|max:20',
            'artist_ids.*' => 'integer|distinct|exists:artists,id',
        ];
        foreach (self::TEXT_FIELDS as $field => $length) {
            $rules[$field] = "nullable|string|max:{$length}";
        }
        $data = $request->validate($rules);

        $columns = array_intersect_key($data, array_flip(['title', 'type', 'town', 'status', 'description', 'route66', 'is_withheld', 'checked_on']));
        foreach (array_keys(self::TEXT_FIELDS) as $field) {
            $columns[$field] = (string) ($data[$field] ?? '');
        }
        $columns['checked_on'] = ($data['checked_on'] ?? null) ?: null;
        $notes = trim((string) ($data['internal_notes'] ?? ''));
        $columns['internal_notes'] = $notes !== '' ? $notes : null;
        $columns['latitude'] = $data['latitude'] ?? null;
        $columns['longitude'] = $data['longitude'] ?? null;
        // A point typed in without saying how good it is counts as recorded.
        $columns['precision'] = $columns['latitude'] === null ? null : ($data['precision'] ?? 'recorded');
        $columns['themes'] = array_values(array_filter(array_map('trim', explode(',', (string) ($data['themes'] ?? '')))));
        $columns['sources'] = array_map(
            fn (array $line) => ['title' => $line[0] ?: ArtForm::siteName($line[1]), 'url' => $line[1]],
            ArtForm::linkLines($data['sources'] ?? '', 'sources'),
        );

        return [$columns, array_values(array_map('intval', $data['artist_ids'] ?? []))];
    }

    /** @param  list<int>  $artists */
    private function link(Artwork $work, array $artists): void
    {
        $work->artists()->sync(array_combine($artists, array_map(fn (int $position) => ['position' => $position], array_keys($artists))));
    }
}
