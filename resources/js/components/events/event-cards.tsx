import EventCard from '@/components/event-card';
import ShowMore from '@/components/events/show-more';
import { formatDayLabel } from '@/lib/calendar';
import { byDay, distanceOf, groupSeries, type Point, type Series, type SortKey } from '@/lib/events-browse';
import { type EventItem } from '@/types/event';

const STEP = 40;

interface EventCardsProps {
    /** Filtered and sorted. */
    events: EventItem[];
    sort: SortKey;
    descending: boolean;
    origin: Point | null;
    today: string;
    /** How many cards are shown; the page keeps it so a change of view does not lose it. */
    limit: number;
    onMore: (limit: number) => void;
}

/**
 * A repeating event once. In date order (the usual one) the cards sit under a heading for each day, with what started
 * earlier and is still going on kept apart; in any other order they are one list.
 */
export default function EventCards({ events, sort, descending, origin, today, limit, onMore }: EventCardsProps) {
    const series = groupSeries(events);
    const shown = series.slice(0, limit);
    const card = (item: Series, layout: 'list' | 'day') => (
        <EventCard key={item.event.id} event={item.event} layout={layout} moreDates={item.others} distance={distanceOf(item.event, origin)} />
    );

    const grouped = (sort === 'date' || (sort === 'distance' && !origin)) && !descending;
    const { ongoing, days } = grouped ? byDay(shown, today) : { ongoing: [], days: [] };

    return (
        <>
            {!grouped && <div className="event-list">{shown.map((item) => card(item, 'list'))}</div>}

            {ongoing.length > 0 && (
                <section className="event-day">
                    <h2 className="calendar-heading">Started earlier and still going</h2>
                    <div className="event-list">{ongoing.map((item) => card(item, 'list'))}</div>
                </section>
            )}
            {days.map(({ day, series: items }) => (
                <section key={day} className="event-day">
                    <h2 className="calendar-heading">{day === today ? `Today, ${formatDayLabel(day)}` : formatDayLabel(day)}</h2>
                    <div className="event-list">{items.map((item) => card(item, 'day'))}</div>
                </section>
            ))}

            <ShowMore shown={shown.length} total={series.length} onMore={() => onMore(limit + STEP)} />
        </>
    );
}

export const CARD_STEP = STEP;
