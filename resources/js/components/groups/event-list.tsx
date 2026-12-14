import { Badge } from '@/components/ui/badge';
import { t } from '@/lib/i18n';
import { Link } from '@inertiajs/react';

export interface EventCard {
    uuid: string;
    title: string;
    when: string;
    place: string | null;
    cancelled: boolean;
    postponed: boolean;
    draft: boolean;
    mine: string | null;
    repeats: boolean;
}

export function EventBadges({ event }: { event: Pick<EventCard, 'cancelled' | 'postponed' | 'draft'> }) {
    return (
        <>
            {event.cancelled && <Badge variant="destructive">{t('event.cancelled')}</Badge>}
            {event.postponed && <Badge variant="outline">{t('event.postponed')}</Badge>}
            {event.draft && <Badge variant="outline">{t('status.draft')}</Badge>}
        </>
    );
}

export function EventList({ group, events }: { group: string; events: EventCard[] }) {
    return (
        <ul className="flex flex-col gap-2">
            {events.map((event) => (
                <li key={event.uuid} className="border-sidebar-border/70 flex flex-col gap-1 rounded-lg border p-3">
                    <div className="flex flex-wrap items-center gap-2">
                        <Link href={route('groups.events.show', [group, event.uuid])} className="font-medium underline underline-offset-4">
                            {event.title}
                        </Link>
                        <EventBadges event={event} />
                        {event.repeats && <Badge variant="outline">{t('series.badge')}</Badge>}
                        {event.mine === 'going' && <Badge variant="secondary">{t('rsvp.youGoing')}</Badge>}
                        {event.mine === 'waitlisted' && <Badge variant="outline">{t('rsvp.youWaiting')}</Badge>}
                        {event.mine === 'requested' && <Badge variant="outline">{t('rsvp.youRequested')}</Badge>}
                        {event.mine === 'not_approved' && <Badge variant="outline">{t('rsvp.youNotApproved')}</Badge>}
                        {event.mine === 'interested' && <Badge variant="outline">{t('rsvp.youInterested')}</Badge>}
                        {event.mine === 'declined' && <Badge variant="outline">{t('rsvp.youDeclined')}</Badge>}
                    </div>
                    <p className="text-muted-foreground text-sm">{[event.when, event.place].filter(Boolean).join(' · ')}</p>
                </li>
            ))}
        </ul>
    );
}
