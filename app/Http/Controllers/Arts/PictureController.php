<?php

namespace App\Http\Controllers\Arts;

use App\Http\Controllers\Controller;
use App\Models\ArtPicture;
use App\Rules\ImageDeclared;
use App\Services\ArtMail;
use App\Services\ArtPictures;
use App\Support\Collections\PictureWatch;
use App\Support\Pictures\ImageDeclaration;
use App\Support\Pictures\PictureRights;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Administrators and editors (art.manage): the pictures on artwork and artist pages. */
class PictureController extends Controller
{
    public function __construct(private ArtPictures $pictures, private ArtMail $mail) {}

    /** @return array<string, mixed> a picture as the dashboard forms show it */
    public static function row(ArtPicture $picture): array
    {
        return [
            'id' => $picture->id,
            'url' => $picture->address(),
            'uploaded' => $picture->media_id !== null,
            'link' => $picture->link,
            'credit' => $picture->credit,
            'license' => $picture->license,
            'approved' => $picture->approved,
            'in_review' => $picture->in_review,
            'license_url' => $picture->license_url,
            'rights' => PictureRights::row($picture),
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'artwork_id' => 'nullable|integer|exists:artworks,id|required_without:artist_id|prohibits:artist_id',
            'artist_id' => 'nullable|integer|exists:artists,id',
            'picture' => 'nullable|file|max:15360|required_without:url',
            'url' => 'nullable|string|max:1000|url:http,https',
            'credit' => 'required|string|max:300',
            'link' => 'nullable|string|max:1000|url:http,https',
            'license' => 'nullable|string|max:60',
            'license_url' => 'nullable|string|max:300|url:http,https',
            'approved' => 'boolean',
            'no_ai' => [new ImageDeclared(['picture'], ['url'])],
        ] + PictureRights::rules());
        $facts = ['license' => (string) ($data['license'] ?? ''), 'credit' => $data['credit'], 'source' => (string) ($data['link'] ?? '')];

        $picture = $this->pictures->add([
            'artwork_id' => $data['artwork_id'] ?? null,
            'artist_id' => $data['artist_id'] ?? null,
            'url' => (string) ($data['url'] ?? ''),
            'link' => (string) ($data['link'] ?? ''),
            'credit' => $data['credit'],
            'license' => (string) ($data['license'] ?? ''),
            'license_url' => (string) ($data['license_url'] ?? ''),
            'approved' => (bool) ($data['approved'] ?? false),
        ] + PictureRights::resolve($data, $facts, null, $request->user()), $request->file('picture'), $request->user());
        ImageDeclaration::record('art_picture', $picture->id, $request->user());
        PictureRights::history($picture->artwork, $picture->id, 'No picture', PictureRights::summary($picture->rights_status, $picture->rights_basis, $picture->approved), $request->user());

        return back()->with('success', 'Picture added.');
    }

    public function update(Request $request, ArtPicture $picture): RedirectResponse
    {
        $data = $request->validate([
            'credit' => 'required|string|max:300',
            'link' => 'nullable|string|max:1000|url:http,https',
            'license' => 'nullable|string|max:60',
            'license_url' => 'nullable|string|max:300|url:http,https',
            'approved' => 'required|boolean',
        ] + PictureRights::rules());
        $facts = ['license' => (string) ($data['license'] ?? ''), 'credit' => $data['credit'], 'source' => (string) ($data['link'] ?? '')];

        $waited = $picture->in_review;
        $before = PictureRights::summary($picture->rights_status, $picture->rights_basis, $picture->approved);

        $picture->update([
            'credit' => $data['credit'],
            'link' => (string) ($data['link'] ?? ''),
            'license' => (string) ($data['license'] ?? ''),
            'license_url' => (string) ($data['license_url'] ?? ''),
            'approved' => $data['approved'],
            // Saving a picture an artist sent is looking at it.
            'in_review' => false,
        ] + PictureRights::resolve($data, $facts, $picture, $request->user()));
        PictureRights::history($picture->artwork, $picture->id, $before, PictureRights::summary($picture->rights_status, $picture->rights_basis, $picture->approved), $request->user());
        if ($waited) {
            $this->mail->photoReviewed($picture->added_by, $request->user());
        }
        $note = PictureWatch::settle($picture->artwork, $request->user());

        return back()->with('success', 'Picture saved.'.$note);
    }

    /** Moves this picture to the front: the one on cards and at the head of the page. */
    public function main(ArtPicture $picture): RedirectResponse
    {
        abort_if($picture->in_review, 404);

        $this->pictures->makeMain($picture);

        return back()->with('success', 'Main picture changed.');
    }

    public function destroy(Request $request, ArtPicture $picture): RedirectResponse
    {
        [$waited, $sender, $artwork] = [$picture->in_review, $picture->added_by, $picture->artwork];
        $this->pictures->remove($picture);
        if ($waited) {
            $this->mail->photoReviewed($sender, $request->user());
        }
        $note = PictureWatch::settle($artwork, $request->user());

        return back()->with('success', 'Picture removed.'.$note);
    }
}
