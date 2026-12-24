<?php

namespace App\Http\Controllers\Arts;

use App\Http\Controllers\Controller;
use App\Models\Artist;
use App\Models\ArtShow;
use App\Notifications\ArtReviewed;
use App\Services\ArtMail;
use App\Support\ArtForm;
use App\Support\Collections\CollectionAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Administrators and editors (art.manage): shows. What they save is published. */
class ShowController extends Controller
{
    public function index(): Response
    {
        $shows = ArtShow::with('artists:artists.id,name')->orderByDesc('starts_on')->orderByDesc('id')->get();

        return Inertia::render('arts/shows/index', [
            'shows' => $shows->map(fn (ArtShow $show) => [
                'id' => $show->id,
                'title' => $show->title,
                'venue' => $show->venue,
                'dates' => $show->dates(),
                'artists' => $show->artists->pluck('name')->join(', '),
                'status' => $show->status,
                'waiting' => $show->isAwaiting(),
            ]),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form(null, array_filter([$request->integer('artist')]));
    }

    public function edit(ArtShow $show): Response
    {
        return $this->form($show, $show->artists()->pluck('artists.id')->all());
    }

    public function store(Request $request): RedirectResponse
    {
        $artists = $this->artistIds($request);
        $show = ArtShow::create(ArtForm::show($request) + ['added_by' => $request->user()->id] + $this->notes($request));
        $show->artists()->sync($artists);

        return redirect()->route('arts.shows.edit', $show)->with('success', 'Show added.');
    }

    public function update(Request $request, ArtShow $show, ArtMail $mail): RedirectResponse
    {
        $artists = $this->artistIds($request);
        $wasWaiting = $show->status === ArtShow::WAITING;

        // Saving a show an artist sent publishes it; a change the artist has waiting stays in the review list.
        $show->update(ArtForm::show($request) + ['status' => ArtShow::PUBLISHED, 'note' => null] + $this->notes($request));
        $show->artists()->sync($artists);
        if ($wasWaiting) {
            $mail->tellArtist($show->sender, $request->user(), ArtReviewed::SHOW_PUBLISHED, show: $show->title);
        }

        return back()->with('success', 'Show saved.');
    }

    public function destroy(ArtShow $show): RedirectResponse
    {
        $show->delete();

        return redirect()->route('arts.shows.index')->with('success', 'Show deleted.');
    }

    /** @return array{internal_notes: ?string} */
    private function notes(Request $request): array
    {
        $data = $request->validate(['internal_notes' => 'nullable|string|max:5000']);
        $notes = trim((string) ($data['internal_notes'] ?? ''));

        return ['internal_notes' => $notes !== '' ? $notes : null];
    }

    /** @return list<int> */
    private function artistIds(Request $request): array
    {
        return $request->validate(
            ['artist_ids' => 'required|array|min:1|max:50', 'artist_ids.*' => 'integer|distinct|exists:artists,id'],
            ['artist_ids.required' => 'Choose at least one artist.'],
        )['artist_ids'];
    }

    /** @param  list<int>  $artists */
    private function form(?ArtShow $show, array $artists): Response
    {
        return Inertia::render('arts/shows/edit', [
            'show' => $show ? ['id' => $show->id, 'status' => $show->status, 'waiting' => $show->isAwaiting()] + $show->written() + ['internal_notes' => (string) $show->internal_notes] : null,
            'notes' => CollectionAccess::artNotesAudience(),
            'artistIds' => $artists,
            'artists' => Artist::orderBy('name')->get(['id', 'name']),
        ]);
    }
}
