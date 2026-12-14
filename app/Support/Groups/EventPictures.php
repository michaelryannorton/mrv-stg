<?php

namespace App\Support\Groups;

use App\Models\Event;
use App\Models\EventSetting;
use App\Models\Report;
use App\Services\Content\MediaStore;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * An event's cover picture, drawn again by MediaStore (so no camera or location data is kept) and stored on the public
 * disk under an unguessable name. The dates of a repeating event may share one, so a file goes only when no date and no
 * report holds it.
 */
class EventPictures
{
    public function __construct(private MediaStore $media) {}

    public function replace(Event $event, string $path, ?string $alt, bool $laterDates): void
    {
        ['files' => $files] = $this->media->redraw($path);

        $key = Str::lower(Str::random(24));
        foreach ($files as $width => $contents) {
            Storage::disk('public')->put("group-events/{$key}/{$width}.webp", $contents);
        }
        $this->set($event, ['picture_key' => $key, 'picture_widths' => array_keys($files), 'picture_alt' => $alt], $laterDates);
    }

    public function remove(Event $event, bool $laterDates): void
    {
        $this->set($event, ['picture_key' => null, 'picture_widths' => null, 'picture_alt' => null], $laterDates);
    }

    /** @return array{src: string, srcSet: string, alt: string}|null */
    public static function sources(?EventSetting $settings): ?array
    {
        if (! $settings?->picture_key || ! $settings->picture_widths) {
            return null;
        }
        $url = fn (int $width) => "/storage/group-events/{$settings->picture_key}/{$width}.webp";

        return [
            'src' => $url(max($settings->picture_widths)),
            'srcSet' => collect($settings->picture_widths)->map(fn (int $width) => $url($width)." {$width}w")->implode(', '),
            'alt' => (string) $settings->picture_alt,
        ];
    }

    private function set(Event $event, array $values, bool $laterDates): void
    {
        /** @var Collection<int, Event> $events */
        $events = collect([$event]);
        if ($laterDates && $event->group_series_id !== null) {
            // A date changed on its own keeps what it has, as it does for every other change to the later ones.
            $events = $events->merge(Event::withoutGlobalScope(Event::PUBLIC_ONLY)->where('group_series_id', $event->group_series_id)
                ->where('series_index', '>', $event->series_index)->where('series_exception', false)->get());
        }

        $old = [];
        foreach ($events as $one) {
            $settings = $one->settings()->firstOrCreate([]);
            $old[] = $settings->picture_key;
            $settings->update($values);
        }
        $event->unsetRelation('settings');

        foreach (array_unique(array_filter($old)) as $key) {
            if (! EventSetting::where('picture_key', $key)->exists() && ! Report::where('snapshot->picture', 'like', "%{$key}%")->exists()) {
                Storage::disk('public')->deleteDirectory("group-events/{$key}");
            }
        }
    }
}
