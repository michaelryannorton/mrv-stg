<?php

namespace App\Http\Controllers\Museums;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\ListingPicture;
use App\Models\User;
use App\Support\Listings\ListingAttention;
use App\Support\Listings\ListingDirectory;
use App\Support\Listings\ListingForm;
use App\Support\Listings\ListingSaver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Administrators and editors: the museum records behind /museums. Saving goes live at once. */
class MuseumController extends Controller
{
    public function index(): Response
    {
        $rows = Listing::with('pictures')->where('collection', Listing::MUSEUMS)->orderBy('name')->get()
            ->map(fn (Listing $l) => [
                'id' => $l->id,
                'name' => $l->name,
                'community' => $l->community,
                'visit' => ListingDirectory::VISIT_MODES[$l->visit_mode]['label'] ?? $l->visit_mode,
                'pictures' => $l->pictures->count(),
                'hidden' => $l->is_hidden,
                'checked' => $l->checked_on ? $l->checked_on->format('M j, Y') : 'Never',
                'attention' => ListingAttention::reasons($l),
            ])
            ->sortBy(fn (array $row) => $row['hidden'] ? 2 : ($row['attention'] === [] ? 1 : 0))->values();

        return Inertia::render('museums-admin/index', ['museums' => $rows]);
    }

    public function create(): Response
    {
        return Inertia::render('museums-admin/edit', [
            'options' => ListingForm::options(Listing::MUSEUMS),
            'values' => ListingForm::values(null),
            'museum' => null,
            'pictures' => [],
        ]);
    }

    public function edit(Listing $listing): Response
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
            ],
            'pictures' => $listing->pictures->map(fn (ListingPicture $p) => PictureController::row($p))->all(),
        ]);
    }

    public function store(Request $request, ListingSaver $saver): RedirectResponse
    {
        return $this->saved(...$saver->save($request, new Listing));
    }

    public function update(Request $request, Listing $listing, ListingSaver $saver): RedirectResponse
    {
        $this->own($listing);

        return $this->saved(...$saver->save($request, $listing));
    }

    /** For when the details were confirmed and nothing changed. */
    public function checked(Request $request, Listing $listing): RedirectResponse
    {
        $this->own($listing);
        $listing->update(['checked_on' => now('America/Los_Angeles')->toDateString(), 'updated_by' => $request->user()->id]);

        return back()->with('success', "{$listing->name}: marked as checked today.");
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
            : $done->with('success', $listing->is_hidden ? 'Saved. This museum is hidden from the page.' : 'Saved. It is on the Museums page now.');
    }
}
