<?php

namespace App\Services\Content;

use App\Models\ArtPicture;
use App\Models\ListingPicture;
use App\Models\Media;
use App\Models\Page;
use App\Models\PageVersion;
use App\Models\User;
use App\Support\Content\ContentException;
use App\Support\Content\PageData;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Turns an uploaded photo into WebP files at set widths. Only the picture itself is redrawn into the new files, so the
 * location, time and camera data a phone records are not stored; the uploaded original is not kept.
 */
class MediaStore
{
    public const WIDTHS = [480, 960, 1600];

    /** A larger picture would need more memory to redraw than a web request should take. */
    public const MAX_PIXELS = 30_000_000;

    private const QUALITY = 82;

    public function add(UploadedFile $file, User $user): Media
    {
        return $this->addFile($file->getRealPath(), $file->getClientOriginalName(), $user);
    }

    /** A picture that is already a file (the museum pictures kept in the project), added without a signed-in person. */
    public function addFile(string $path, string $originalName, ?User $user = null): Media
    {
        ['width' => $width, 'height' => $height, 'files' => $files] = $this->redraw($path);

        $key = Str::lower(Str::random(24));
        $bytes = 0;
        foreach ($files as $target => $contents) {
            Storage::disk('public')->put("media/{$key}/{$target}.webp", $contents);
            $bytes += strlen($contents);
        }

        return Media::create([
            'key' => $key,
            'original_name' => Str::limit($originalName, 200, ''),
            'width' => $width,
            'height' => $height,
            'widths' => array_keys($files),
            'bytes' => $bytes,
            'uploaded_by' => $user?->id,
        ]);
    }

    /**
     * A picture drawn again as WebP at the standard widths, upright and without the file's metadata (camera,
     * location). Refuses anything that is not a JPEG, PNG or WebP of a workable size.
     *
     * @return array{width: int, height: int, files: array<int, string>} the largest size, and the contents by width
     */
    public function redraw(string $path): array
    {
        $size = @getimagesize($path);
        if (! $size || ! in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new ContentException(__('pictures.type'));
        }
        if ($size[0] * $size[1] > self::MAX_PIXELS) {
            throw new ContentException(__('pictures.too_many_pixels'));
        }
        $this->allowMemoryFor($size[0] * $size[1]);
        $image = match ($size[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
        };
        if (! $image) {
            throw new ContentException(__('pictures.unreadable'));
        }
        imagepalettetotruecolor($image);
        if ($size[2] === IMAGETYPE_JPEG) {
            $image = $this->upright($image, $path);
        }

        $width = imagesx($image);
        $largest = min($width, max(self::WIDTHS));
        $widths = array_values(array_filter(self::WIDTHS, fn (int $w) => $w < $largest));
        $widths[] = $largest;

        $files = [];
        foreach ($widths as $target) {
            $files[$target] = $this->webp($image, $target);
        }

        return ['width' => $largest, 'height' => (int) round(imagesy($image) * $largest / $width), 'files' => $files];
    }

    /**
     * Where the picture is in use: a page whose published version, scheduled publish or draft holds it, the share
     * picture, and the art pages. Earlier page versions do not hold it (Michael, 2026-12-08): restoring one leaves a
     * deleted picture empty.
     *
     * @return list<string>
     */
    public function usedBy(Media $media): array
    {
        $prefix = Media::URL_PREFIX.$media->key.'/';
        $holds = function (mixed $value) use (&$holds, $media, $prefix): bool {
            if (is_string($value)) {
                return str_contains($value, $prefix);
            }
            if (! is_array($value)) {
                return false;
            }
            if (in_array($value['type'] ?? null, PageData::PICTURE_BLOCKS, true) && ($value['props']['media'] ?? null) === $media->id) {
                return true;
            }
            foreach ($value as $inner) {
                if ($holds($inner)) {
                    return true;
                }
            }

            return false;
        };

        $versions = app(PageVersions::class);
        $locales = PageVersion::query()->distinct()->pluck('locale');
        $pages = [];
        foreach (Page::query()->lazyById(100) as $page) {
            $where = [];
            foreach ($locales as $locale) {
                $current = [
                    'published' => $versions->live($page, $locale),
                    'scheduled' => $versions->scheduled($page, $locale),
                    'draft' => $versions->draft($page, $locale),
                ];
                foreach ($current as $kind => $version) {
                    if ($version && ($holds($version->data) || $holds($version->prepared))) {
                        $where[$kind] = $kind;
                    }
                }
            }
            if ($where !== []) {
                $pages[] = "{$page->name} (".implode(', ', $where).')';
            }
        }

        if (app(SiteSettings::class)->usesPicture($media)) {
            $pages[] = 'Site settings (the share picture)';
        }

        $art = ArtPicture::with(['artwork', 'artist'])->where('media_id', $media->id)->get()
            ->map(fn (ArtPicture $picture) => $picture->artwork?->title ?? $picture->artist?->name)
            ->filter()->unique()->values()->all();

        $listed = ListingPicture::with('listing')->where('media_id', $media->id)->get()
            ->map(fn (ListingPicture $picture) => $picture->listing?->name)
            ->filter()->unique()->values()->all();

        return [...$pages, ...$art, ...$listed];
    }

    public function delete(Media $media): void
    {
        $pages = $this->usedBy($media);
        if ($pages !== []) {
            throw new ContentException('This picture is used by: '.implode(', ', $pages).'. Remove it there first. A published page keeps it until you publish without it or take the page offline.');
        }
        Storage::disk('public')->deleteDirectory("media/{$media->key}");
        $media->delete();
    }

    /** Redrawing needs about five bytes a pixel, twice over when the picture is also turned. */
    private function allowMemoryFor(int $pixels): void
    {
        $needed = memory_get_usage() + $pixels * 10 + 32 * 1024 * 1024;
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        if ($limit > 0 && $limit < $needed && ini_set('memory_limit', (string) $needed) === false) {
            throw new ContentException(__('pictures.too_large_for_server'));
        }
    }

    /** Phones store a sideways picture with a note saying how to turn it; the note is not kept, so turn the picture. */
    private function upright(GdImage $image, string $path): GdImage
    {
        $orientation = function_exists('exif_read_data') ? (@exif_read_data($path)['Orientation'] ?? 1) : 1;
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }
        // imagerotate turns counter-clockwise.
        $angle = match ($orientation) {
            3 => 180,
            6, 7 => 270,
            5, 8 => 90,
            default => 0,
        };

        return $angle === 0 ? $image : imagerotate($image, $angle, 0);
    }

    private function webp(GdImage $image, int $width): string
    {
        $height = (int) round(imagesy($image) * $width / imagesx($image));
        $canvas = imagecreatetruecolor($width, max(1, $height));
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $width, max(1, $height), imagesx($image), imagesy($image));
        ob_start();
        imagewebp($canvas, null, self::QUALITY);

        return (string) ob_get_clean();
    }
}
