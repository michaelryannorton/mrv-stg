<?php

namespace App\Http\Controllers\Galleries;

use App\Http\Controllers\Controller;
use App\Models\Gallery;
use App\Models\User;
use App\Support\Galleries\GalleryAttention;
use App\Support\Galleries\GalleryDirectory;
use App\Support\Galleries\GalleryForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Administrators and editors: the art gallery records behind /galleries. Saving goes live at once. */
class GalleryController extends Controller
{
    private const PER_PAGE = 40;

    /** The choices on the list, as they come in the address. */
    private const STATUSES = ['shown' => 'Shown on the page', 'wording' => 'Shown, no visitor wording yet', 'hidden' => 'Hidden', 'hold' => 'On hold, historical or not a place', 'all' => 'All'];

    private const NEVER_SHOWN = ['hold', 'historical', 'group', 'related'];

    public function index(Request $request): Response
    {
        $status = array_key_exists((string) $request->query('status'), self::STATUSES) ? (string) $request->query('status') : 'shown';
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 80);
        $area = (string) $request->query('area', '');
        $like = '%'.addcslashes($q, '%_\\').'%';

        $query = Gallery::query()
            ->when($status === 'shown', fn ($b) => $b->where('is_hidden', false))
            ->when($status === 'wording', fn ($b) => $b->where('is_hidden', false)->where(fn ($w) => $w->whereNull('summary')->orWhere('summary', '')))
            ->when($status === 'hidden', fn ($b) => $b->where('is_hidden', true))
            ->when($status === 'hold', fn ($b) => $b->whereIn('state', self::NEVER_SHOWN))
            ->when($area !== '', fn ($b) => $b->where('area', $area))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('city', 'like', $like)->orWhere('source_id', $q)));

        $page = $query->orderBy('name')->paginate(self::PER_PAGE)->withQueryString();

        return Inertia::render('galleries-admin/index', [
            'galleries' => $page->getCollection()->map(fn (Gallery $g) => [
                'id' => $g->id,
                'name' => $g->name,
                'city' => $g->city,
                'area' => $g->area,
                'type' => GalleryForm::TYPES[GalleryForm::typeOf($g)] ?? $g->state,
                'hidden' => $g->is_hidden,
                'checked' => $g->checked_on ? $g->checked_on->format('M j, Y') : 'Never',
                'attention' => GalleryAttention::reasons($g),
            ])->values(),
            'page' => ['current' => $page->currentPage(), 'last' => $page->lastPage(), 'total' => $page->total()],
            'choices' => ['status' => $status, 'q' => $q, 'area' => $area],
            'statuses' => self::STATUSES,
            'options' => GalleryForm::options(),
            'counts' => [
                'shown' => Gallery::where('is_hidden', false)->count(),
                'wording' => Gallery::where('is_hidden', false)->where(fn ($w) => $w->whereNull('summary')->orWhere('summary', ''))->count(),
                'all' => Gallery::count(),
            ],
        ]);
    }

    /** A new record starts hidden and marked as not confirmed, so nothing reaches the page until an editor decides. */
    public function create(): Response
    {
        return Inertia::render('galleries-admin/edit', [
            'options' => GalleryForm::options(),
            'parents' => GalleryForm::parents(),
            'values' => GalleryForm::values(null),
            'gallery' => null,
        ]);
    }

    public function edit(Gallery $gallery): Response
    {
        $editor = $gallery->updated_by ? User::find($gallery->updated_by)?->name : null;

        return Inertia::render('galleries-admin/edit', [
            'options' => GalleryForm::options(),
            'parents' => array_values(array_filter(GalleryForm::parents(), fn (array $p) => $p['id'] !== $gallery->id)),
            'values' => GalleryForm::values($gallery),
            'gallery' => [
                'id' => $gallery->id,
                'name' => $gallery->name,
                'slug' => $gallery->slug,
                'source_id' => $gallery->source_id,
                'parts' => $gallery->children()->count(),
                'onPage' => ! $gallery->is_hidden && in_array($gallery->state, GalleryDirectory::SHOWABLE_STATES, true),
                'editorial_note' => $gallery->editorial_note,
                'verification_note' => $gallery->verification_note,
                'saved' => $editor ? "Last saved {$gallery->updated_at->timezone('America/Los_Angeles')->format('M j, Y')} by {$editor}." : null,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, new Gallery);
        $record = GalleryForm::record($data);
        $gallery = Gallery::create([
            ...$record,
            'source_id' => $this->nextSourceId(),
            'slug' => $this->slug($record['name'], $record['city']),
            'updated_by' => $request->user()->id,
        ]);

        return redirect()->route('galleries.manage.edit', $gallery)->with('success', $gallery->is_hidden
            ? 'Added. This record is hidden from the page until you untick Hide.'
            : 'Added. It is on the Art Galleries page now.');
    }

    public function update(Request $request, Gallery $gallery): RedirectResponse
    {
        $data = $this->validated($request, $gallery);
        $gallery->fill([...GalleryForm::record($data, $gallery), 'updated_by' => $request->user()->id])->save();

        return redirect()->route('galleries.manage.edit', $gallery)
            ->with('success', $gallery->is_hidden ? 'Saved. This record is hidden from the page.' : 'Saved. It is on the Art Galleries page now.');
    }

    /** For when the details were confirmed and nothing changed. */
    public function checked(Request $request, Gallery $gallery): RedirectResponse
    {
        $gallery->update(['checked_on' => now('America/Los_Angeles')->toDateString(), 'updated_by' => $request->user()->id]);

        return back()->with('success', "{$gallery->name}: marked as checked today.");
    }

    /**
     * The form's answers, checked. A record that is on hold, historical, a group or a related brand is never shown, so
     * it must be hidden. A record sits inside one level only: not inside itself, not inside a record that is itself
     * inside another, and a record that has parts cannot be put inside another.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request, Gallery $gallery): array
    {
        $request->merge(GalleryForm::withSchemes($request->only('sources')));
        $validator = Validator::make($request->all(), GalleryForm::rules(), GalleryForm::messages());
        $validator->after(function ($v) use ($request, $gallery) {
            if (! in_array($request->input('type'), GalleryForm::SHOWABLE_TYPES, true) && ! $request->boolean('is_hidden')) {
                $v->errors()->add('is_hidden', 'A record of this type is never shown. Hide it, or change its type.');
            }
            $parent = $request->filled('parent_id') ? Gallery::find($request->input('parent_id')) : null;
            if ($parent === null) {
                return;
            }
            if ($gallery->exists && $parent->id === $gallery->id) {
                $v->errors()->add('parent_id', 'A record cannot be inside itself.');
            } elseif ($parent->parent_id !== null) {
                $v->errors()->add('parent_id', 'Choose a place that is not itself inside another place.');
            } elseif ($gallery->exists && $gallery->children()->exists()) {
                $v->errors()->add('parent_id', 'This record has parts of its own, so it cannot be put inside another place.');
            }
        });

        return $validator->validate();
    }

    /** Records added here are numbered MRV-G001 and up, apart from the research records (GA-001 and up). */
    private function nextSourceId(): string
    {
        $last = Gallery::where('source_id', 'like', 'MRV-G%')->pluck('source_id')->map(fn (string $id) => (int) substr($id, 5))->max() ?? 0;

        return 'MRV-G'.str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT);
    }

    private function slug(string $name, string $city): string
    {
        $base = Str::limit(Str::slug("{$name} {$city}") ?: 'gallery', 110, '');
        $slug = $base;
        for ($n = 2; Gallery::where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }
}
