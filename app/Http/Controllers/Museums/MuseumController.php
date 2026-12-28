<?php

namespace App\Http\Controllers\Museums;

use App\Http\Controllers\Concerns\ReviewsCollection;
use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\ListingPicture;
use App\Models\User;
use App\Support\Collections\CollectionAccess;
use App\Support\Collections\CollectionFilters;
use App\Support\Collections\Collections;
use App\Support\Collections\Review;
use App\Support\Collections\Revisions;
use App\Support\Collections\Visibility;
use App\Support\Listings\ListingAttention;
use App\Support\Listings\ListingDirectory;
use App\Support\Listings\ListingForm;
use App\Support\Listings\ListingSaver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Editors of Museums: the museum records behind /museums. A record reaches the page only when an administrator makes it Public. */
class MuseumController extends Controller
{
    use ReviewsCollection;

    private const PER_PAGE = 40;

    /** The choices on the list, as they come in the address. */
    private const STATUSES = ['all' => 'All', 'shown' => 'Shown on the page', 'hidden' => 'Not shown'];

    protected function collectionKey(): string
    {
        return 'museums';
    }

    protected function filteredQuery(Request $request): Builder
    {
        $status = array_key_exists((string) $request->query('status'), self::STATUSES) ? (string) $request->query('status') : 'all';
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 80);
        $visit = array_key_exists((string) $request->query('visit'), ListingDirectory::VISIT_MODES) ? (string) $request->query('visit') : '';

        $query = Collections::get('museums')->query()
            ->when($status === 'shown', fn ($b) => $b->where('is_hidden', false))
            ->when($status === 'hidden', fn ($b) => $b->where('is_hidden', true))
            ->when($visit !== '', fn ($b) => $b->where('visit_mode', $visit))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('community', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('source_id', $q)));

        return CollectionFilters::apply($query, 'museums', $request, $request->user());
    }

    public function index(Request $request): Response
    {
        $status = array_key_exists((string) $request->query('status'), self::STATUSES) ? (string) $request->query('status') : 'all';
        $page = $this->filteredQuery($request)->with(['pictures', 'assignee:id,name', 'checker:id,name'])->orderBy('name')->paginate(self::PER_PAGE)->withQueryString();
        $all = Collections::get('museums')->query();

        return Inertia::render('museums-admin/index', [
            'museums' => $page->getCollection()->map(fn (Listing $l) => [
                'id' => $l->id,
                'name' => $l->name,
                'community' => $l->community,
                'visit' => ListingDirectory::VISIT_MODES[$l->visit_mode]['label'] ?? $l->visit_mode,
                'pictures' => $l->pictures->count(),
                'hidden' => $l->is_hidden,
                'checked' => $l->checked_on ? $l->checked_on->format('M j, Y') : 'Never',
                'attention' => ListingAttention::reasons($l),
                ...$this->reviewRow($l),
            ])->values(),
            'page' => ['current' => $page->currentPage(), 'last' => $page->lastPage(), 'total' => $page->total()],
            'choices' => [
                'status' => $status, 'q' => mb_substr(trim((string) $request->query('q', '')), 0, 80), 'visit' => (string) $request->query('visit', ''),
                'attention' => (string) $request->query('attention', ''), 'state' => (string) $request->query('state', ''),
            ],
            'statuses' => self::STATUSES,
            'visitModes' => collect(ListingDirectory::VISIT_MODES)->map(fn (array $m) => $m['label'])->all(),
            'counts' => ['shown' => (clone $all)->where('is_hidden', false)->count(), 'all' => (clone $all)->count()],
            'review' => $this->reviewProps($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('museums-admin/edit', [
            'options' => ListingForm::options(Listing::MUSEUMS),
            'values' => ListingForm::values(null),
            'museum' => null,
            'pictures' => [],
            'review' => $this->reviewProps($request),
        ]);
    }

    public function edit(Request $request, Listing $listing): Response
    {
        $this->own($listing);
        $listing->load('pictures.media');
        $editor = $listing->updated_by ? User::find($listing->updated_by)?->name : null;

        return Inertia::render('museums-admin/edit', [
            'options' => ListingForm::options(Listing::MUSEUMS),
            'values' => ListingForm::values($listing),
            'museum' => [
                'id' => $listing->id,
                'name' => $listing->name,
                'slug' => $listing->slug,
                'coordinateSource' => $listing->coordinate_source,
                'onMap' => $listing->latitude !== null && in_array($listing->visit_mode, ListingDirectory::MAP_MODES, true),
                'research' => collect($listing->research ?? [])->except('seeded_pictures')->all(),
                'saved' => $editor ? "Last saved {$listing->updated_at->timezone('America/Los_Angeles')->format('M j, Y')} by {$editor}." : null,
                'version' => $listing->updated_at?->toIso8601String(),
                ...$this->reviewRow($listing->loadMissing(['assignee:id,name', 'checker:id,name'])),
                'unmet' => Collections::get('museums')->unmet($listing),
                'blockers' => Collections::get('museums')->blockers($listing),
                'visibility' => Visibility::sentence($listing),
            ],
            'pictures' => $listing->pictures->map(fn (ListingPicture $p) => PictureController::row($p))->all(),
            'review' => $this->reviewProps($request),
            'history' => Revisions::recent($listing, CollectionAccess::canReadNotes($request->user(), 'museums')),
        ]);
    }

    public function store(Request $request, ListingSaver $saver): RedirectResponse
    {
        return $this->saved(...$saver->save($request, new Listing));
    }

    public function update(Request $request, Listing $listing, ListingSaver $saver): RedirectResponse
    {
        $this->own($listing);
        if ($stale = $this->changedSince($request, $listing)) {
            return back()->withInput()->with('error', $stale);
        }

        return $this->saved(...$saver->save($request, $listing));
    }

    /** For when the details were confirmed and nothing changed. */
    public function checked(Request $request, Listing $listing): RedirectResponse
    {
        $this->own($listing);
        $refusal = Review::apply($listing, 'checked', $request->user());

        return $refusal ? back()->with('error', $refusal) : back()->with('success', "{$listing->name}: marked as checked today.");
    }

    private function own(Listing $listing): void
    {
        abort_unless($listing->collection === Listing::MUSEUMS, 404);
    }

    private function saved(Listing $listing, ?string $problem): RedirectResponse
    {
        $done = redirect()->route('museums.manage.edit', $listing);

        return $problem !== null
            ? $done->with('error', $problem)
            : $done->with('success', $listing->wasRecentlyCreated
                ? 'Added. It is In progress and is not on the page. Mark it Complete when it is ready for an administrator to review.'
                : 'Saved.');
    }
}
