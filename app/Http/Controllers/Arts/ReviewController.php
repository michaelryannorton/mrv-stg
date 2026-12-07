<?php

namespace App\Http\Controllers\Arts;

use App\Http\Controllers\Controller;
use App\Models\Artist;
use App\Models\ArtistChange;
use App\Models\ArtPicture;
use App\Models\Artwork;
use App\Notifications\ArtReviewed;
use App\Services\ArtMail;
use App\Support\ArtDirectory;
use App\Support\ArtForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administrators and editors (art.manage): what artists have sent and is waiting, and the permissions list (what must
 * be approved or taken down before the site opens to the public).
 */
class ReviewController extends Controller
{
    public function __construct(private ArtMail $mail) {}

    public function changes(): Response
    {
        return Inertia::render('arts/changes', [
            'changes' => ArtistChange::with(['artist', 'user:id,name'])->where('status', 'pending')->oldest('id')->get()
                ->map(fn (ArtistChange $change) => [
                    'id' => $change->id,
                    'artist' => ['id' => $change->artist->id, 'name' => $change->artist->name],
                    'by' => $change->user?->name,
                    'sent' => $change->created_at->toIso8601String(),
                    'fields' => $this->differences($change),
                ]),
            'pictures' => ArtPicture::with(['media', 'artwork:id,title', 'artist:id,name'])->where('in_review', true)->oldest('id')->get()
                ->map(fn (ArtPicture $picture) => PictureController::row($picture) + [
                    'of' => $picture->artwork?->title ?? $picture->artist?->name,
                ]),
        ]);
    }

    public function approve(Request $request, ArtistChange $change): RedirectResponse
    {
        abort_unless($change->status === 'pending', 404);

        DB::transaction(function () use ($request, $change) {
            $change->artist->update(array_intersect_key($change->changes, array_flip(ArtistChange::FIELDS)));
            $this->close($change, 'approved', $request);
        });
        $this->mail->tellArtist($change->user, $request->user(), ArtReviewed::PUBLISHED);

        return back()->with('success', "The changes to {$change->artist->name} are published.");
    }

    public function decline(Request $request, ArtistChange $change): RedirectResponse
    {
        abort_unless($change->status === 'pending', 404);

        $note = (string) ($request->validate(['note' => 'nullable|string|max:500'])['note'] ?? '');
        $this->close($change, 'declined', $request, $note);
        $this->mail->tellArtist($change->user, $request->user(), ArtReviewed::DECLINED, $note);

        return back()->with('success', 'Declined. The artist sees your note on their page.');
    }

    public function permissions(): Response
    {
        $pictures = ArtPicture::with(['media', 'artwork:id,title', 'artist:id,name'])->where('approved', false)->where('in_review', false)->orderBy('id')->get();

        return Inertia::render('arts/permissions', [
            'pictures' => $pictures->map(fn (ArtPicture $picture) => PictureController::row($picture) + [
                'of' => $picture->artwork?->title ?? $picture->artist?->name,
                'edit' => $picture->artwork_id ? route('arts.artworks.edit', $picture->artwork_id) : route('arts.artists.edit', $picture->artist_id),
            ]),
            'withheld' => [
                ...Artwork::where('is_withheld', true)->orderBy('title')->get()->map(fn (Artwork $work) => ['name' => $work->title, 'kind' => 'Artwork', 'edit' => route('arts.artworks.edit', $work)]),
                ...Artist::where('is_withheld', true)->orderBy('name')->get()->map(fn (Artist $artist) => ['name' => $artist->name, 'kind' => 'Artist', 'edit' => route('arts.artists.edit', $artist)]),
            ],
            'private' => app(ArtDirectory::class)->isPrivate(),
        ]);
    }

    private function close(ArtistChange $change, string $status, Request $request, string $note = ''): void
    {
        $change->update(['status' => $status, 'note' => $note, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
    }

    /** @return list<array{label: string, before: string, after: string}> */
    private function differences(ArtistChange $change): array
    {
        $labels = ['name' => 'Name', 'role' => 'Kind of artist', 'based_in' => 'Based in', 'website' => 'Website', 'links' => 'Links', 'bio' => 'Biography'];
        $text = fn (string $field, mixed $value) => $field === 'links' ? ArtForm::toText($value, 'label') : (string) $value;

        $fields = [];
        foreach ($labels as $field => $label) {
            if (! array_key_exists($field, $change->changes)) {
                continue;
            }
            $fields[] = ['label' => $label, 'before' => $text($field, $change->artist->{$field}), 'after' => $text($field, $change->changes[$field])];
        }

        return $fields;
    }
}
