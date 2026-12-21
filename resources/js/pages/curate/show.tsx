import { AccessScopeBadge } from '@/components/access-scope-badge';
import { Flash } from '@/components/groups/flash';
import { ListCard } from '@/components/layout/data-list';
import { PageBody, PageHeader } from '@/components/layout/page';
import { EmptyState, Panel } from '@/components/layout/panel';
import { TabNav } from '@/components/layout/tab-nav';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import MemberLayout from '@/layouts/member-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Star } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface CurateEvent {
    id: number;
    title: string;
    start_at: string | null;
    end_at: string | null;
    timezone: string;
    all_day: boolean;
    venue: { name: string; city: string | null } | null;
    location: string | null;
    categories: string[];
    is_public: boolean;
    access_scope: string;
    url: string | null;
    state: 'category' | 'curated' | 'featured' | 'excluded';
}

interface Paginated<T> {
    data: T[];
    prev_page_url: string | null;
    next_page_url: string | null;
    current_page: number;
    last_page: number;
    total: number;
}

interface CurateShowProps {
    channel: { id: number; name: string; slug: string; description: string | null; status: string; categories: string[] };
    tab: 'events' | 'excluded';
    events: Paginated<CurateEvent>;
    excluded_count: number;
    find: string;
    results: CurateEvent[];
}

function formatWhen(event: CurateEvent): string {
    if (!event.start_at) return '';
    const start = new Date(event.start_at);
    const date = new Intl.DateTimeFormat('en-US', { timeZone: event.timezone, weekday: 'short', month: 'short', day: 'numeric' }).format(start);
    if (event.all_day) return `${date}, all day`;
    const time = new Intl.DateTimeFormat('en-US', { timeZone: event.timezone, hour: 'numeric', minute: '2-digit' }).format(start);
    return `${date}, ${time}`;
}

function place(event: CurateEvent): string {
    if (event.venue) return event.venue.city ? `${event.venue.name}, ${event.venue.city}` : event.venue.name;
    return event.location ?? '';
}

function safeUrl(url: string | null): string | null {
    return url && /^https?:\/\//i.test(url) ? url : null;
}

function EventCell({ event }: { event: CurateEvent }) {
    const href = safeUrl(event.url);
    return (
        <div className="min-w-0">
            <div className="flex flex-wrap items-center gap-2">
                {event.state === 'featured' && <Star className="text-warning size-4 fill-amber-500" aria-label="Featured" />}
                {href ? (
                    <a href={href} target="_blank" rel="noopener noreferrer" className="font-medium hover:underline">
                        {event.title}
                    </a>
                ) : (
                    <span className="font-medium">{event.title}</span>
                )}
                {!event.is_public && <Badge variant="secondary">Not public yet</Badge>}
                <AccessScopeBadge accessScope={event.access_scope} />
            </div>
            <div className="text-muted-foreground text-xs">{[place(event), event.categories.join(', ')].filter(Boolean).join(' · ')}</div>
        </div>
    );
}

export default function CurateShow({ channel, tab, events, excluded_count, find, results }: CurateShowProps) {
    const [term, setTerm] = useState(find);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Dashboard', href: '/dashboard' },
        { title: 'Curate', href: '/curate' },
        { title: channel.name, href: `/curate/channels/${channel.slug}` },
    ];

    function act(event: CurateEvent, action: 'feature' | 'unfeature' | 'exclude' | 'restore' | 'add') {
        router.post(route('curate.channels.act', [channel.slug, event.id, action]), {}, { preserveScroll: true });
    }

    const search: FormEventHandler = (e) => {
        e.preventDefault();
        router.get(route('curate.channels.show', channel.slug), { tab: 'events', find: term }, { preserveScroll: true });
    };

    return (
        <MemberLayout breadcrumbs={breadcrumbs} activeId="channels">
            <Head title={`Curate: ${channel.name}`} />

            <PageBody width="wide">
                <Flash />

                <PageHeader
                    title={channel.name}
                    facts={
                        channel.categories.length > 0
                            ? `Includes every event in: ${channel.categories.join(', ')}. Events you add by hand are included too.`
                            : 'This channel has no linked categories. It contains only the events you add by hand.'
                    }
                    badge={channel.status !== 'active' ? <Badge variant="secondary">{channel.status}</Badge> : undefined}
                />
                {channel.description && <p className="text-muted-foreground max-w-prose text-sm">{channel.description}</p>}

                <TabNav
                    label={channel.name}
                    tabs={[
                        { label: 'Events', href: route('curate.channels.show', channel.slug), current: tab === 'events' },
                        {
                            label: `Excluded (${excluded_count})`,
                            href: route('curate.channels.show', { channel: channel.slug, tab: 'excluded' }),
                            current: tab === 'excluded',
                        },
                    ]}
                />

                {tab === 'events' && (
                    <Panel
                        tone="tools"
                        title="Add an event from the calendar"
                        description="Search upcoming events that are not in this channel yet."
                        className="flex flex-col"
                    >
                        <form onSubmit={search} className="mb-2 flex max-w-md gap-2">
                            <Input
                                value={term}
                                onChange={(e) => setTerm(e.target.value)}
                                placeholder="Part of an event title"
                                aria-label="Search events"
                                className="bg-card"
                            />
                            <Button type="submit" variant="outline">
                                Search
                            </Button>
                        </form>
                        {find.length >= 2 && results.length === 0 && (
                            <p className="text-muted-foreground text-sm">No matching events outside this channel.</p>
                        )}
                        {results.length > 0 && (
                            <ul className="bg-card divide-border divide-y rounded-lg border">
                                {results.map((event) => (
                                    <li key={event.id} className="flex items-center justify-between gap-3 px-3 py-2">
                                        <div className="min-w-0">
                                            <EventCell event={event} />
                                            <div className="text-muted-foreground text-xs">{formatWhen(event)}</div>
                                        </div>
                                        <Button size="sm" onClick={() => act(event, 'add')}>
                                            Add
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                )}

                {events.data.length === 0 ? (
                    <EmptyState title={tab === 'excluded' ? 'No excluded upcoming events.' : 'No upcoming events in this channel yet.'} />
                ) : (
                    <ListCard>
                        <table className="stack-table w-full text-left text-sm">
                            <thead className="border-border bg-muted/40 text-muted-foreground border-b text-xs">
                                <tr>
                                    <th className="px-3 py-2 font-medium">When</th>
                                    <th className="px-3 py-2 font-medium">Event</th>
                                    <th className="px-3 py-2" />
                                </tr>
                            </thead>
                            <tbody>
                                {events.data.map((event) => (
                                    <tr key={event.id} className="border-border border-b align-top last:border-0">
                                        <td className="text-muted-foreground px-3 py-2 whitespace-nowrap">{formatWhen(event)}</td>
                                        <td className="px-3 py-2">
                                            <EventCell event={event} />
                                        </td>
                                        <td className="px-3 py-2 text-right whitespace-nowrap">
                                            {tab === 'excluded' ? (
                                                <Button size="sm" variant="outline" onClick={() => act(event, 'restore')}>
                                                    Restore
                                                </Button>
                                            ) : (
                                                <div className="flex justify-end gap-2">
                                                    {event.state === 'featured' ? (
                                                        <Button size="sm" variant="outline" onClick={() => act(event, 'unfeature')}>
                                                            Unfeature
                                                        </Button>
                                                    ) : (
                                                        <Button size="sm" variant="outline" onClick={() => act(event, 'feature')}>
                                                            Feature
                                                        </Button>
                                                    )}
                                                    <Button size="sm" variant="ghost" onClick={() => act(event, 'exclude')}>
                                                        Exclude
                                                    </Button>
                                                </div>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </ListCard>
                )}

                {events.last_page > 1 && (
                    <div className="flex items-center justify-between text-sm">
                        <span className="text-muted-foreground">
                            Page {events.current_page} of {events.last_page} ({events.total} events)
                        </span>
                        <div className="flex gap-2">
                            {events.prev_page_url && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={events.prev_page_url} preserveScroll>
                                        Previous
                                    </Link>
                                </Button>
                            )}
                            {events.next_page_url && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={events.next_page_url} preserveScroll>
                                        Next
                                    </Link>
                                </Button>
                            )}
                        </div>
                    </div>
                )}
            </PageBody>
        </MemberLayout>
    );
}
