<?php

namespace App\Http\Controllers\Outdoors;

use App\Http\Controllers\Collections\PlacePictureController;
use App\Http\Controllers\Concerns\ReviewsCollection;
use App\Http\Controllers\Controller;
use App\Models\Outing;
use App\Models\PlacePicture;
use App\Models\User;
use App\Support\Collections\CollectionAccess;
use App\Support\Collections\CollectionFilters;
use App\Support\Collections\Collections;
use App\Support\Collections\Review;
use App\Support\Collections\Revisions;
use App\Support\Collections\Visibility;
use App\Support\Outdoors\OutingAttention;
use App\Support\Outdoors\OutingForm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Editors of Outdoors: the outdoor records behind /outdoors. A record reaches the page only when an administrator makes it Public. */
class OutingController extends Controller
{
    use ReviewsCollection;

    private const PER_PAGE = 40;

    /** The choices on the list, as they come in the address. */
    private const STATUSES = ['shown' => 'Shown on the page', 'wording' => 'Shown, no visitor wording yet', 'hidden' => 'Hidden', 'hold' => 'On hold', 'all' => 'All'];

    protected function collectionKey(): string
    {
        return 'outdoors';
    }

    protected function filteredQuery(Request $request): Builder
    {
        $status = array_key_exists((string) $request->query('status'), self::STATUSES) ? (string) $request->query('status') : 'shown';
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 80);
        $region = (string) $request->query('region', '');
        $reach = array_key_exists((string) $request->query('reach'), OutingForm::REACH) ? (string) $request->query('reach') : '';

        $query = Outing::query()
            ->when($status === 'shown', fn ($b) => $b->where('is_hidden', false))
            ->when($status === 'wording', fn ($b) => $b->where('is_hidden', false)->where(fn ($w) => $w->whereNull('summary')->orWhere('summary', '')))
            ->when($status === 'hidden', fn ($b) => $b->where('is_hidden', true))
            ->when($status === 'hold', fn ($b) => $b->where('access', 'hold'))
            ->when($region !== '', fn ($b) => $b->where('region', $region))
            ->when($reach !== '', fn ($b) => $b->where('reach', $reach))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('locality', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('source_id', $q)));

        return CollectionFilters::apply($query, 'outdoors', $request, $request->user());
    }

    public function index(Request $request): Response
    {
        $status = array_key_exists((string) $request->query('status'), self::STATUSES) ? (string) $request->query('status') : 'shown';
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 80);
        $region = (string) $request->query('region', '');
        $reach = array_key_exists((string) $request->query('reach'), OutingForm::REACH) ? (string) $request->query('reach') : '';

        $page = $this->filteredQuery($request)->with(['assignee:id,name', 'checker:id,name'])->orderBy('name')->paginate(self::PER_PAGE)->withQueryString();

        return Inertia::render('outdoors-admin/index', [
            'outings' => $page->getCollection()->map(fn (Outing $o) => [
                'id' => $o->id,
                'name' => $o->name,
                'locality' => $o->locality,
                'kind' => $o->kind,
                'reach' => OutingForm::REACH[$o->reach] ?? $o->reach,
                'access' => OutingForm::ACCESS[$o->access] ?? $o->access,
                'hidden' => $o->is_hidden,
                'checked' => $o->checked_on ? $o->checked_on->format('M j, Y') : 'Never',
                'attention' => OutingAttention::reasons($o),
                ...$this->reviewRow($o),
            ])->values(),
            'page' => ['current' => $page->currentPage(), 'last' => $page->lastPage(), 'total' => $page->total()],
            'choices' => [
                'status' => $status, 'q' => $q, 'region' => $region, 'reach' => $reach,
                'attention' => (string) $request->query('attention', ''), 'state' => (string) $request->query('state', ''),
            ],
            'statuses' => self::STATUSES,
            'options' => OutingForm::options(),
            'counts' => [
                'shown' => Outing::where('is_hidden', false)->count(),
                'wording' => Outing::where('is_hidden', false)->where(fn ($w) => $w->whereNull('summary')->orWhere('summary', ''))->count(),
                'all' => Outing::count(),
            ],
            'review' => $this->reviewProps($request),
        ]);
    }

    public function edit(Request $request, Outing $outing): Response
    {
        $editor = $outing->updated_by ? User::find($outing->updated_by)?->name : null;

        return Inertia::render('outdoors-admin/edit', [
            'options' => OutingForm::options(),
            'parents' => array_values(array_filter(OutingForm::parents(), fn (array $p) => $p['id'] !== $outing->id)),
            'values' => OutingForm::values($outing),
            'outing' => [
                'id' => $outing->id,
                'name' => $outing->name,
                'slug' => $outing->slug,
                'source_id' => $outing->source_id,
                'parent' => $outing->parent ? ['id' => $outing->parent->id, 'name' => $outing->parent->name] : null,
                'parts' => $outing->children()->count(),
                'onPage' => ! $outing->is_hidden && $outing->access !== 'hold',
                'saved' => $editor ? "Last saved {$outing->updated_at->timezone('America/Los_Angeles')->format('M j, Y')} by {$editor}." : null,
                'version' => $outing->updated_at?->toIso8601String(),
                ...$this->reviewRow($outing->loadMissing(['assignee:id,name', 'checker:id,name'])),
                'unmet' => Collections::get('outdoors')->unmet($outing),
                'blockers' => Collections::get('outdoors')->blockers($outing),
                'visibility' => Visibility::sentence($outing),
            ],
            'review' => $this->reviewProps($request),
            'pictures' => $outing->pictures()->with('media')->get()->map(fn (PlacePicture $p) => PlacePictureController::row($p))->all(),
            'history' => Revisions::recent($outing, CollectionAccess::canReadNotes($request->user(), 'outdoors')),
        ]);
    }

    /** A new place starts hidden and marked as not confirmed, so nothing reaches the page until an editor decides. */
    public function create(Request $request): Response
    {
        return Inertia::render('outdoors-admin/edit', [
            'options' => OutingForm::options(),
            'parents' => OutingForm::parents(),
            'values' => OutingForm::values(null),
            'outing' => null,
            'review' => $this->reviewProps($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, new Outing);
        $record = OutingForm::record($data);
        $outing = Outing::create([
            ...$record,
            'source_id' => $this->nextSourceId(),
            'slug' => $this->slug($record['name'], $record['locality']),
            'updated_by' => $request->user()->id,
            'review_state' => 'in_progress',
        ]);
        Revisions::record($outing, 'created', $request->user());

        return redirect()->route('outdoors.manage.edit', $outing)->with('success', 'Added. It is In progress and is not on the page. Mark it Complete when it is ready for an administrator to review.');
    }

    public function update(Request $request, Outing $outing): RedirectResponse
    {
        $data = $this->validated($request, $outing);
        if ($stale = $this->changedSince($request, $outing)) {
            return back()->withInput()->with('error', $stale);
        }
        $changed = Revisions::save($outing, [...OutingForm::record($data), 'updated_by' => $request->user()->id], $request->user());

        return redirect()->route('outdoors.manage.edit', $outing)
            ->with('success', $changed ? ($outing->is_hidden ? 'Saved.' : 'Saved. It is on the Outdoors page now.') : 'Nothing had changed.');
    }

    /** For when the details were confirmed and nothing changed. */
    public function checked(Request $request, Outing $outing): RedirectResponse
    {
        $refusal = Review::apply($outing, 'checked', $request->user());

        return $refusal ? back()->with('error', $refusal) : back()->with('success', "{$outing->name}: marked as checked today.");
    }

    /**
     * The form's answers, checked. A place on hold stays hidden. A place sits inside at most one level: its parent is
     * not itself inside another place, a place that has parts cannot be put inside one, and no place is its own parent.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request, Outing $outing): array
    {
        $request->merge(OutingForm::withSchemes($request->only('sources')));
        $validator = Validator::make($request->all(), OutingForm::rules(), OutingForm::messages());
        $validator->after(function ($v) use ($request, $outing) {
            $parent = $request->filled('parent_id') ? Outing::find($request->input('parent_id')) : null;
            if ($parent === null) {
                return;
            }
            if ($outing->exists && $parent->id === $outing->id) {
                $v->errors()->add('parent_id', 'A place cannot be inside itself.');
            } elseif ($parent->parent_id !== null) {
                $v->errors()->add('parent_id', 'Choose a place that is not itself inside another place.');
            } elseif ($outing->exists && $outing->children()->exists()) {
                $v->errors()->add('parent_id', 'This place has parts of its own, so it cannot be put inside another place.');
            }
        });

        return $validator->validate();
    }

    /** Records added here are numbered MRV0001 and up, apart from the research records (VV0001 and up). */
    private function nextSourceId(): string
    {
        $last = Outing::where('source_id', 'like', 'MRV%')->pluck('source_id')->map(fn (string $id) => (int) substr($id, 3))->max() ?? 0;

        return 'MRV'.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    private function slug(string $name, string $locality): string
    {
        $base = Str::limit(Str::slug("{$name} {$locality}") ?: 'place', 110, '');
        $slug = $base;
        for ($n = 2; Outing::where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }
}
