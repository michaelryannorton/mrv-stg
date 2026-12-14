import { formatWhen } from '@/lib/event-formatting';
import { Link } from '@inertiajs/react';

export interface PublicEventLine {
    uuid: string;
    title: string;
    start_at: string;
    end_at: string | null;
    timezone: string;
    all_day: boolean;
    place: string | null;
    excerpt: string | null;
}

/** A group's public events as cards, each leading to its own page. */
export function PublicEventList({ group, events, preview }: { group: string; events: PublicEventLine[]; preview: boolean }) {
    return (
        <div className="grid-markets grid">
            {events.map((event) => (
                <Link
                    key={event.uuid}
                    href={route('groups.events.show', preview ? { group, uuid: event.uuid, view: 'public' } : [group, event.uuid])}
                    className="card market-card"
                >
                    <h3>{event.title}</h3>
                    <p className="card-note">{[formatWhen(event), event.place].filter(Boolean).join(' · ')}</p>
                    {event.excerpt && <p>{event.excerpt}</p>}
                </Link>
            ))}
        </div>
    );
}
