import { PageBody, PageHeader } from '@/components/layout/page';
import { Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

interface Props {
    application: {
        id: number;
        user: string | null;
        group: { name: string; slug: string };
        status: string;
        asked: string;
        decided: string | null;
        answersHidden: boolean;
        hasAnswers: boolean;
        hasNote: boolean;
        hasDeclineMessage: boolean;
    };
    events: { kind: string; at: string; by: string | null; batch: boolean }[];
    others: { id: number; status: string; asked: string; decided: string | null; current: boolean }[];
}

const KINDS: Record<string, string> = {
    submitted: 'Asked to join',
    edited: 'Changed the request',
    withdrawn: 'Took the request back',
    approved: 'Approved',
    declined: 'Declined',
    superseded: 'Closed because the person was invited in',
};

const when = (iso: string) => new Date(iso).toLocaleString('en-US', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'America/Los_Angeles' });

/** One request and what happened to it, with no answers. The answers are on the next screen. */
export default function GroupApplication({ application, events, others }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Manage groups', href: '/admin/groups' },
        { title: 'Join requests', href: '/admin/groups/applications' },
        { title: `Request ${application.id}`, href: `/admin/groups/applications/${application.id}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Request ${application.id}`} />
            <PageBody width="wide">
                <PageHeader title={`${application.user ?? 'Account removed'} asked to join ${application.group.name}`} />
                <Panel title="This request">
                    <dl className="grid gap-2 text-sm sm:grid-cols-2">
                        <div>
                            <dt className="text-muted-foreground">Status</dt>
                            <dd className="font-medium">{application.status}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Asked</dt>
                            <dd>{when(application.asked)}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Decided</dt>
                            <dd>{application.decided ? when(application.decided) : 'Not decided'}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Answers</dt>
                            <dd>
                                {application.hasAnswers ? 'Kept' : 'None'}
                                {application.answersHidden && application.hasAnswers ? ', hidden from the group’s leaders' : ''}
                                {application.hasNote ? '; a note' : ''}
                                {application.hasDeclineMessage ? '; a message from the leaders' : ''}
                            </dd>
                        </div>
                    </dl>
                    {(application.hasAnswers || application.hasNote || application.hasDeclineMessage) && (
                        <div className="mt-4 flex flex-col gap-1">
                            <p className="text-muted-foreground text-sm">
                                Opening the answers is written to the group’s moderation record with your name.
                            </p>
                            <div>
                                <Button asChild variant="outline" size="sm">
                                    <Link href={route('admin.groups.applications.answers', application.id)}>Read the answers</Link>
                                </Button>
                            </div>
                        </div>
                    )}
                </Panel>
                <Panel title="What happened">
                    <ol className="divide-border divide-y text-sm">
                        {events.map((event, at) => (
                            <li key={at} className="flex flex-wrap justify-between gap-2 py-2 first:pt-0 last:pb-0">
                                <span>
                                    {KINDS[event.kind] ?? event.kind}
                                    {event.by ? ` by ${event.by}` : ''}
                                    {event.batch ? ' (with others at once)' : ''}
                                </span>
                                <span className="text-muted-foreground">{when(event.at)}</span>
                            </li>
                        ))}
                    </ol>
                </Panel>
                {others.length > 1 && (
                    <Panel title="All requests by this person to this group">
                        <ul className="divide-border divide-y text-sm">
                            {others.map((other) => (
                                <li key={other.id} className="flex flex-wrap justify-between gap-2 py-2 first:pt-0 last:pb-0">
                                    <span>
                                        {other.current ? (
                                            <strong>This one</strong>
                                        ) : (
                                            <Link className="underline underline-offset-4" href={route('admin.groups.applications.show', other.id)}>
                                                Request {other.id}
                                            </Link>
                                        )}
                                        {`: ${other.status}`}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {when(other.asked)}
                                        {other.decided ? `, decided ${when(other.decided)}` : ''}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                )}
            </PageBody>
        </AppLayout>
    );
}
