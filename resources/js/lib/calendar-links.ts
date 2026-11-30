/**
 * "Add to Google Calendar": the address that opens Google Calendar's new-event form already filled in. Nothing is sent
 * until the visitor follows it. The other calendar programs take the file the server writes (EventCalendarFile).
 */
import { eventDays } from '@/lib/events-browse';
import { type EventItem } from '@/types/event';

/** A web address has a limited length, so a long description is cut and the link to the rest kept. */
const DESCRIPTION_LIMIT = 1000;

const compact = (day: string): string => day.replaceAll('-', '');
const nextDay = (day: string): string => new Date(Date.parse(`${day}T00:00:00Z`) + 86_400_000).toISOString().slice(0, 10);
const utc = (instant: string): string =>
    new Date(instant)
        .toISOString()
        .replace(/[-:]/g, '')
        .replace(/\.\d{3}/, '');

function dates(event: EventItem): string {
    if (event.all_day) {
        const [first, last] = eventDays(event);

        // As in a calendar file, the second date is the day after the last one.
        return `${compact(first)}/${compact(nextDay(last))}`;
    }

    const ends = event.end_at && Date.parse(event.end_at) > Date.parse(event.start_at) ? event.end_at : event.start_at;

    return `${utc(event.start_at)}/${utc(ends)}`;
}

function details(event: EventItem): string {
    const text = event.description ?? '';
    const cut = text.length > DESCRIPTION_LIMIT ? `${text.slice(0, DESCRIPTION_LIMIT).replace(/\s+\S*$/, '')}…` : text;

    return [cut, event.check_eligibility ? 'Check eligibility with the organizer.' : '', event.link ? `More information: ${event.link.url}` : '']
        .filter(Boolean)
        .join('\n\n');
}

export function googleCalendarUrl(event: EventItem): string {
    const params = new URLSearchParams({ action: 'TEMPLATE', text: event.title, dates: dates(event) });
    const notes = details(event);

    if (event.calendar_location) params.set('location', event.calendar_location);
    if (notes) params.set('details', notes);

    return `https://calendar.google.com/calendar/render?${params.toString()}`;
}
