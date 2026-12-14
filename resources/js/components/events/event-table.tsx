import ShowMore from '@/components/events/show-more';
import { googleCalendarUrl } from '@/lib/calendar-links';
import { formatEventTime, formatMiles, formatThrough } from '@/lib/event-formatting';
import { cityOf, distanceOf, UNKNOWN_CITY, type Point, type SortKey } from '@/lib/events-browse';
import { type EventItem } from '@/types/event';

const STEP = 100;

interface EventTableProps {
    /** Filtered and sorted. */
    events: EventItem[];
    sort: SortKey;
    descending: boolean;
    origin: Point | null;
    onSort: (sort: SortKey, descending: boolean) => void;
    limit: number;
    onMore: (limit: number) => void;
}

const date = (event: EventItem) =>
    new Date(event.start_at).toLocaleDateString(undefined, {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
        timeZone: event.timezone || 'America/Los_Angeles',
    });

/** One line for each date, with columns that sort. */
export default function EventTable({ events, sort, descending, origin, onSort, limit, onMore }: EventTableProps) {
    const shown = events.slice(0, limit);
    const current = sort === 'distance' && !origin ? 'date' : sort;

    const heading = (key: SortKey, label: string) => (
        <th scope="col" aria-sort={current === key ? (descending ? 'descending' : 'ascending') : 'none'}>
            <button type="button" className="table-sort" onClick={() => onSort(key, current === key ? !descending : false)}>
                {label}
                <span aria-hidden="true">{current === key ? (descending ? ' ▼' : ' ▲') : ''}</span>
            </button>
        </th>
    );

    return (
        <>
            <div className="table-scroll" tabIndex={0} role="region" aria-label="Events table">
                <table className="data-table events-table">
                    <thead>
                        <tr>
                            {heading('date', 'Date')}
                            <th scope="col">Time</th>
                            {heading('title', 'Event')}
                            <th scope="col">Place</th>
                            {heading('city', 'City')}
                            {origin && heading('distance', 'Distance')}
                            <th scope="col">Add to calendar</th>
                        </tr>
                    </thead>
                    <tbody>
                        {shown.map((event) => {
                            const distance = distanceOf(event, origin);

                            return (
                                <tr key={event.id}>
                                    <td className="nowrap">
                                        {date(event)}
                                        {formatThrough(event) && <div className="card-note">to {formatThrough(event)}</div>}
                                    </td>
                                    <td className="nowrap">{formatEventTime(event)}</td>
                                    <td>
                                        {event.group ? (
                                            <a href={event.group.event_url}>{event.title}</a>
                                        ) : event.link ? (
                                            <a href={event.link.url} target="_blank" rel="noopener noreferrer">
                                                {event.title}
                                                <span className="sr-only"> (opens another site in a new tab)</span>
                                            </a>
                                        ) : (
                                            event.title
                                        )}
                                        {event.is_free && <span className="event-badge free">Free</span>}
                                        {event.group && (
                                            <div className="card-note">
                                                With <a href={event.group.url}>{event.group.name}</a>
                                            </div>
                                        )}
                                    </td>
                                    <td>{event.venue ? event.venue.name : event.place}</td>
                                    <td>{cityOf(event) === UNKNOWN_CITY ? <span className="card-note">Not known</span> : cityOf(event)}</td>
                                    {origin && (
                                        <td className="nowrap">{distance === null ? <span className="card-note">—</span> : formatMiles(distance)}</td>
                                    )}
                                    <td className="nowrap">
                                        <a href={googleCalendarUrl(event)} target="_blank" rel="noopener noreferrer">
                                            Google
                                            <span className="sr-only">
                                                {' '}
                                                Calendar, {event.title}, {date(event)} (opens another site in a new tab)
                                            </span>
                                        </a>
                                        <br />
                                        <a href={route('events.calendar', event.uuid)}>
                                            Apple / Outlook
                                            <span className="sr-only">
                                                {' '}
                                                calendar file, {event.title}, {date(event)}
                                            </span>
                                        </a>
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>

            <ShowMore shown={shown.length} total={events.length} onMore={() => onMore(limit + STEP)} />
        </>
    );
}

export const TABLE_STEP = STEP;
