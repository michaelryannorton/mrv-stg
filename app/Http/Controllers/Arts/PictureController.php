<?php

namespace App\Http\Controllers\Arts;

use App\Http\Controllers\Controller;
use App\Models\ArtPicture;
use App\Services\ArtPictures;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Administrators and editors (art.manage): the pictures on artwork and artist pages. */
class PictureController extends Controller
{
    public function __construct(private ArtPictures $pictures) {}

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
            'approved' => 'boolean',
        ]);

        $this->pictures->add([
            'artwork_id' => $data['artwork_id'] ?? null,
            'artist_id' => $data['artist_id'] ?? null,
            'url' => (string) ($data['url'] ?? ''),
            'link' => (string) ($data['link'] ?? ''),
            'credit' => $data['credit'],
            'license' => (string) ($data['license'] ?? ''),
            'approved' => (bool) ($data['approved'] ?? false),
        ], $request->file('picture'), $request->user());

        return back()->with('success', 'Picture added.');
    }

    public function update(Request $request, ArtPicture $picture): RedirectResponse
    {
        $data = $request->validate([
            'credit' => 'required|string|max:300',
            'link' => 'nullable|string|max:1000|url:http,https',
            'license' => 'nullable|string|max:60',
            'approved' => 'required|boolean',
        ]);

        $picture->update([
            'credit' => $data['credit'],
            'link' => (string) ($data['link'] ?? ''),
            'license' => (string) ($data['license'] ?? ''),
            'approved' => $data['approved'],
            // Saving a picture an artist sent is looking at it.
            'in_review' => false,
        ]);

        return back()->with('success', 'Picture saved.');
    }

    public function destroy(ArtPicture $picture): RedirectResponse
    {
        $this->pictures->remove($picture);

        return back()->with('success', 'Picture removed.');
    }
}
