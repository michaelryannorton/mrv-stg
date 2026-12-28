<?php

namespace App\Http\Controllers\Collections;

use App\Http\Controllers\Controller;
use App\Models\PlacePicture;
use App\Models\User;
use App\Rules\ImageDeclared;
use App\Support\Collections\PictureWatch;
use App\Support\Pictures\ImageDeclaration;
use App\Support\Pictures\PictureRights;
use App\Support\Pictures\PlacePictures;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Administrators and editors: the pictures on the page of an outdoor place, a gallery or a market. One controller for
 * the three; the route says which (`type`: outing, gallery or market) and the collection middleware of that route group
 * decides who may use it.
 */
class PlacePictureController extends Controller
{
    public function __construct(private PlacePictures $pictures) {}

    /** @return array<string, mixed> a picture as the edit screen shows it */
    public static function row(PlacePicture $picture): array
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
            'declared' => ImageDeclaration::exists('place_picture', $picture->id),
            'rights' => PictureRights::row($picture),
        ];
    }

    // The route says which type of record it is for (`defaults('type', ...)`), and that value comes after the others.

    /** @return array<string, mixed> */
    private function rules(string $type): array
    {
        return [
            'kind' => ['required', Rule::in(array_keys(PlacePicture::KINDS[$type]))],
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

    private function details(array $data, ?PlacePicture $current, User $by): array
    {
        $facts = [
            'license' => trim($data['license']), 'credit' => trim($data['creator']), 'source' => trim((string) ($data['source_url'] ?? '')),
            // A photograph of a work of art carries the artist's rights as well as the photographer's.
            'admin_only' => $data['kind'] === 'work',
        ];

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

    private function record(string $type, int $id): Model
    {
        $class = Relation::getMorphedModel($type);
        abort_if($class === null, 404);

        return $class::query()->findOrFail($id);
    }

    private function own(PlacePicture $picture, string $type): PlacePicture
    {
        abort_unless($picture->pictureable_type === $type, 404);

        return $picture;
    }

    public function store(Request $request, int $record, string $type): RedirectResponse
    {
        $model = $this->record($type, $record);
        $data = $request->validate($this->rules($type) + ['picture' => 'required|file|max:15360', 'no_ai' => [new ImageDeclared]]);

        $picture = $this->pictures->addUpload($model, $request->file('picture'), $this->details($data, null, $request->user()), $request->user());
        ImageDeclaration::record('place_picture', $picture->id, $request->user());
        PictureRights::history($model, $picture->id, 'No picture', PictureRights::summary($picture->rights_status, $picture->rights_basis, $picture->approved), $request->user());

        return back()->with('success', 'Picture added.');
    }

    public function update(Request $request, PlacePicture $picture, string $type): RedirectResponse
    {
        $picture = $this->own($picture, $type);
        $before = PictureRights::summary($picture->rights_status, $picture->rights_basis, $picture->approved);
        $picture->update($this->details($request->validate($this->rules($type)), $picture, $request->user()));
        $after = PictureRights::summary($picture->rights_status, $picture->rights_basis, $picture->approved);
        PictureRights::history($picture->pictureable, $picture->id, $before, $after, $request->user());
        $note = PictureWatch::settle($picture->pictureable, $request->user());

        return back()->with('success', 'Picture saved.'.$note);
    }

    /** Makes this the card's picture and puts it first on the page. */
    public function main(PlacePicture $picture, string $type): RedirectResponse
    {
        $this->pictures->makeMain($this->own($picture, $type));

        return back()->with('success', 'Main picture changed.');
    }

    public function move(Request $request, PlacePicture $picture, string $type): RedirectResponse
    {
        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];
        $this->pictures->move($this->own($picture, $type), $direction);

        return back();
    }

    public function destroy(Request $request, PlacePicture $picture, string $type): RedirectResponse
    {
        $record = $this->own($picture, $type)->pictureable;
        $this->pictures->remove($picture);
        $note = PictureWatch::settle($record, $request->user());

        return back()->with('success', 'Picture removed.'.$note);
    }
}
