<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventHost;
use App\Models\EventSetting;
use App\Models\GroupEventSeries;
use App\Models\ModerationLog;
use App\Models\User;
use App\Support\Content\MarkdownTree;
use App\Support\ExternalUrl;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * A group's events. They are ordinary rows of the events table with a group on them; Event's global scope keeps them
 * out of everything except this group's own screens unless the leader made them public.
 */
class GroupEvents
{
    /** Times are typed and shown as the valley's local time. */
    public const ZONE = 'America/Los_Angeles';

    private const PAST_SHOWN = 5;

    /** The longest an event runs, and the longest one that repeats. */
    public const MOST_DAYS = 14;

    private const MOST_DAYS_REPEATING = 6;

    /**
     * @param  Event|null  $existing  the event being changed; a new one cannot be dated in the past
     * @return array<string, mixed>
     */
    public static function rules(CommunityGroup $group, ?Event $existing, bool $mayPublish = true): array
    {
        $date = ['required', 'date_format:Y-m-d'];
        if ($existing === null) {
            $date[] = 'after_or_equal:'.CarbonImmutable::now(self::ZONE)->toDateString();
        }

        return [
            ...EventDetails::rules(),
            ...EventQuestions::rules(),
            ...EventAdmissions::rules(),
            'guest_questions' => 'boolean',
            'outdoors' => ['boolean'],
            // Not checked against the list while the weather database is away, so an event can still be saved.
            'weather_city_id' => ['nullable', 'integer', ...($towns = OutdoorWeather::towns()) === [] ? [] : [Rule::in(array_keys($towns))]],
            'title' => 'required|string|max:200',
            'description' => 'nullable|string|max:5000',
            'date' => $date,
            'start_time' => 'required|date_format:H:i',
            // Over several days, the end time is on the last of them and may be earlier than the start.
            'days' => ['nullable', 'integer', 'min:1', 'max:'.self::MOST_DAYS, function (string $attribute, mixed $value, callable $fail) use ($existing) {
                if ((int) $value > self::MOST_DAYS_REPEATING && (filled(request()->input('repeat')) || $existing?->group_series_id !== null)) {
                    $fail(__('groups.refused.repeat_too_long'));
                }
            }],
            'end_time' => (int) request()->input('days') > 1 ? 'required|date_format:H:i' : 'nullable|date_format:H:i|after:start_time',
            'place' => 'nullable|string|max:200',
            'address' => 'nullable|string|max:300',
            'join_url' => ['nullable', 'string', 'max:300', self::webAddress()],
            'signup_url' => ['nullable', 'string', 'max:300', self::webAddress()],
            // A group that is being set up, or has been retired, has nothing to show the public.
            // Only a leader puts something new in front of the public.
            'audience' => ['required', Rule::in(self::mayBePublic($group, $existing, $mayPublish) ? ['group', 'public'] : ['group']), function (string $attribute, mixed $value, callable $fail) {
                if ($value === 'public' && request()->boolean('invite_only')) {
                    $fail(__('groups.refused.invite_only_public'));
                }
            }],
            'invite_only' => 'boolean',
            'approval' => 'boolean',
            'guest_limit' => 'nullable|integer|min:0|max:5',
            'opens_days' => 'nullable|integer|min:1|max:180',
            'closes_hours' => ['nullable', 'integer', 'min:1', 'max:720', function (string $attribute, mixed $value, callable $fail) {
                $days = request()->input('opens_days');
                if (filled($days) && (int) $value >= 24 * (int) $days) {
                    $fail(__('groups.refused.signup_window'));
                }
            }],
            'draft' => ['boolean', function (string $attribute, mixed $value, callable $fail) use ($existing) {
                // Hiding an event that people have answered would drop it on them without a word. Cancel it instead.
                if ($value && $existing !== null && $existing->status !== 'draft'
                    && $existing->responses()->whereIn('answer', GroupNotices::TOLD_OF_CHANGES)->exists()) {
                    $fail(__('groups.refused.event_has_answers'));
                }
            }],
            'formatted' => 'boolean',
            'self_check_in' => 'boolean',
            'require_code' => 'boolean',
            'online_option' => ['boolean', function (string $attribute, mixed $value, callable $fail) {
                if ($value && blank(request()->input('join_url'))) {
                    $fail(__('groups.refused.online_needs_link'));
                }
            }],
            'online_capacity' => 'nullable|integer|min:1|max:1000',
            'waitlist_mode' => ['nullable', Rule::in(EventSetting::WAITLIST_MODES)],
            'offer_hours' => 'nullable|integer|min:1|max:168',
            'guest_check_in' => 'boolean',
            // The day a draft goes out by itself; read as the valley's time.
            'publish_at' => ['nullable', 'date_format:Y-m-d\\TH:i', function (string $attribute, mixed $value, callable $fail) {
                if (blank($value) || ! request()->boolean('draft')) {
                    return;
                }
                $at = CarbonImmutable::createFromFormat('Y-m-d\\TH:i', $value, self::ZONE);
                $start = filled(request()->input('date')) && filled(request()->input('start_time'))
                    ? CarbonImmutable::createFromFormat('Y-m-d H:i', request()->input('date').' '.request()->input('start_time'), self::ZONE)
                    : null;
                if ($at->isPast()) {
                    $fail(__('groups.refused.publish_past'));
                } elseif ($at->gt(now()->addYear())) {
                    $fail(__('groups.refused.publish_far'));
                } elseif ($start !== null && $at->gte($start)) {
                    $fail(__('groups.refused.publish_after_start'));
                }
            }],
            'capacity' => 'nullable|integer|min:1|max:1000',
            'repeat' => ['nullable', Rule::in(GroupEventSeries::FREQUENCIES)],
            'until' => 'nullable|date_format:Y-m-d|after_or_equal:date',
            // For a date of a series: this one only, or it and the later ones.
            'scope' => ['nullable', Rule::in(['one', 'following'])],
            'guest_list' => ['nullable', Rule::in(EventSetting::GUEST_LISTS)],
            'hide_location' => 'boolean',
        ];
    }

    private static function webAddress(): Closure
    {
        return function (string $attribute, mixed $value, callable $fail) {
            if (ExternalUrl::web($value) === null) {
                $fail(__('groups.refused.link_address'));
            }
        };
    }

    public static function mayBePublic(CommunityGroup $group, ?Event $existing, bool $mayPublish): bool
    {
        return $group->status === 'active' && ($mayPublish || $existing?->group_audience === 'public');
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'date.after_or_equal' => __('groups.refused.event_in_past'),
            'end_time.after' => __('groups.refused.event_end'),
            'audience.in' => __('groups.refused.event_audience'),
            'until.after_or_equal' => __('groups.refused.event_until'),
        ];
    }

    /** Did the last save change what a person who means to come needs to hear of? */
    public static function moved(Event $event): bool
    {
        return $event->wasChanged(['start_at', 'end_at', 'location_name_override', 'address_override', 'join_url']);
    }

    /**
     * @param  array<string, mixed>  $data  validated by rules()
     * @param  bool  $tell  false where the caller sends one message for several dates, or none
     */
    public static function save(CommunityGroup $group, User $actor, array $data, ?Event $event = null, bool $tell = true): Event
    {
        $event ??= new Event([
            'community_group_id' => $group->id,
            'created_by_user_id' => $actor->id,
            'slug' => Str::limit(Str::slug($data['title']), 80, '').'-'.Str::lower(Str::random(8)),
        ]);
        $isNew = ! $event->exists;
        $draft = (bool) ($data['draft'] ?? false);
        $at = fn (?string $time, int $later = 0) => blank($time)
            ? null
            : CarbonImmutable::createFromFormat('Y-m-d H:i', "{$data['date']} {$time}", self::ZONE)->addDays($later);
        $days = max(1, (int) ($data['days'] ?? 1));
        $postponed = $event->status === 'postponed';
        // A postponed event goes back on when it is given a different start that is still to come.
        $newDate = $postponed && ! $at($data['start_time'])->equalTo($event->start_at) && $at($data['start_time'])->isFuture();

        $event->fill([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'start_at' => $at($data['start_time']),
            'end_at' => $at($data['end_time'] ?? null, $days - 1),
            'timezone' => self::ZONE,
            'location_name_override' => $data['place'] ?? null,
            'address_override' => $data['address'] ?? null,
            'join_url' => $data['join_url'] ?? null,
            'group_audience' => $data['audience'],
            'status' => match (true) {
                $draft => 'draft',
                $event->status === 'cancelled' => 'cancelled',
                $postponed && ! $newDate => 'postponed',
                default => 'scheduled',
            },
            // One that an editor has taken down stays down however often it is saved.
            'editorial_status' => $event->editorial_status === 'rejected' ? 'rejected' : ($draft ? 'approved' : 'published'),
            'published_at' => $draft ? null : ($event->published_at ?? now()),
        ])->save();
        // Read before anything else is saved: what a person who means to come needs to hear of.
        $moved = ! $isNew && self::moved($event);

        // The topics chosen for this event; a new one that names none takes the group's.
        if (array_key_exists('category_ids', $data)) {
            $event->categories()->sync($data['category_ids']);
        } elseif ($isNew) {
            $event->categories()->sync($group->categories()->pluck('categories.id'));
        }
        $number = fn (string $key) => blank($data[$key] ?? null) ? null : (int) $data[$key];
        $inviteOnly = (bool) ($data['invite_only'] ?? false);
        $event->settings()->updateOrCreate([], [
            'capacity' => $number('capacity'),
            'invite_only' => $inviteOnly,
            'approval' => (bool) ($data['approval'] ?? false),
            'guest_limit' => $number('guest_limit') ?? 0,
            'opens_days' => $number('opens_days'),
            'closes_hours' => $number('closes_hours'),
            'guest_list' => $data['guest_list'] ?? 'members',
            'hide_location' => (bool) ($data['hide_location'] ?? false),
            'signup_url' => $data['signup_url'] ?? null,
            'questions' => EventQuestions::clean($data['questions'] ?? null),
            'waiver' => trim((string) ($data['waiver'] ?? '')) ?: null,
            'formatted' => (bool) ($data['formatted'] ?? false),
            'self_check_in' => (bool) ($data['self_check_in'] ?? false),
            // The code is made once, when it is first asked for, and kept while it is.
            'online_option' => $online = (bool) ($data['online_option'] ?? false) && filled($data['join_url'] ?? null),
            'online_capacity' => $online ? $number('online_capacity') : null,
            'require_code' => $needsCode = (bool) ($data['self_check_in'] ?? false) && (bool) ($data['require_code'] ?? false),
            'check_in_code' => $needsCode ? ($event->settings?->check_in_code ?: CheckIns::newCode()) : null,
            'admissions' => EventAdmissions::clean($data['admissions'] ?? null),
            'guest_questions' => (bool) ($data['guest_questions'] ?? false),
            'waitlist_mode' => $data['waitlist_mode'] ?? 'auto',
            'offer_hours' => $number('offer_hours') ?? 24,
            'guest_check_in' => (bool) ($data['guest_check_in'] ?? false),
            'publish_at' => $draft && filled($data['publish_at'] ?? null)
                ? CarbonImmutable::createFromFormat('Y-m-d\\TH:i', $data['publish_at'], self::ZONE)->utc()
                : null,
            'outdoors' => (bool) ($data['outdoors'] ?? false),
            'weather_city_id' => ($data['outdoors'] ?? false) ? $number('weather_city_id') : null,
            ...EventDetails::settings($data),
        ]);
        $event->unsetRelation('settings');
        if ($inviteOnly) {
            EventInvites::keepAnswered($event);
        }
        if (! $event->settings?->approval) {
            EventResponses::admitRequested($event);
        }
        if ($newDate || $draft) {
            $event->settings()->update(['postponed_at' => null]);
            $event->unsetRelation('settings');
        }
        // Offers are only made where the event gives them; going back to another way ends those outstanding.
        if (($event->settings?->waitlist_mode ?? 'auto') !== 'offer') {
            $event->responses()->whereNotNull('offered_at')->update(['offered_at' => null, 'offer_expires_at' => null]);
        }
        // A higher limit, or none, lets the people waiting in.
        EventResponses::moveUp($event);
        if (! $isNew && $event->group_audience !== 'public') {
            Outsiders::withdraw($group, $event);
        }
        if ($newDate && $event->status === 'scheduled') {
            GroupNotices::rescheduled($event, $actor);
        } elseif ($tell && $moved && $event->status === 'scheduled') {
            GroupNotices::queueForAnswered($event, 'changed', $actor, roomOnly: ! $event->wasChanged(['start_at', 'end_at', 'join_url']));
        }

        return $event;
    }

    /**
     * Publishes the drafts whose day has come, and tells the members as publishing by hand would. A draft whose start
     * has passed, or whose group is no longer active, stays a draft and loses its day.
     *
     * @return int how many were published
     */
    public static function publishDue(): int
    {
        $published = 0;
        $due = Event::withoutGlobalScope(Event::PUBLIC_ONLY)->whereNotNull('community_group_id')->where('status', 'draft')
            ->whereHas('settings', fn ($settings) => $settings->whereNotNull('publish_at')->where('publish_at', '<=', now()))
            ->with('group')->get();

        foreach ($due as $event) {
            $event->settings()->update(['publish_at' => null]);
            $group = $event->group;
            if ($group === null || $group->status !== 'active' || $event->start_at->isPast()) {
                continue;
            }
            $event->forceFill([
                'status' => 'scheduled',
                'editorial_status' => $event->editorial_status === 'rejected' ? 'rejected' : 'published',
                'published_at' => now(),
            ])->save();
            $by = User::find($event->created_by_user_id);
            if ($by !== null) {
                GroupNotices::announceNew($group, $event->refresh(), $by);
            }
            ModerationLog::record('event_published', $group, null, null, $event->title);
            $published++;
        }

        return $published;
    }

    /**
     * The description as elements, for an event whose leader asked for it to be read as formatted text; null otherwise.
     * Pictures are left out, since a picture would be fetched from wherever it was said to be.
     *
     * @return list<array<string, mixed>>|null
     */
    public static function descriptionNodes(Event $event, ?string $text = null): ?array
    {
        $text ??= (string) $event->description;
        if (! $event->settings?->formatted || trim($text) === '') {
            return null;
        }
        $text = preg_replace('/!\[([^\]]*)\]\([^)]*\)/u', '$1', $text);
        $text = preg_replace('/!\[([^\]]*)\]\[[^\]]*\]/u', '$1', $text);

        return MarkdownTree::make($text);
    }

    /** @return array<string, mixed> what the form starts from */
    public static function formValues(Event $event): array
    {
        $start = $event->start_at->copy()->timezone(self::ZONE);

        return [
            'uuid' => $event->uuid,
            'title' => $event->title,
            'description' => $event->description ?? '',
            'date' => $start->format('Y-m-d'),
            'start_time' => $start->format('H:i'),
            'end_time' => $event->end_at?->copy()->timezone(self::ZONE)->format('H:i') ?? '',
            'days' => self::days($event),
            'place' => $event->location_name_override ?? '',
            'address' => $event->address_override ?? '',
            'join_url' => $event->join_url ?? '',
            'audience' => $event->group_audience,
            'draft' => $event->status === 'draft',
            'capacity' => (string) $event->settings?->capacity,
            'guest_list' => $event->settings?->guest_list ?? 'members',
            'hide_location' => (bool) $event->settings?->hide_location,
            'invite_only' => (bool) $event->settings?->invite_only,
            'approval' => (bool) $event->settings?->approval,
            'guest_limit' => (string) ($event->settings?->guest_limit ?: ''),
            'opens_days' => (string) $event->settings?->opens_days,
            'closes_hours' => (string) $event->settings?->closes_hours,
            'signup_url' => $event->settings?->signup_url ?? '',
            'questions' => $event->settings?->questions ?? [],
            'waiver' => $event->settings?->waiver ?? '',
            'formatted' => (bool) $event->settings?->formatted,
            'self_check_in' => (bool) $event->settings?->self_check_in,
            'require_code' => (bool) $event->settings?->require_code,
            'online_option' => (bool) $event->settings?->online_option,
            'online_capacity' => (string) ($event->settings?->online_capacity ?: ''),
            'admissions' => $event->settings?->admissions ?? [],
            'guest_questions' => (bool) $event->settings?->guest_questions,
            'waitlist_mode' => $event->settings?->waitlist_mode ?? 'auto',
            'offer_hours' => (string) ($event->settings?->offer_hours ?? 24),
            'guest_check_in' => (bool) $event->settings?->guest_check_in,
            'publish_at' => $event->settings?->publish_at?->copy()->timezone(self::ZONE)->format('Y-m-d\\TH:i') ?? '',
            'outdoors' => (bool) $event->settings?->outdoors,
            'weather_city_id' => (string) $event->settings?->weather_city_id,
            'venue_id' => $event->settings?->venue_id,
            'access' => EventDetails::accessForm($event->settings?->access),
            'ages' => $event->settings?->ages ?? '',
            'photos' => (bool) $event->settings?->photos,
            'category_ids' => $event->categories()->pluck('categories.id')->all(),
        ];
    }

    /**
     * The next two dates of each series, and any the person has answered: a weekly meeting does not push everything else
     * off the group's page.
     */
    private static function nearest(Collection $upcoming): Collection
    {
        $seen = [];

        return $upcoming->filter(function (Event $event) use (&$seen) {
            if ($event->group_series_id === null) {
                return true;
            }
            $seen[$event->group_series_id] = ($seen[$event->group_series_id] ?? 0) + 1;

            return $seen[$event->group_series_id] <= 2 || $event->responses->isNotEmpty();
        })->values();
    }

    /** Empty for an event that starts and ends on one day. */
    private static function days(Event $event): string
    {
        $days = $event->end_at === null ? 1 : (int) $event->start_at->copy()->timezone(self::ZONE)->startOfDay()
            ->diffInDays($event->end_at->copy()->timezone(self::ZONE)->startOfDay()) + 1;

        return $days > 1 ? (string) $days : '';
    }

    public static function when(Event $event): string
    {
        return $event->status === 'postponed'
            ? __('groups.postponed_was', ['when' => self::dates($event)])
            : self::dates($event);
    }

    private static function dates(Event $event): string
    {
        $start = $event->start_at->copy()->timezone(self::ZONE);
        if ($event->end_at === null) {
            return $start->isoFormat('LLLL');
        }
        $end = $event->end_at->copy()->timezone(self::ZONE);

        return __('groups.when', ['start' => $start->isoFormat('LLLL'), 'end' => $end->isoFormat($end->isSameDay($start) ? 'LT' : 'LLLL')]);
    }

    /**
     * One line of a group's list. The person's own answer comes from the responses loaded with the event.
     *
     * @return array<string, mixed>
     */
    public static function card(Event $event): array
    {
        return [
            'mine' => $event->relationLoaded('responses') ? $event->responses->first()?->answer : null,
            'uuid' => $event->uuid,
            'title' => $event->title,
            'when' => self::when($event),
            'place' => $event->location_name_override,
            'cancelled' => $event->status === 'cancelled',
            'postponed' => $event->status === 'postponed',
            'draft' => $event->status === 'draft',
            'repeats' => $event->group_series_id !== null,
        ];
    }

    /**
     * What is coming and what was lately. Drafts are for the people who schedule.
     *
     * @return array{upcoming: array<int, array<string, mixed>>, past: array<int, array<string, mixed>>}
     */
    public static function listFor(CommunityGroup $group, User $viewer, bool $withDrafts): array
    {
        $visible = fn () => EventInvites::visible($group->events(), $group, $viewer)
            ->with(['responses' => fn ($query) => $query->where('user_id', $viewer->id)])
            // A draft is for the leaders, and for whoever is to host it.
            ->when(! $withDrafts, fn ($query) => $query->where(fn ($any) => $any->where('events.status', '!=', 'draft')
                ->orWhereIn('events.id', EventHost::where('user_id', $viewer->id)->whereNotNull('event_id')->select('event_id'))
                ->orWhereIn('events.group_series_id', EventHost::where('user_id', $viewer->id)->whereNotNull('group_series_id')->select('group_series_id'))));

        return [
            // A postponed event stays with what is coming, whatever its old date.
            'upcoming' => self::nearest($visible()
                ->where(fn ($any) => $any->where('events.status', 'postponed')->orWhere(fn ($ahead) => $ahead->upcoming()))
                ->orderBy('start_at')->get())->map(self::card(...))->all(),
            'past' => $visible()->ended()->where('events.status', '!=', 'postponed')->orderByDesc('start_at')->limit(self::PAST_SHOWN)->get()
                ->map(self::card(...))->all(),
        ];
    }
}
