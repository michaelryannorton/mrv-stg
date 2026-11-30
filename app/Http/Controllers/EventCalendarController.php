<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Support\EventCalendarFile;
use App\Support\PublicEventCard;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** "Add to calendar": one published event as an .ics download. Anything not published is a 404. */
class EventCalendarController extends Controller
{
    public function __invoke(string $uuid): Response
    {
        $event = Event::published()->with(PublicEventCard::RELATIONS)->where('uuid', $uuid)->firstOrFail();
        $name = trim(Str::limit(Str::slug($event->title), 60, ''), '-') ?: 'event';

        return response(EventCalendarFile::make($event), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'.ics"',
        ]);
    }
}
