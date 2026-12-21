import { Flash } from '@/components/groups/flash';
import { PageBody, PageHeader } from '@/components/layout/page';
import { EmptyState, Panel, RowList } from '@/components/layout/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import MemberLayout from '@/layouts/member-layout';
import { Head, Link } from '@inertiajs/react';

interface Listing {
    id: number;
    title: string;
    start_at: string | null;
    timezone: string;
    place: string | null;
    state: 'public' | 'waiting' | 'withdrawn' | 'not_accepted';
    ended: boolean;
    fed: boolean;
    differs: boolean;
}

interface Organization {
    id: number;
    name: string;
    events: Listing[];
    past_shown: number;
}

const STATES: Record<Listing['state'], string> = {
    public: 'On the calendar',
    waiting: 'Waiting for review',
    withdrawn: 'Withdrawn',
    not_accepted: 'Not accepted',
};

function when(listing: Listing): string {
    if (!listing.start_at) return '';

    return new Intl.DateTimeFormat('en-US', { timeZone: listing.timezone, dateStyle: 'medium', timeStyle: 'short' }).format(
        new Date(listing.start_at),
    );
}

export default function MyOrganization({ organizations }: { organizations: Organization[] }) {
    return (
        <MemberLayout
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                { title: 'My organization', href: '/my-organization' },
            ]}
            activeId="account"
        >
            <Head title="My organization" />
            <PageBody>
                <PageHeader
                    title="My organization"
                    facts="You can change what visitors read about the events listed under your organization. Saving an event that is on the calendar puts it there at once."
                />
                <Flash />
                {organizations.length === 0 ? (
                    <EmptyState
                        title="No organization is assigned to you yet."
                        description="Ask an administrator to assign the organization you look after."
                    />
                ) : (
                    organizations.map((organization) => {
                        const upcoming = organization.events.filter((e) => !e.ended);
                        const past = organization.events.filter((e) => e.ended);

                        return (
                            <Panel key={organization.id} title={organization.name}>
                                <div className="mb-3 flex flex-wrap gap-2">
                                    <Button size="sm" asChild>
                                        <Link href={route('my-organization.events.create', organization.id)}>Add an event</Link>
                                    </Button>
                                    <Button size="sm" variant="outline" asChild>
                                        <Link href={route('my-organization.profile', organization.id)}>Organization profile</Link>
                                    </Button>
                                </div>
                                {[
                                    ['Upcoming events', upcoming, 'No upcoming events are listed under this organization.'],
                                    [`Most recent past events (up to ${organization.past_shown})`, past, 'None.'],
                                ].map(([heading, list, none]) => (
                                    <div key={String(heading)} className="mb-4 last:mb-0">
                                        <h3 className="mb-1 text-sm font-medium">{String(heading)}</h3>
                                        {(list as Listing[]).length === 0 ? (
                                            <p className="text-muted-foreground text-sm">{String(none)}</p>
                                        ) : (
                                            <RowList>
                                                {(list as Listing[]).map((e) => (
                                                    <li key={e.id} className="flex flex-col gap-1 py-3 text-sm first:pt-0 last:pb-0">
                                                        <div className="flex flex-wrap items-center gap-2">
                                                            <Link
                                                                href={route('my-organization.events.edit', e.id)}
                                                                className="font-medium break-words underline underline-offset-4"
                                                            >
                                                                {e.title}
                                                            </Link>
                                                            <Badge variant={e.state === 'public' ? 'secondary' : 'outline'}>{STATES[e.state]}</Badge>
                                                            {e.fed && <Badge variant="outline">From a feed</Badge>}
                                                            {e.differs && <Badge variant="outline">Differs from the feed</Badge>}
                                                        </div>
                                                        <span className="text-muted-foreground">
                                                            {when(e)}
                                                            {e.place ? ` · ${e.place}` : ''}
                                                        </span>
                                                    </li>
                                                ))}
                                            </RowList>
                                        )}
                                    </div>
                                ))}
                            </Panel>
                        );
                    })
                )}
            </PageBody>
        </MemberLayout>
    );
}
