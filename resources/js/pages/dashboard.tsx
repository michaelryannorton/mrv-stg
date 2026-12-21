import { type NextEvent } from '@/components/groups/types';
import { CountCard } from '@/components/layout/count-card';
import { PageBody, PageHeader } from '@/components/layout/page';
import { EmptyState, Panel, Row, RowList } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import AccountLayout from '@/layouts/account-layout';
import { t } from '@/lib/i18n';
import { type WaitingCounts } from '@/lib/nav';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/dashboard' }];

/** What each queue's card says and where it leads. */
const QUEUES: { key: keyof WaitingCounts; one: string; many: string; href: string; action: string }[] = [
    { key: 'reports', one: 'report to read', many: 'reports to read', href: '/admin/reports', action: 'Open reports' },
    { key: 'events', one: 'event to review', many: 'events to review', href: '/admin/events', action: 'Open the queue' },
    { key: 'submissions', one: 'submission to review', many: 'submissions to review', href: '/admin/submissions', action: 'Open submissions' },
    { key: 'art', one: 'art change to approve', many: 'art changes to approve', href: '/manage/arts/changes', action: 'Open art changes' },
    { key: 'holiday', one: 'Holiday Lights signup', many: 'Holiday Lights signups', href: '/manage/holiday', action: 'Open signups' },
];

interface DashboardProps {
    queues: WaitingCounts;
    groupWork: { key: string; text: string; group: string; url: string; action: string }[];
    appeals: number;
    next: NextEvent[];
    conversations: { name: string; slug: string; count: number }[];
    /** Groups the person leads and can schedule for. */
    leads: { name: string; slug: string }[];
    /** The group terms have to be accepted before anything inside a group is shown. */
    termsNeeded: boolean;
    channels: { name: string; slug: string; upcoming: number }[];
    artist: { linked: boolean; changes: boolean; pictures: number; shows: number } | null;
    markets: { id: number; name: string; checked: string; attention: string[] }[] | null;
    organizations: { id: number; name: string; upcoming: number; differs: number; waiting: number }[] | null;
}

function Shortcut({ href, children }: { href: string; children: React.ReactNode }) {
    return (
        <Button variant="outline" className="h-auto min-h-10 justify-start py-2 text-left whitespace-normal" asChild>
            <Link href={href}>{children}</Link>
        </Button>
    );
}

export default function Dashboard({
    queues,
    groupWork,
    appeals,
    next,
    conversations,
    leads,
    termsNeeded,
    channels,
    artist,
    markets,
    organizations,
}: DashboardProps) {
    const { auth } = usePage<SharedData>().props;
    const admin = auth.roles.includes('administrator');
    const staff = admin || auth.roles.includes('editor');

    const cards = QUEUES.filter((queue) => (queues[queue.key] ?? 0) > 0);
    const nothingWaits = cards.length === 0 && groupWork.length === 0 && appeals === 0;
    const artistWaiting = artist ? [artist.changes, artist.pictures > 0, artist.shows > 0].some(Boolean) : false;

    return (
        <AccountLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <PageBody width="wide">
                <PageHeader title="Dashboard" facts="What is waiting for you, then what is coming." />

                {cards.length > 0 && (
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {cards.map((queue) => (
                            <CountCard
                                key={queue.key}
                                count={queues[queue.key] ?? 0}
                                label={queues[queue.key] === 1 ? queue.one : queue.many}
                                href={queue.href}
                                action={queue.action}
                                waiting
                            />
                        ))}
                    </div>
                )}

                {(groupWork.length > 0 || appeals > 0) && (
                    <Panel tone="attention" title="Waiting in your groups">
                        <RowList>
                            {groupWork.map((work) => (
                                <Row key={work.key} title={work.text} description={work.group}>
                                    <Button variant="outline" asChild>
                                        <Link href={work.url}>{work.action}</Link>
                                    </Button>
                                </Row>
                            ))}
                            {appeals > 0 && (
                                <Row title={appeals === 1 ? '1 appeal to decide' : `${appeals} appeals to decide`}>
                                    <Button variant="outline" asChild>
                                        <Link href={route('groups.appeals.index')}>Decide</Link>
                                    </Button>
                                </Row>
                            )}
                        </RowList>
                    </Panel>
                )}

                {nothingWaits && <p className="text-muted-foreground text-sm">Nothing is waiting for you.</p>}

                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                    <div className="flex min-w-0 flex-col gap-6">
                        {termsNeeded && (
                            <Panel tone="attention" title="Your groups" description="Accept the current terms to see what is in your groups.">
                                <Button asChild>
                                    <Link href={route('groups.accept')}>Read and accept the terms</Link>
                                </Button>
                            </Panel>
                        )}

                        {auth.groups && !termsNeeded && (
                            <Panel title="Your next events">
                                {next.length === 0 ? (
                                    <EmptyState title="Nothing yet" description="Events you answer or host appear here.">
                                        <Button variant="outline" asChild>
                                            <Link href="/groups">Open Groups</Link>
                                        </Button>
                                    </EmptyState>
                                ) : (
                                    <RowList>
                                        {next.map((event) => (
                                            <Row
                                                key={event.uuid}
                                                title={
                                                    <Link href={route('groups.events.show', [event.slug, event.uuid])} className="underline">
                                                        {event.title}
                                                    </Link>
                                                }
                                                description={`${event.when} · ${event.group}`}
                                            >
                                                <span className="text-muted-foreground text-sm">{t(`home.mark.${event.mark}`)}</span>
                                            </Row>
                                        ))}
                                    </RowList>
                                )}
                            </Panel>
                        )}

                        {conversations.length > 0 && (
                            <Panel title="New in your groups">
                                <RowList>
                                    {conversations.map((group) => (
                                        <Row
                                            key={group.slug}
                                            title={group.name}
                                            description={
                                                group.count === 1
                                                    ? '1 conversation with something new'
                                                    : `${group.count} conversations with something new`
                                            }
                                        >
                                            <Button variant="outline" asChild>
                                                <Link href={route('groups.show', group.slug)}>Open</Link>
                                            </Button>
                                        </Row>
                                    ))}
                                </RowList>
                            </Panel>
                        )}

                        {channels.length > 0 && (
                            <Panel title="Your channels">
                                <RowList>
                                    {channels.map((channel) => (
                                        <Row
                                            key={channel.slug}
                                            title={channel.name}
                                            description={channel.upcoming === 1 ? '1 coming event' : `${channel.upcoming} coming events`}
                                        >
                                            <Button variant="outline" asChild>
                                                <Link href={route('curate.channels.show', channel.slug)}>Curate</Link>
                                            </Button>
                                        </Row>
                                    ))}
                                </RowList>
                            </Panel>
                        )}

                        {markets && (
                            <Panel title="Your markets" tone={markets.some((m) => m.attention.length > 0) ? 'caution' : 'plain'}>
                                {markets.length === 0 ? (
                                    <p className="text-muted-foreground text-sm">No market is assigned to you yet. Ask an administrator.</p>
                                ) : (
                                    <>
                                        <ul className="mb-3 text-sm">
                                            {markets.map((m) => (
                                                <li key={m.id}>
                                                    <Link href={route('my-markets.edit', m.id)} className="underline underline-offset-4">
                                                        {m.name}
                                                    </Link>
                                                    : last checked {m.checked}
                                                    {m.attention.length > 0 && ` (${m.attention.join(', ').toLowerCase()})`}
                                                </li>
                                            ))}
                                        </ul>
                                        <Button variant="outline" asChild>
                                            <Link href="/my-markets">Open My markets</Link>
                                        </Button>
                                    </>
                                )}
                            </Panel>
                        )}
                        {organizations && (
                            <Panel title="Your organization" tone={organizations.some((o) => o.differs > 0 || o.waiting > 0) ? 'caution' : 'plain'}>
                                {organizations.length === 0 ? (
                                    <p className="text-muted-foreground text-sm">No organization is assigned to you yet. Ask an administrator.</p>
                                ) : (
                                    <>
                                        <ul className="mb-3 text-sm">
                                            {organizations.map((o) => (
                                                <li key={o.id}>
                                                    {o.name}: {o.upcoming} upcoming
                                                    {o.waiting > 0 && `, ${o.waiting} waiting for review`}
                                                    {o.differs > 0 && `, ${o.differs} differing from the feed`}
                                                </li>
                                            ))}
                                        </ul>
                                        <Button variant="outline" asChild>
                                            <Link href="/my-organization">Open My organization</Link>
                                        </Button>
                                    </>
                                )}
                            </Panel>
                        )}
                        {artist && (
                            <Panel title="Your artist page" tone={artistWaiting ? 'caution' : 'plain'}>
                                {!artist.linked ? (
                                    <p className="text-muted-foreground text-sm">No artist page is tied to your account yet.</p>
                                ) : (
                                    <>
                                        <ul className="mb-3 text-sm">
                                            {artist.changes && <li>Your changes are waiting to be approved.</li>}
                                            {artist.pictures > 0 && (
                                                <li>{artist.pictures === 1 ? '1 photo is' : `${artist.pictures} photos are`} waiting.</li>
                                            )}
                                            {artist.shows > 0 && <li>{artist.shows === 1 ? '1 show is' : `${artist.shows} shows are`} waiting.</li>}
                                            {!artistWaiting && <li>Nothing you sent is waiting.</li>}
                                        </ul>
                                        <Button variant="outline" asChild>
                                            <Link href="/my-artist-page">Open your page</Link>
                                        </Button>
                                    </>
                                )}
                            </Panel>
                        )}
                    </div>

                    <Panel tone="tools" title="Shortcuts">
                        <div className="flex flex-col gap-2">
                            {leads.map((group) => (
                                <Shortcut key={group.slug} href={route('groups.events.create', group.slug)}>
                                    Schedule an event: {group.name}
                                </Shortcut>
                            ))}
                            {admin && <Shortcut href="/admin/clip">Clip an event</Shortcut>}
                            {admin && <Shortcut href="/admin/users/create">Invite a person to the site</Shortcut>}
                            {staff && <Shortcut href="/content/pages">Edit a page</Shortcut>}
                            {staff && <Shortcut href="/content/media">Add a picture</Shortcut>}
                            {auth.permissions.includes('channels.curate') && <Shortcut href="/curate">Curate channels</Shortcut>}
                            {auth.groups && <Shortcut href="/groups">Open Groups</Shortcut>}
                            <Shortcut href="/manual">Read the manual</Shortcut>
                        </div>
                    </Panel>
                </div>
            </PageBody>
        </AccountLayout>
    );
}
