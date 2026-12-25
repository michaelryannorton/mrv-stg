<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Rules\ImageDeclared;
use App\Services\Content\MediaStore;
use App\Support\Content\ContentException;
use App\Support\Pictures\ImageDeclaration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Administrators and editors: the pictures that pages can use, with the description, credit and license of each. */
class MediaController extends Controller
{
    public function __construct(private MediaStore $store) {}

    public function index(): Response
    {
        return Inertia::render('content/media/index', [
            'pictures' => self::library(),
            'licenses' => Media::LICENSES,
            // The server's own limit can be lower than ours.
            'maxUploadBytes' => (int) min(15 * 1024 * 1024, UploadedFile::getMaxFilesize()),
        ]);
    }

    /** For the editor's picture chooser, to take in pictures added after it was opened. */
    public function list(): JsonResponse
    {
        return response()->json(['pictures' => self::library()]);
    }

    /** @return list<array<string, mixed>> */
    public static function library(): array
    {
        return Media::query()->orderByDesc('id')->get()->map(fn (Media $media) => [
            'id' => $media->id,
            'name' => $media->original_name,
            'thumbnail' => $media->url(min($media->widths)),
            'url' => $media->url(),
            'srcSet' => $media->srcSet(),
            'width' => $media->width,
            'height' => $media->height,
            'alt' => $media->alt,
            'caption' => $media->caption,
            'credit' => $media->credit,
            'creditLine' => $media->creditLine(),
            'license' => $media->license,
            'source_url' => $media->source_url,
            'missing' => $media->missingDetails(),
        ])->all();
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['picture' => 'required|file|max:15360', 'no_ai' => [new ImageDeclared]]);

        try {
            $media = $this->store->add($request->file('picture'), $request->user());
            ImageDeclaration::record('media', $media->id, $request->user());
        } catch (ContentException $e) {
            throw ValidationException::withMessages(['picture' => $e->getMessage()]);
        }

        return back()->with('success', 'Picture added. Give it a description, credit and license before using it.');
    }

    public function update(Request $request, Media $media): RedirectResponse
    {
        $data = $request->validate([
            'alt' => 'nullable|string|max:300',
            'caption' => 'nullable|string|max:500',
            'credit' => 'nullable|string|max:300',
            'license' => ['nullable', Rule::in(array_keys(Media::LICENSES))],
            'source_url' => ['nullable', 'string', 'max:2000', 'url:http,https'],
        ]);

        $media->update([
            'alt' => $data['alt'] ?? '',
            'caption' => $data['caption'] ?? '',
            'credit' => $data['credit'] ?? '',
            'license' => $data['license'] ?? '',
            'source_url' => $data['source_url'] ?? null,
        ]);

        return back()->with('success', 'Picture details saved.');
    }

    public function destroy(Media $media): RedirectResponse
    {
        try {
            $this->store->delete($media);
        } catch (ContentException $e) {
            throw ValidationException::withMessages(['delete' => $e->getMessage()]);
        }

        return back()->with('success', 'Picture deleted.');
    }
}
