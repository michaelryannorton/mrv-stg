<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\Event;
use App\Support\EventCalendarFile;
use App\Support\Groups\Applications;
use App\Support\Groups\CalendarFile;
use App\Support\Groups\EventResponses;
use App\Support\Groups\Invitations;
use App\Support\Groups\MemberAccess;
use App\Support\Groups\Outsiders;
use App\Support\Groups\PublicGroup;
use App\Support\Groups\PublicGroupEvent;
use App\Support\Groups\PublicHosts;
use App\Support\Groups\Questions;
use App\Support\Groups\SharePicture;
use App\Support\Groups\StructuredData;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as Page;

/** A group's public events for people outside it: the page of one, and calendar files. */
class PublicEventController extends Controller
{
    /** How far back the calendar subscription goes. */
    private const PAST_DAYS = 90;

    public function page(Request $request, CommunityGroup $group, Event $event, bool $preview): Page
    {
        $page = PublicGroupEvent::page($event);
        $user = $preview ? null : $request->user();
        $outsider = $user !== null && Outsiders::is($group, $user);
        $answered = $outsider && $event->responses()->where('user_id', $user->id)->exists();
        $mayAnswer = $outsider && Outsiders::mayAnswer($group, $event, $user);
        $needsTerms = $mayAnswer && ! $user->hasRole('administrator') && ! Invitations::hasAcceptedTerms($user);
        if ($needsTerms) {
            // Where the terms screen sends them afterwards.
            redirect()->setIntendedUrl(route('groups.events.show', [$group->slug, $event->uuid]));
        }
        $rsvp = ($mayAnswer && ! $needsTerms) || $answered ? EventResponses::view($group, $event, $user) : null;
        // Someone who has said they are coming, or who has no place they may take, is offered to ask to join where the group takes requests.
        $join = null;
        if ($outsider && ! $preview && $group->takesApplications()) {
            $coming = $answered && $event->responses()->where('user_id', $user->id)->whereIn('answer', ['going', 'waitlisted', 'requested'])->exists();
            if ($coming || ($rsvp['noPlaceForYou'] ?? false)) {
                $join = Applications::pending($group, $user) !== null ? 'asked' : (Applications::maysApply($group, $user) ? 'ask' : null);
            }
        }
        // A listed group's page gives no events, but a public event of it still has its own.
        $named = $preview || PublicGroup::isListed($group);

        return Inertia::render('groups/events/public', [
            'group' => ['name' => $group->name, 'slug' => $group->slug],
            'event' => $page,
            'structuredData' => $preview ? null : StructuredData::event($group, $page),
            'takesAnswers' => $group->outsiders_can_answer && ! $event->settings?->invite_only,
            // Null for a visitor, a member looking, or a preview.
            'answering' => $outsider ? [
                'rsvp' => $rsvp,
                'needsTerms' => $needsTerms,
                // The group takes answers from members only.
                'membersOnly' => ! $group->outsiders_can_answer,
                // Whether to offer asking to join the group: ask, asked, or null.
                'join' => $join,
            ] : null,
            'signedIn' => $request->user() !== null,
            // For those going: what the public page leaves out (V8).
            'forThoseGoing' => $rsvp !== null && $rsvp['mine'] === 'going' ? PublicGroupEvent::forThoseGoing($event) : null,
            'contact' => $outsider && Questions::mayAsk($group, $user, $event)
                ? ['sent' => Questions::mine($group, $user), 'needsTerms' => ! Invitations::hasAcceptedTerms($user)]
                : null,
            'hosts' => PublicHosts::ofEvent($group, $event),
            'preview' => $preview ? ['shown' => PublicGroupEvent::find($group, $event->uuid) !== null] : null,
            'groupLinked' => $named,
            'calendarUrl' => ! $preview && $event->status === 'scheduled' && ! $page['over']
                ? route('groups.events.public-calendar', [$group->slug, $event->uuid])
                : null,
            // For the tags a link preview reads.
            'title' => $event->title,
            'shareUrl' => route('groups.events.show', [$group->slug, $event->uuid]),
            'description' => $page['excerpt'],
            'shareImage' => SharePicture::of($page['picture'], $page['picture']['alt'] ?? ''),
        ]);
    }

    /** "Add to calendar" for one public event, under Groups so that a community-only account can use it. */
    public function calendar(Request $request, string $group, string $uuid): Response
    {
        $event = PublicGroupEvent::find($this->group($request, $group), $uuid);
        abort_unless($event !== null && $event->status === 'scheduled', 404);

        return $this->file(EventCalendarFile::make($event), $event->title);
    }

    /** A Public group's public events, for a calendar app to subscribe to. */
    public function feed(Request $request, string $group): Response
    {
        $group = $this->group($request, $group);
        abort_unless(PublicGroup::isListed($group) && $group->visibility === 'public', 404);

        $host = Str::slug((string) parse_url((string) config('app.url'), PHP_URL_HOST), '.');
        $entries = PublicGroupEvent::query($group)
            ->where('events.start_at', '>=', now()->subDays(self::PAST_DAYS))
            ->orderBy('start_at')->limit(200)->get()
            ->map(function (Event $event) use ($group, $host) {
                $card = PublicGroupEvent::line($event);

                return [
                    'uid' => $card['uuid'].'@'.$host,
                    'start' => $card['start_at'],
                    'end' => $card['end_at'] ?? $card['start_at']->copy()->addHour(),
                    'changed' => $event->updated_at ?? now(),
                    'summary' => $card['title'],
                    'location' => $card['place'],
                    'description' => (string) $card['excerpt'],
                    'url' => route('groups.events.show', [$group->slug, $card['uuid']]),
                    'status' => match ($event->status) {
                        'cancelled' => 'CANCELLED',
                        'postponed' => 'TENTATIVE',
                        default => 'CONFIRMED',
                    },
                ];
            })->all();

        return $this->file(CalendarFile::make($group->name, $entries), $group->name);
    }

    private function group(Request $request, string $slug): CommunityGroup
    {
        $user = $request->user();
        abort_unless($user ? MemberAccess::maySeeGroups($user) : config('groups.enabled'), 404);

        return CommunityGroup::where('slug', $slug)->firstOrFail();
    }

    private function file(string $body, string $name): Response
    {
        $name = trim(Str::limit(Str::slug($name), 60, ''), '-') ?: 'events';

        return response($body, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'.ics"',
        ]);
    }
}
