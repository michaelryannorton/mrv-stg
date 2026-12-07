<?php

namespace App\Http\Controllers\Arts;

use App\Http\Controllers\Controller;
use App\Models\Artist;
use App\Models\ArtistChange;
use App\Models\ArtPicture;
use App\Models\ArtShow;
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
            'shows' => ArtShow::awaiting()->with(['artists:artists.id,name', 'sender:id,name'])->oldest('updated_at')->oldest('id')->get()
                ->map(fn (ArtShow $show) => [
                    'id' => $show->id,
                    'title' => $show->title,
                    'artists' => $show->artists->pluck('name')->join(', '),
                    'by' => $show->sender?->name,
                    'new' => $show->status === ArtShow::WAITING,
                    'fields' => $this->showDifferences($show),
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

    public function approveShow(Request $request, ArtShow $show): RedirectResponse
    {
        abort_unless($show->isAwaiting(), 404);

        $show->update(array_intersect_key($show->proposed ?? [], array_flip(ArtShow::FIELDS))
            + ['status' => ArtShow::PUBLISHED, 'proposed' => null, 'note' => null]);
        $this->mail->tellArtist($show->sender, $request->user(), ArtReviewed::SHOW_PUBLISHED, show: $show->title);

        return back()->with('success', "The show {$show->title} is published.");
    }

    /** A new show is kept as declined, so the artist can correct it; a declined change leaves the published show alone. */
    public function declineShow(Request $request, ArtShow $show): RedirectResponse
    {
        abort_unless($show->isAwaiting(), 404);

        $note = (string) ($request->validate(['note' => 'nullable|string|max:500'])['note'] ?? '');
        $show->update([
            'status' => $show->status === ArtShow::WAITING ? ArtShow::DECLINED : $show->status,
            'proposed' => null,
            'note' => $note,
        ]);
        $this->mail->tellArtist($show->sender, $request->user(), ArtReviewed::SHOW_DECLINED, $note, $show->title);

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

    /** @return list<array{label: string, before: string, after: string}> what is waiting: all of a new show, else the change */
    private function showDifferences(ArtShow $show): array
    {
        $labels = ['title' => 'Title', 'venue' => 'Venue', 'town' => 'Town', 'address' => 'Address', 'starts_on' => 'Starts',
            'ends_on' => 'Ends', 'details' => 'Note', 'url' => 'Web link'];
        $new = $show->status === ArtShow::WAITING;

        $fields = [];
        foreach ($labels as $field => $label) {
            if ($new ? (string) $show->{$field} === '' : ! array_key_exists($field, $show->proposed ?? [])) {
                continue;
            }
            $fields[] = $new
                ? ['label' => $label, 'before' => '', 'after' => (string) $show->{$field}]
                : ['label' => $label, 'before' => (string) $show->{$field}, 'after' => (string) $show->proposed[$field]];
        }

        return $fields;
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
