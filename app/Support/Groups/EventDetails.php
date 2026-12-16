<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\Venue;
use Illuminate\Validation\Rule;

/**
 * What a group says about one event beyond its time and place: the venue record it came from, access and facilities,
 * the ages it is for, whether photos are taken. All of it is for members; none reaches the public events list.
 */
class EventDetails
{
    /** Said as yes or no, or not said at all: an unticked box would read as "no". */
    public const YES_NO = ['step_free', 'restroom', 'parking', 'seating', 'shade'];

    /** Said in words, with the length allowed. */
    public const WORDS = ['noise' => 200, 'languages' => 100, 'notes' => 500];

    public const AGES = ['adults', 'family'];

    /** How many of the group's earlier places are offered again. */
    private const PLACES = 20;

    public static function rules(): array
    {
        $rules = [
            'venue_id' => ['nullable', 'integer', Rule::exists('venues', 'id')->whereNull('deleted_at')],
            'access' => 'nullable|array',
            'ages' => ['nullable', Rule::in(self::AGES)],
            'photos' => 'boolean',
            'category_ids' => 'array',
            'category_ids.*' => 'integer|exists:categories,id',
        ];
        foreach (self::YES_NO as $key) {
            $rules["access.{$key}"] = ['nullable', Rule::in(['yes', 'no'])];
        }
        foreach (self::WORDS as $key => $most) {
            $rules["access.{$key}"] = "nullable|string|max:{$most}";
        }

        return $rules;
    }

    /** @return array<string, mixed> what event_settings keeps of what was sent */
    public static function settings(array $data): array
    {
        $access = array_filter(
            array_intersect_key($data['access'] ?? [], array_flip([...self::YES_NO, ...array_keys(self::WORDS)])),
            filled(...),
        );

        return [
            'venue_id' => self::venueFor($data),
            'access' => $access === [] ? null : $access,
            'ages' => $data['ages'] ?? null,
            'photos' => (bool) ($data['photos'] ?? false),
        ];
    }

    /**
     * What the event says of access, or where it says nothing, what is known of its venue record.
     *
     * @return array<string, string>
     */
    public static function accessOf(Event $event): array
    {
        $own = $event->settings?->access;
        if (filled($own)) {
            return $own;
        }

        $venue = $event->settings?->venue_id ? Venue::find($event->settings->venue_id) : null;

        return $venue === null || $venue->venue_type === 'online' || $event->settings?->hide_location ? [] : array_filter($venue->access ?? [], filled(...));
    }

    /** @return array<string, string> every access field, for a form to start from */
    public static function accessForm(?array $access): array
    {
        return array_merge(array_fill_keys([...self::YES_NO, ...array_keys(self::WORDS)], ''), $access ?? []);
    }

    /** The venue record is kept only while the place still carries its name. */
    private static function venueFor(array $data): ?int
    {
        $venue = blank($data['venue_id'] ?? null) ? null : Venue::find($data['venue_id']);

        return $venue !== null && mb_strtolower(trim($venue->name)) === mb_strtolower(trim((string) ($data['place'] ?? '')))
            ? $venue->id
            : null;
    }

    /**
     * Places to fill the form from: those this group has used, and the site's venue records. A person who does not lead
     * the group is not offered a place whose address was kept for those going, nor one from a draft.
     *
     * @return array{own: list<array<string, mixed>>, venues: list<array<string, mixed>>}
     */
    public static function places(CommunityGroup $group, GroupRules $rules): array
    {
        // An invitation-only event's place is not offered to someone who is not a leader.
        $own = $group->events()->with('settings')
            ->when(! $rules->editsSettings(), fn ($query) => $query->whereNotExists(fn ($settings) => $settings->selectRaw('1')->from('event_settings')
                ->whereColumn('event_settings.event_id', 'events.id')->where('event_settings.invite_only', true)))
            ->whereNotNull('location_name_override')
            ->when(! $rules->editsSettings(), fn ($query) => $query->where('events.status', '!=', 'draft'))
            ->latest('start_at')->limit(200)->get()
            ->filter(fn (Event $event) => $rules->editsSettings() || ! $event->settings?->hide_location)
            ->unique(fn (Event $event) => mb_strtolower($event->location_name_override.'|'.$event->address_override))
            ->take(self::PLACES)
            ->map(fn (Event $event) => [
                'name' => $event->location_name_override,
                'address' => $event->address_override ?? '',
                'venue_id' => $event->settings?->venue_id,
                'access' => self::accessForm($event->settings?->access),
            ])->values()->all();

        $venues = Venue::where(fn ($query) => $query->whereNull('venue_type')->orWhere('venue_type', '!=', 'online'))
            ->orderBy('name')->get()
            ->map(fn (Venue $venue) => ['id' => $venue->id, 'name' => $venue->name, 'address' => self::address($venue), 'access' => self::accessForm($venue->access)])
            ->values()->all();

        return ['own' => $own, 'venues' => $venues];
    }

    private static function address(Venue $venue): string
    {
        return implode(', ', array_filter([
            $venue->address_line_1, $venue->address_line_2, $venue->city, trim($venue->state.' '.$venue->postal_code),
        ]));
    }
}
