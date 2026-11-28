import DayView from '@/components/calendar/day-view';
import MonthView from '@/components/calendar/month-view';
import WeekView from '@/components/calendar/week-view';
import CityFilter from '@/components/events/city-filter';
import DistanceFilter from '@/components/events/distance-filter';
import EventCards, { CARD_STEP } from '@/components/events/event-cards';
import EventMap from '@/components/events/event-map';
import EventTable, { TABLE_STEP } from '@/components/events/event-table';
import { useOrigin } from '@/components/events/use-origin';
import { DirectoryHero } from '@/components/mrv/directory-hero';
import PublicLayout from '@/layouts/public-layout';
import { formatDayLabel, formatMonthLabel, formatWeekRangeLabel } from '@/lib/calendar';
import {
    cityOptions,
    dayIn,
    filterEvents,
    groupSeries,
    isCalendarView,
    NO_CHOICES,
    parseChoices,
    sortEvents,
    toQuery,
    withinRadius,
    type Choices,
    type SortKey,
    type ViewKey,
    type When,
} from '@/lib/events-browse';
import { classes } from '@/lib/mrv/classes';
import { type EventItem, type Taxonomy } from '@/types/event';
import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

interface CalendarMeta {
    anchorDate: string;
    gridStart: string;
    gridEnd: string;
    prevDate: string;
    nextDate: string;
    today: string;
}

interface EventsIndexProps {
    events: EventItem[];
    categories: Taxonomy[];
    audiences: Taxonomy[];
    view: ViewKey;
    calendar: CalendarMeta | null;
}

const WHEN_OPTIONS: { value: When; label: string }[] = [
    { value: 'any', label: 'Any time' },
    { value: 'today', label: 'Today' },
    { value: 'tonight', label: 'Tonight' },
    { value: 'this_weekend', label: 'This weekend' },
    { value: 'next_7_days', label: 'Next 7 days' },
    { value: 'range', label: 'Between dates' },
];

const VIEW_OPTIONS: { value: ViewKey; label: string }[] = [
    { value: 'list', label: 'Cards' },
    { value: 'table', label: 'Table' },
    { value: 'map', label: 'Map' },
    { value: 'day', label: 'Day' },
    { value: 'week', label: 'Week' },
    { value: 'month', label: 'Month' },
];

const SORT_OPTIONS: { value: SortKey; label: string }[] = [
    { value: 'date', label: 'Date' },
    { value: 'distance', label: 'Distance' },
    { value: 'city', label: 'City' },
    { value: 'title', label: 'Title' },
];

export default function EventsIndex({ events, categories, audiences, view: sentView, calendar }: EventsIndexProps) {
    const { url } = usePage();
    const [choices, setChoices] = useState<Choices>(() => parseChoices(typeof window === 'undefined' ? '' : window.location.search));
    // Cards, table and map share one set of events, so moving among them needs no visit to the server.
    const [listView, setListView] = useState<ViewKey>(isCalendarView(sentView) ? 'list' : sentView);
    const [limits, setLimits] = useState({ cards: CARD_STEP, table: TABLE_STEP });
    const [keepUnplaced, setKeepUnplaced] = useState(false);
    const from = useOrigin();

    const view = isCalendarView(sentView) ? sentView : listView;
    const calendarView = isCalendarView(view);
    const point = from.origin?.point ?? null;
    const today = calendar?.today ?? dayIn(new Date(), 'America/Los_Angeles');

    useEffect(() => {
        if (!isCalendarView(sentView)) setListView(sentView);
    }, [sentView]);

    // The address bar follows the choices, so a filtered view can be bookmarked. `url` is a dependency because a visit
    // (calendar navigation) writes its own, shorter address. It goes through Inertia's client-side visit: with
    // history.replaceState alone, Inertia writes its old address back the next time the page is scrolled. The call waits
    // one tick because on the first render this runs before Inertia's router has started.
    useEffect(() => {
        const timer = setTimeout(() => {
            const next = window.location.pathname + toQuery(choices, view, calendar?.anchorDate ?? null);
            if (next !== window.location.pathname + window.location.search) {
                router.replace({ url: next, preserveState: true, preserveScroll: true });
            }
        }, 0);
        return () => clearTimeout(timer);
    }, [choices, view, calendar?.anchorDate, url]);

    function change(patch: Partial<Choices>) {
        setChoices((current) => ({ ...current, ...patch }));
        setLimits({ cards: CARD_STEP, table: TABLE_STEP });
    }

    function visit(nextView: ViewKey, date?: string) {
        router.get(
            route('events.index', { view: nextView === 'list' ? undefined : nextView, date }),
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    }

    function switchView(next: ViewKey) {
        if (isCalendarView(next)) visit(next, calendar?.anchorDate);
        else if (calendarView) visit(next);
        else setListView(next);
    }

    const cities = useMemo(() => cityOptions(events), [events]);
    const filtered = useMemo(() => filterEvents(events, choices, calendarView ? null : today), [events, choices, calendarView, today]);
    const near = useMemo(() => withinRadius(filtered, point, from.radius, keepUnplaced), [filtered, point, from.radius, keepUnplaced]);
    const shown = useMemo(
        () => sortEvents(near.events, calendarView ? 'date' : choices.sort, !calendarView && choices.descending, point),
        [near, calendarView, choices.sort, choices.descending, point],
    );
    const listings = useMemo(() => (view === 'list' ? groupSeries(shown).length : 0), [view, shown]);

    const present = (all: Taxonomy[], key: 'categories' | 'audiences', chosen: string) =>
        all.filter((item) => item.slug === chosen || events.some((event) => event[key].some((own) => own.slug === item.slug)));
    const topicOptions = present(categories, 'categories', choices.category);
    const audienceOptions = present(audiences, 'audiences', choices.audience);
    const offerFree = choices.free || events.some((event) => event.is_free === true);

    const changed = toQuery({ ...choices, sort: 'date', descending: false }, 'list', null) !== '' || from.radius !== null;
    const clearAll = () => {
        change({ ...NO_CHOICES, sort: choices.sort, descending: choices.descending });
        from.setRadius(null);
    };

    const plural = (n: number, word: string) => `${n} ${word}${n === 1 ? '' : 's'}`;
    const countLine =
        view === 'list' && listings !== shown.length
            ? `${plural(listings, 'event')} on ${plural(shown.length, 'date')}`
            : plural(shown.length, 'event');

    const select = <T extends string>(label: string, value: T, onChange: (value: T) => void, options: { value: T; label: string }[]) => (
        <label className="event-filter">
            <span className="control-row-label">{label}</span>
            <select className="select" value={value} onChange={(e) => onChange(e.target.value as T)}>
                {options.map((o) => (
                    <option key={o.value} value={o.value} disabled={o.value === 'distance' && !point}>
                        {o.label}
                    </option>
                ))}
            </select>
        </label>
    );

    const dateInput = (label: string, key: 'from' | 'to') => (
        <label className="event-filter">
            <span className="control-row-label">{label}</span>
            <input className="select" type="date" value={choices[key]} onChange={(e) => change({ [key]: e.target.value })} />
        </label>
    );

    return (
        <PublicLayout activeId="events">
            <Head title="Community Events" />

            <DirectoryHero eyebrow="Community" title="What's happening in the Mojave River Valley">
                Events curated and verified by the Mojave River Valley Community team.
            </DirectoryHero>

            <section className="alt">
                <div className="mrv-container">
                    <div className="control-row view-switch">
                        <span className="control-row-label">View:</span>
                        <div className="map-controls">
                            {VIEW_OPTIONS.map((o) => (
                                <button
                                    key={o.value}
                                    type="button"
                                    aria-pressed={view === o.value}
                                    onClick={() => switchView(o.value)}
                                    className={classes('btn-toggle', view === o.value && 'active')}
                                >
                                    {o.label}
                                </button>
                            ))}
                        </div>
                    </div>

                    <div className="control-row event-filters">
                        <label className="event-filter event-search">
                            <span className="control-row-label">Search</span>
                            <input
                                className="select"
                                type="search"
                                maxLength={100}
                                placeholder="Title, place, words in the description"
                                value={choices.q}
                                onChange={(e) => change({ q: e.target.value })}
                            />
                        </label>

                        {!calendarView && select<When>('When', choices.when, (when) => change({ when }), WHEN_OPTIONS)}
                        {!calendarView && choices.when === 'range' && (
                            <>
                                {dateInput('From', 'from')}
                                {dateInput('To', 'to')}
                            </>
                        )}
                        {calendarView && calendar && (
                            <div className="event-filter">
                                <span className="control-row-label">Date</span>
                                <div className="map-controls" style={{ margin: 0 }}>
                                    <button
                                        type="button"
                                        className="btn-nav-arrow"
                                        aria-label="Previous"
                                        onClick={() => visit(view, calendar.prevDate)}
                                    >
                                        ‹
                                    </button>
                                    <button type="button" className="btn-toggle" onClick={() => visit(view, calendar.today)}>
                                        Today
                                    </button>
                                    <button type="button" className="btn-nav-arrow" aria-label="Next" onClick={() => visit(view, calendar.nextDate)}>
                                        ›
                                    </button>
                                </div>
                            </div>
                        )}

                        <CityFilter options={cities} choice={choices.cities} onChange={(next) => change({ cities: next })} />

                        {topicOptions.length > 0 &&
                            select('Topic', choices.category, (category) => change({ category }), [
                                { value: '', label: 'All topics' },
                                ...topicOptions.map((c) => ({ value: c.slug, label: c.name })),
                            ])}

                        {audienceOptions.length > 0 &&
                            select('Audience', choices.audience, (audience) => change({ audience }), [
                                { value: '', label: 'Everyone' },
                                ...audienceOptions.map((a) => ({ value: a.slug, label: a.name })),
                            ])}

                        {offerFree && (
                            <div className="event-filter">
                                <label className="check" htmlFor="free">
                                    <input id="free" type="checkbox" checked={choices.free} onChange={(e) => change({ free: e.target.checked })} />
                                    Free only
                                </label>
                            </div>
                        )}

                        {!calendarView && select<SortKey>('Sort by', choices.sort, (sort) => change({ sort, descending: false }), SORT_OPTIONS)}
                    </div>

                    <DistanceFilter from={from} />

                    <p className="event-count" role="status">
                        {countLine}
                        {changed && (
                            <button type="button" className="event-more-inline" onClick={clearAll}>
                                Clear search and filters
                            </button>
                        )}
                        {from.radius !== null && near.unplaced > 0 && (
                            <span>
                                {near.unplaced} {near.unplaced === 1 ? 'date has' : 'dates have'} no map point (online, or place not located) and{' '}
                                {keepUnplaced ? 'are included.' : 'are left out of the distance limit.'}{' '}
                                <button type="button" className="event-more-inline" onClick={() => setKeepUnplaced(!keepUnplaced)}>
                                    {keepUnplaced ? 'Leave them out' : 'Include them'}
                                </button>
                            </span>
                        )}
                    </p>

                    {calendar && calendarView && (
                        <h2 className="calendar-heading">
                            {view === 'day' && formatDayLabel(calendar.anchorDate)}
                            {view === 'week' && formatWeekRangeLabel(calendar.gridStart, calendar.gridEnd)}
                            {view === 'month' && formatMonthLabel(calendar.anchorDate)}
                        </h2>
                    )}

                    {!calendarView && shown.length === 0 && (
                        <div className="card empty-card">
                            <p className="card-note">
                                {events.length === 0
                                    ? "No events match right now. Check back soon — new events are added as they're found and verified."
                                    : 'No events match these choices.'}
                            </p>
                        </div>
                    )}

                    {view === 'list' && shown.length > 0 && (
                        <EventCards
                            events={shown}
                            sort={choices.sort}
                            descending={choices.descending}
                            origin={point}
                            today={today}
                            limit={limits.cards}
                            onMore={(cards) => setLimits({ ...limits, cards })}
                        />
                    )}

                    {view === 'table' && shown.length > 0 && (
                        <EventTable
                            events={shown}
                            sort={choices.sort}
                            descending={choices.descending}
                            origin={point}
                            onSort={(sort, descending) => change({ sort, descending })}
                            limit={limits.table}
                            onMore={(table) => setLimits({ ...limits, table })}
                        />
                    )}

                    {view === 'map' && shown.length > 0 && <EventMap events={shown} origin={point} today={today} />}

                    {view === 'day' && <DayView events={shown} />}

                    {view === 'week' && calendar && (
                        <WeekView
                            gridStart={calendar.gridStart}
                            gridEnd={calendar.gridEnd}
                            today={calendar.today}
                            events={shown}
                            dayHref={(date) => route('events.index') + toQuery(choices, 'day', date)}
                        />
                    )}

                    {view === 'month' && calendar && (
                        <MonthView
                            anchorDate={calendar.anchorDate}
                            gridStart={calendar.gridStart}
                            gridEnd={calendar.gridEnd}
                            today={calendar.today}
                            events={shown}
                            dayHref={(date) => route('events.index') + toQuery(choices, 'day', date)}
                        />
                    )}

                    <p className="census-notice">
                        Map points and distances: This product uses the Census Bureau Data API but is not endorsed or certified by the Census Bureau.
                    </p>
                </div>
            </section>
        </PublicLayout>
    );
}
