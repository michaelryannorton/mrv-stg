import { PageBody, PageHeader } from '@/components/layout/page';
import { EmptyState, Panel } from '@/components/layout/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import MemberLayout from '@/layouts/member-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

interface CurateChannel {
    id: number;
    name: string;
    slug: string;
    short_description: string | null;
    status: string;
    assignment_role: string | null;
    upcoming_count: number;
    featured_count: number;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Curate', href: '/curate' },
];

export default function CurateIndex({ channels, viewer_is_administrator }: { channels: CurateChannel[]; viewer_is_administrator: boolean }) {
    return (
        <MemberLayout breadcrumbs={breadcrumbs} activeId="channels">
            <Head title="Curate" />

            <PageBody width="wide">
                <PageHeader
                    title="Your channels"
                    facts="Feature the events that deserve a highlight, and take out the ones that do not belong. Your picks appear on the channel’s page once the event is published."
                />

                {channels.length === 0 ? (
                    <EmptyState
                        title="No channels to curate"
                        description={
                            viewer_is_administrator
                                ? 'There are no channels yet. Create one under Channels.'
                                : 'You are not assigned to a channel yet. The administrator assigns channels.'
                        }
                    />
                ) : (
                    <div className="grid gap-3 sm:grid-cols-2">
                        {channels.map((channel) => (
                            <Panel
                                key={channel.id}
                                title={channel.name}
                                description={channel.short_description}
                                className="flex flex-col"
                                actions={
                                    <>
                                        {channel.status !== 'active' && <Badge variant="secondary">{channel.status}</Badge>}
                                        {channel.assignment_role && <Badge variant="outline">{channel.assignment_role}</Badge>}
                                    </>
                                }
                            >
                                <p className="text-muted-foreground mb-3 text-sm">
                                    {channel.upcoming_count} upcoming {channel.upcoming_count === 1 ? 'event' : 'events'}, {channel.featured_count}{' '}
                                    featured
                                </p>
                                <div className="mt-auto">
                                    <Button asChild size="sm">
                                        <Link href={route('curate.channels.show', channel.slug)}>Open</Link>
                                    </Button>
                                </div>
                            </Panel>
                        ))}
                    </div>
                )}
            </PageBody>
        </MemberLayout>
    );
}
