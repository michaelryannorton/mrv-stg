import { eventDays } from '@/lib/events-browse';

interface TimedEvent {
    start_at: string;
    end_at?: string | null;
    timezone: string;
    all_day: boolean;
}

/**
 * Always renders in the event's own local timezone, not the viewer's browser timezone — a concert
 * at 7pm Pacific should read as 7pm to every visitor, wherever they're browsing from.
 */
export function formatWhen(event: TimedEvent): string {
    const through = formatThrough(event);

    return through ? `${formatStart(event)} – ${through}` : formatStart(event);
}

/** The closing day of an event that runs more than a day, otherwise null (a show ending after midnight is one day). */
export function formatThrough(event: TimedEvent): string | null {
    if (!event.end_at || Date.parse(event.end_at) - Date.parse(event.start_at) <= 86_400_000) return null;

    const [first, last] = eventDays({ start_at: event.start_at, end_at: event.end_at, timezone: event.timezone });
    if (first === last) return null;

    return new Date(`${last}T00:00:00Z`).toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric', timeZone: 'UTC' });
}

function formatStart(event: TimedEvent): string {
    const date = new Date(event.start_at);
    const timeZone = event.timezone || 'America/Los_Angeles';

    if (event.all_day) {
        return date.toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric', timeZone });
    }

    return date.toLocaleString(undefined, {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        timeZone,
    });
}

/** Month and day, in the event's own timezone. */
export function formatShortDate(event: TimedEvent): string {
    const timeZone = event.timezone || 'America/Los_Angeles';
    return new Date(event.start_at).toLocaleDateString(undefined, { month: 'short', day: 'numeric', timeZone });
}

/** Just the time-of-day portion, for calendar-grid rows that already show the date via their cell/column. */
export function formatEventTime(event: TimedEvent): string {
    if (event.all_day) return 'All day';

    const timeZone = event.timezone || 'America/Los_Angeles';
    return new Date(event.start_at).toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit', timeZone });
}

/** A straight-line distance, with one decimal place only when it is short. */
export function formatMiles(miles: number): string {
    return `${miles < 10 ? miles.toFixed(1) : Math.round(miles)} mi`;
}
