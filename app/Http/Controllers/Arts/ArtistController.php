<?php

namespace App\Http\Controllers\Arts;

use App\Http\Controllers\Controller;
use App\Models\Artist;
use App\Models\ArtPicture;
use App\Models\ArtShow;
use App\Support\ArtForm;
use App\Support\Collections\CollectionAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Administrators and editors (art.manage): the artists. Nothing is deleted here; an artist can be hidden. */
class ArtistController extends Controller
{
    public function index(): Response
    {
        $artists = Artist::query()->withCount('artworks')->with('user:id,email')->orderBy('name')->get();

        return Inertia::render('arts/artists/index', [
            'artists' => $artists->map(fn (Artist $artist) => [
                'id' => $artist->id,
                'code' => $artist->code,
                'name' => $artist->name,
                'role' => $artist->role,
                'works' => $artist->artworks_count,
                'account' => $artist->user?->email,
                'hidden' => $artist->is_hidden,
                'withheld' => $artist->is_withheld,
            ]),
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function edit(Artist $artist): Response
    {
        return $this->form($artist);
    }

    public function store(Request $request): RedirectResponse
    {
        $artist = Artist::create($this->validated($request) + ['code' => Str::upper(Str::random(12))]);
        $artist->update(['code' => 'A'.str_pad((string) $artist->id, 4, '0', STR_PAD_LEFT)]);

        return redirect()->route('arts.artists.edit', $artist)->with('success', 'Artist added.');
    }

    public function update(Request $request, Artist $artist): RedirectResponse
    {
        $artist->update($this->validated($request));

        return back()->with('success', 'Artist saved.');
    }

    private function form(?Artist $artist): Response
    {
        $artist?->load(['pictures.media', 'artworks:artworks.id,title,town', 'user:id,name,email']);

        return Inertia::render('arts/artists/edit', [
            'notes' => CollectionAccess::artNotesAudience(),
            'artist' => $artist ? [
                'id' => $artist->id,
                'code' => $artist->code,
                'name' => $artist->name,
                'role' => $artist->role,
                'based_in' => $artist->based_in,
                'website' => $artist->website,
                'links' => ArtForm::toText($artist->links, 'label'),
                'bio' => (string) $artist->bio,
                'is_group' => $artist->is_group,
                'is_memorial' => $artist->is_memorial,
                'is_hidden' => $artist->is_hidden,
                'is_withheld' => $artist->is_withheld,
                'internal_notes' => (string) $artist->internal_notes,
                'account' => $artist->user ? "{$artist->user->name} ({$artist->user->email})" : null,
                'works' => $artist->artworks->map->only(['id', 'title', 'town']),
            ] : null,
            'pictures' => $artist ? $artist->pictures->map(fn (ArtPicture $picture) => PictureController::row($picture)) : [],
            'shows' => $artist ? $artist->shows()->orderByDesc('starts_on')->orderByDesc('art_shows.id')->get()
                ->map(fn (ArtShow $show) => ['id' => $show->id, 'title' => $show->title, 'venue' => $show->venue, 'dates' => $show->dates()]) : [],
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'role' => 'nullable|string|max:150',
            'based_in' => 'nullable|string|max:150',
            'website' => 'nullable|string|max:500|url:http,https',
            'links' => 'nullable|string|max:5000',
            'bio' => 'nullable|string|max:5000',
            'is_group' => 'boolean',
            'is_memorial' => 'boolean',
            'is_hidden' => 'boolean',
            'is_withheld' => 'boolean',
            'internal_notes' => 'nullable|string|max:5000',
        ]);

        foreach (['role', 'based_in', 'website'] as $field) {
            $data[$field] = (string) ($data[$field] ?? '');
        }
        $notes = trim((string) ($data['internal_notes'] ?? ''));
        $data['internal_notes'] = $notes !== '' ? $notes : null;
        $data['links'] = array_map(
            fn (array $line) => ['label' => $line[0] ?: ArtForm::siteName($line[1]), 'url' => $line[1]],
            ArtForm::linkLines($data['links'] ?? '', 'links'),
        );

        return $data;
    }
}
