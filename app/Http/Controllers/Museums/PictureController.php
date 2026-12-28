<?php

namespace App\Http\Controllers\Museums;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\ListingPicture;
use App\Models\User;
use App\Rules\ImageDeclared;
use App\Support\Collections\PictureWatch;
use App\Support\Listings\ListingPictures;
use App\Support\Pictures\ImageDeclaration;
use App\Support\Pictures\PictureRights;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Administrators and editors: the pictures on a museum's page. */
class PictureController extends Controller
{
    public function __construct(private ListingPictures $pictures) {}

    /** @return array<string, mixed> a picture as the edit screen shows it */
    public static function row(ListingPicture $picture): array
    {
        return [
            'id' => $picture->id,
            'url' => $picture->media?->thumbnail() ?? '',
            'kind' => $picture->kind,
            'caption' => $picture->caption,
            'alt' => $picture->alt,
            'creator' => $picture->creator,
            'provider' => $picture->provider,
            'license' => $picture->license,
            'license_url' => $picture->license_url,
            'source_url' => $picture->source_url,
            'approved' => $picture->approved,
            'is_main' => $picture->is_main,
            'rights' => PictureRights::row($picture),
        ];
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(array_keys(ListingPicture::KINDS))],
            'caption' => 'nullable|string|max:300',
            'alt' => 'required|string|max:300',
            'creator' => 'required|string|max:300',
            'provider' => 'nullable|string|max:100',
            'license' => 'required|string|max:100',
            'license_url' => 'nullable|string|max:300|url:http,https',
            'source_url' => 'nullable|string|max:500|url:http,https',
            'approved' => 'boolean',
        ] + PictureRights::rules();
    }

    private function details(array $data, ?ListingPicture $current, User $by): array
    {
        $facts = ['license' => trim($data['license']), 'credit' => trim($data['creator']), 'source' => trim((string) ($data['source_url'] ?? ''))];

        return [
            'kind' => $data['kind'],
            'caption' => trim((string) ($data['caption'] ?? '')),
            'alt' => trim($data['alt']),
            'creator' => trim($data['creator']),
            'provider' => trim((string) ($data['provider'] ?? '')),
            'license' => trim($data['license']),
            'license_url' => trim((string) ($data['license_url'] ?? '')),
            'source_url' => trim((string) ($data['source_url'] ?? '')),
            'approved' => (bool) ($data['approved'] ?? false),
        ] + PictureRights::resolve($data, $facts, $current, $by);
    }

    public function store(Request $request, Listing $listing): RedirectResponse
    {
        abort_unless($listing->collection === Listing::MUSEUMS, 404);
        $data = $request->validate($this->rules() + ['picture' => 'required|file|max:15360', 'no_ai' => [new ImageDeclared]]);

        $picture = $this->pictures->addUpload($listing, $request->file('picture'), $this->details($data, null, $request->user()), $request->user());
        ImageDeclaration::record('listing_picture', $picture->id, $request->user());
        PictureRights::history($listing, $picture->id, 'No picture', PictureRights::summary($picture->rights_status, $picture->rights_basis, $picture->approved), $request->user());

        return back()->with('success', 'Picture added.');
    }

    public function update(Request $request, ListingPicture $picture): RedirectResponse
    {
        $before = PictureRights::summary($picture->rights_status, $picture->rights_basis, $picture->approved);
        $picture->update($this->details($request->validate($this->rules()), $picture, $request->user()));
        PictureRights::history($picture->listing, $picture->id, $before, PictureRights::summary($picture->rights_status, $picture->rights_basis, $picture->approved), $request->user());
        $note = PictureWatch::settle($picture->listing, $request->user());

        return back()->with('success', 'Picture saved.'.$note);
    }

    /** Makes this the card's picture and puts it first on the page. */
    public function main(ListingPicture $picture): RedirectResponse
    {
        $this->pictures->makeMain($picture);

        return back()->with('success', 'Main picture changed.');
    }

    public function move(Request $request, ListingPicture $picture): RedirectResponse
    {
        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];
        $this->pictures->move($picture, $direction);

        return back();
    }

    public function destroy(Request $request, ListingPicture $picture): RedirectResponse
    {
        $listing = $picture->listing;
        $this->pictures->remove($picture);
        $note = PictureWatch::settle($listing, $request->user());

        return back()->with('success', 'Picture removed.'.$note);
    }
}
