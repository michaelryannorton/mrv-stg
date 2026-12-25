<?php

namespace App\Http\Controllers\Arts;

use App\Http\Controllers\Controller;
use App\Models\Artist;
use App\Models\ArtistChange;
use App\Models\ArtPicture;
use App\Models\ArtShow;
use App\Rules\ImageDeclared;
use App\Services\ArtMail;
use App\Services\ArtPictures;
use App\Support\ArtForm;
use App\Support\Pictures\ImageDeclaration;
use App\Support\Pictures\PictureRights;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * An artist's own page (artist-page.edit). There is no id in the address: it is always the one artist record tied to
 * the signed-in account. Changes and photos wait for an administrator or editor before they show.
 */
class MyArtistPageController extends Controller
{
    /** A person cannot fill the review list with photos or shows. */
    private const MAX_WAITING_PICTURES = 20;

    private const MAX_WAITING_SHOWS = 20;

    public function edit(Request $request): Response
    {
        $artist = $this->artist($request);
        $pending = $artist->changes()->where('status', 'pending')->first();
        $last = $artist->changes()->where('status', '!=', 'pending')->first();

        // The form starts from what is waiting, so a second edit adds to it.
        $values = array_merge($artist->only(ArtistChange::FIELDS), $pending?->changes ?? []);
        $values['links'] = ArtForm::toText($values['links'] ?? [], 'label');
        $values['bio'] = (string) $values['bio'];

        $works = $artist->artworks()->with('pictures.media')->get();
        $mine = ArtPicture::with(['media', 'artwork:id,title'])
            ->where('added_by', $request->user()->id)
            ->orderBy('id')->get();

        return Inertia::render('arts/my-page', [
            'artist' => ['code' => $artist->code, 'hidden' => $artist->is_hidden],
            'values' => $values,
            'waiting' => $pending !== null,
            'declined' => $last?->status === 'declined' && $pending === null ? $last->note : null,
            'works' => $works->map(fn ($work) => ['id' => $work->id, 'code' => $work->code, 'title' => $work->title, 'town' => $work->town]),
            'pictures' => $mine->map(fn (ArtPicture $picture) => PictureController::row($picture) + ['of' => $picture->artwork?->title ?? 'Your profile']),
            'shows' => $artist->shows()->withCount('artists')->orderByDesc('starts_on')->orderByDesc('art_shows.id')->get()
                ->map(fn (ArtShow $show) => [
                    'id' => $show->id,
                    'dates' => $show->dates(),
                    'status' => $show->status,
                    'changeWaiting' => $show->proposed !== null,
                    'note' => $show->note,
                    'shared' => $show->artists_count > 1,
                    // The form starts from what is waiting, so a second edit adds to it.
                    'values' => array_map(fn (?string $value) => (string) $value, array_merge($show->written(), $show->proposed ?? [])),
                ]),
        ]);
    }

    public function update(Request $request, ArtMail $mail): RedirectResponse
    {
        $artist = $this->artist($request);

        $data = $request->validate([
            'name' => 'required|string|max:150',
            'role' => 'nullable|string|max:150',
            'based_in' => 'nullable|string|max:150',
            'website' => 'nullable|string|max:500|url:http,https',
            'links' => 'nullable|string|max:5000',
            'bio' => 'nullable|string|max:5000',
        ]);

        $proposed = [
            'name' => $data['name'],
            'role' => (string) ($data['role'] ?? ''),
            'based_in' => (string) ($data['based_in'] ?? ''),
            'website' => (string) ($data['website'] ?? ''),
            'links' => array_map(
                fn (array $line) => ['label' => $line[0] ?: ArtForm::siteName($line[1]), 'url' => $line[1]],
                ArtForm::linkLines($data['links'] ?? '', 'links'),
            ),
            'bio' => (string) ($data['bio'] ?? ''),
        ];

        $current = $artist->only(ArtistChange::FIELDS);
        $current['links'] ??= [];
        $current['bio'] = (string) $current['bio'];
        $changed = array_filter($proposed, fn (mixed $value, string $field) => $value !== $current[$field], ARRAY_FILTER_USE_BOTH);

        $alreadyWaiting = $mail->waiting($artist, $request->user());

        // One waiting request per artist: the newest replaces the one before.
        $artist->changes()->where('status', 'pending')->delete();
        if ($changed === []) {
            return back()->with('success', 'Your page already says this. Nothing is waiting.');
        }
        $artist->changes()->create(['user_id' => $request->user()->id, 'changes' => $changed]);
        if (! $alreadyWaiting) {
            $mail->tellReviewers($artist, $request->user());
        }

        return back()->with('success', 'Sent. Your changes will show once they are approved.');
    }

    public function addPicture(Request $request, ArtPictures $pictures, ArtMail $mail): RedirectResponse
    {
        $artist = $this->artist($request);

        $data = $request->validate([
            'picture' => 'required|file|max:15360',
            'artwork_id' => ['nullable', 'integer', Rule::in($artist->artworks()->pluck('artworks.id')->all())],
            'credit' => 'required|string|max:300',
            'mine' => 'accepted',
            'no_ai' => [new ImageDeclared],
        ], ['mine.accepted' => 'Confirm that you may share this photo.']);

        abort_if(ArtPicture::where('added_by', $request->user()->id)->where('in_review', true)->count() >= self::MAX_WAITING_PICTURES, 422,
            'You have many photos waiting already. Add more once they have been looked at.');

        $alreadyWaiting = $mail->waiting($artist, $request->user());

        $added = $pictures->add([
            'artwork_id' => $data['artwork_id'] ?? null,
            'artist_id' => empty($data['artwork_id']) ? $artist->id : null,
            'credit' => $data['credit'],
            'license' => 'Shared by the artist',
            'approved' => true,
            'in_review' => true,
            // The artist's own word that they may share it. An administrator clears it, after an editor has looked at it.
            'rights_status' => 'not_checked',
            'rights_basis' => 'artist_permission',
            'rights_given_by' => $request->user()->id,
            'rights_given_at' => now(),
            'rights_given_text' => PictureRights::ARTIST_WORDING,
        ], $request->file('picture'), $request->user());
        ImageDeclaration::record('art_picture', $added->id, $request->user());
        if (! $alreadyWaiting) {
            $mail->tellReviewers($artist, $request->user());
        }

        return back()->with('success', 'Photo sent. It will show once it is approved.');
    }

    /** An artist may take back a photo they sent themselves, waiting or shown. */
    public function removePicture(Request $request, ArtPicture $picture, ArtPictures $pictures): RedirectResponse
    {
        $this->artist($request);
        abort_unless($picture->added_by === $request->user()->id, 404);

        $pictures->remove($picture);

        return back()->with('success', 'Photo removed.');
    }

    public function addShow(Request $request, ArtMail $mail): RedirectResponse
    {
        $artist = $this->artist($request);
        $values = ArtForm::show($request);

        abort_if(ArtShow::awaiting()->where('sent_by', $request->user()->id)->count() >= self::MAX_WAITING_SHOWS, 422,
            'You have many shows waiting already. Add more once they have been looked at.');
        $alreadyWaiting = $mail->waiting($artist, $request->user());

        $show = ArtShow::create($values + ['status' => ArtShow::WAITING, 'added_by' => $request->user()->id, 'sent_by' => $request->user()->id]);
        $show->artists()->attach($artist);
        if (! $alreadyWaiting) {
            $mail->tellReviewers($artist, $request->user());
        }

        return back()->with('success', 'Sent. The show will appear once it is approved.');
    }

    public function updateShow(Request $request, ArtShow $show, ArtMail $mail): RedirectResponse
    {
        $artist = $this->ownShow($request, $show);
        $values = ArtForm::show($request);
        $alreadyWaiting = $mail->waiting($artist, $request->user());

        if ($show->status === ArtShow::PUBLISHED) {
            $current = $show->written();
            $changed = array_filter($values, fn (?string $value, string $field) => (string) $value !== (string) $current[$field], ARRAY_FILTER_USE_BOTH);
            $show->update(['proposed' => $changed ?: null, 'note' => null, 'sent_by' => $request->user()->id]);
        } else {
            $show->update($values + ['status' => ArtShow::WAITING, 'note' => null, 'sent_by' => $request->user()->id]);
        }

        if (! $show->isAwaiting()) {
            return back()->with('success', 'Your show already says this. Nothing is waiting.');
        }
        if (! $alreadyWaiting) {
            $mail->tellReviewers($artist, $request->user());
        }

        return back()->with('success', 'Sent. Your changes will show once they are approved.');
    }

    public function removeShow(Request $request, ArtShow $show): RedirectResponse
    {
        $this->ownShow($request, $show);
        $show->delete();

        return back()->with('success', 'Show removed.');
    }

    /** An artist may change or remove a show that lists them and nobody else. */
    private function ownShow(Request $request, ArtShow $show): Artist
    {
        $artist = $this->artist($request);
        abort_unless($show->artists()->pluck('artists.id')->all() === [$artist->id], 404);

        return $artist;
    }

    private function artist(Request $request): Artist
    {
        return Artist::where('user_id', $request->user()->id)->firstOrFail();
    }
}
