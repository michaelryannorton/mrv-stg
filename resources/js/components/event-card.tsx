import EventDescription from '@/components/event-description';
import { googleCalendarUrl } from '@/lib/calendar-links';
import { formatEventTime, formatMiles, formatShortDate, formatWhen } from '@/lib/event-formatting';
import { type EventItem } from '@/types/event';
import { useId, useState } from 'react';

interface EventCardProps {
    event: EventItem;
    /** 'list' puts the date and time under the title; 'day' leads with the time, since the date is already the page heading. */
    layout?: 'list' | 'day';
    /** Straight-line miles from the visitor, when they have given a ZIP code or location. */
    distance?: number | null;
    /** Further dates of the same event, named under the first. */
    moreDates?: EventItem[];
}

/** One event in a list, built from the public site's card (resources/css/mrv.css `.card`) with the few additions in mrv-port.css. */
export default function EventCard({ event, layout = 'list', distance = null, moreDates = [] }: EventCardProps) {
    const [open, setOpen] = useState(false);
    const [allDates, setAllDates] = useState(false);
    const descriptionId = useId();
    const shownDates = allDates ? moreDates : moreDates.slice(0, 3);
    // "Show more" is offered only when the description holds more than the excerpt already shows.
    const hasMore = !!event.description && event.description.replace(/\s+/g, ' ') !== event.excerpt;
    // The file holds the one date the card leads with, so a card that stands for several says which.
    const addDate = moreDates.length > 0 ? formatShortDate(event) : null;

    return (
        <article className="card event-card">
            <div className="event-card-head">
                <div>
                    {layout === 'day' && <p className="event-time">{formatEventTime(event)}</p>}
                    <h3>{event.group ? <a href={event.group.event_url}>{event.title}</a> : event.title}</h3>
                    {layout === 'list' && <p className="card-note">{formatWhen(event)}</p>}
                    {event.group && (
                        <p className="card-note">
                            With <a href={event.group.url}>{event.group.name}</a>
                        </p>
                    )}
                    {(event.place || distance !== null) && (
                        <p className="card-note">
                            {event.place}
                            {distance !== null && <span className="event-distance">{formatMiles(distance)}</span>}
                        </p>
                    )}
                    {moreDates.length > 0 && (
                        <p className="card-note event-more-dates">
                            Also: {shownDates.map((other) => formatWhen(other)).join(' · ')}
                            {moreDates.length > shownDates.length && (
                                <button type="button" className="event-more-inline" onClick={() => setAllDates(true)}>
                                    +{moreDates.length - shownDates.length} more
                                    <span className="sr-only"> dates of {event.title}</span>
                                </button>
                            )}
                        </p>
                    )}
                </div>
                <div className="event-badges">
                    {event.is_pick && <span className="event-badge pick">Curator's pick</span>}
                    {event.is_free && <span className="event-badge free">Free</span>}
                </div>
            </div>

            {event.excerpt && !open && <p className="event-body">{event.excerpt}</p>}
            {hasMore && (
                <>
                    <div id={descriptionId} className="event-body event-description" hidden={!open}>
                        {open && <EventDescription text={event.description as string} />}
                    </div>
                    <button type="button" className="event-more" aria-expanded={open} aria-controls={descriptionId} onClick={() => setOpen(!open)}>
                        {open ? 'Show less' : 'Show more'}
                        <span className="sr-only"> about {event.title}</span>
                    </button>
                </>
            )}
            {event.check_eligibility && <p className="card-note event-eligibility">Check eligibility with the organizer.</p>}

            <div className="event-meta">
                {event.categories.map((c) => (
                    <span key={c.id} className="market-tag">
                        {c.name}
                    </span>
                ))}
                {event.tags.map((t) => (
                    <span key={t.id} className="market-tag">
                        {t.name}
                    </span>
                ))}
                <span className="event-actions">
                    <span className="event-add">
                        <span>{addDate ? `Add ${addDate} to:` : 'Add to calendar:'}</span>
                        <a href={googleCalendarUrl(event)} target="_blank" rel="noopener noreferrer" className="event-details-link">
                            Google
                            <span className="sr-only"> Calendar, {event.title} (opens another site in a new tab)</span>
                        </a>
                        <a href={route('events.calendar', event.uuid)} className="event-details-link">
                            Apple / Outlook
                            <span className="sr-only"> calendar file, {event.title}</span>
                        </a>
                    </span>
                    {event.link && (
                        <a href={event.link.url} target="_blank" rel="noopener noreferrer" className="event-details-link">
                            {event.link.kind === 'event' ? 'More info' : 'Source calendar'}
                            <span className="sr-only"> for {event.title} (opens another site in a new tab)</span>
                        </a>
                    )}
                </span>
            </div>
        </article>
    );
}
