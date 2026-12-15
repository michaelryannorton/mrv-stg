import { ConfirmDialog } from '@/components/confirm-dialog';
import { Flash } from '@/components/groups/flash';
import { ListCard, SelectionBar } from '@/components/layout/data-list';
import { PageBody, PageHeader } from '@/components/layout/page';
import { EmptyState } from '@/components/layout/panel';
import { TabNav } from '@/components/layout/tab-nav';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

interface SubmittedData {
    title: string;
    description: string | null;
    start_at: string;
    end_at: string | null;
    timezone: string;
    all_day: boolean;
    location_name_override: string | null;
    address_override: string | null;
    canonical_url: string | null;
    is_free: boolean | null;
    price_min: string | null;
    price_max: string | null;
}

interface Submission {
    id: number;
    name: string | null;
    email: string | null;
    source_url: string | null;
    submitted_data: SubmittedData;
    status: string;
    created_at: string;
    /** The event made from it is on the public calendar. */
    event_public: boolean;
}

interface Counts {
    pending: number;
    approved: number;
    rejected: number;
    spam: number;
}

type StatusTab = 'pending' | 'approved' | 'rejected' | 'spam';

interface SubmissionsIndexProps {
    submissions: Submission[];
    status: StatusTab;
    counts: Counts;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Submissions', href: '/admin/submissions' }];

const TABS: { value: StatusTab; label: string }[] = [
    { value: 'pending', label: 'Pending' },
    { value: 'approved', label: 'Approved' },
    { value: 'rejected', label: 'Rejected' },
    { value: 'spam', label: 'Spam' },
];

function formatWhen(fields: SubmittedData): string {
    const date = new Date(fields.start_at);
    const timeZone = fields.timezone || 'America/Los_Angeles';

    if (Number.isNaN(date.getTime())) return fields.start_at;

    return date.toLocaleString(undefined, {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
        hour: fields.all_day ? undefined : 'numeric',
        minute: fields.all_day ? undefined : '2-digit',
        timeZone,
    });
}

export default function SubmissionsIndex({ submissions, status, counts }: SubmissionsIndexProps) {
    const [selected, setSelected] = useState<Set<number>>(new Set());

    // A rejection that would take something off the calendar waits here until confirmed.
    const [asking, setAsking] = useState<{ action: 'reject' | 'spam'; ids: number[]; events: number } | null>(null);

    useEffect(() => setSelected(new Set()), [status]);

    function toggleRow(id: number) {
        setSelected((prev) => {
            const next = new Set(prev);
            if (next.has(id)) next.delete(id);
            else next.add(id);
            return next;
        });
    }

    function act(action: 'approve' | 'reject' | 'spam', ids: number[]) {
        if (ids.length === 0) return;
        if (action !== 'approve') {
            const events = submissions.filter((submission) => ids.includes(submission.id) && submission.event_public).length;
            if (events > 0) return setAsking({ action, ids, events });
        }
        send(action, ids);
    }

    function send(action: 'approve' | 'reject' | 'spam', ids: number[]) {
        router.post(route('admin.submissions.bulk'), { action, ids }, { preserveScroll: true, onSuccess: () => setSelected(new Set()) });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Submissions" />

            <PageBody width="wide">
                <PageHeader title="Submissions" facts="Events sent in by visitors through the public form." />
                <Flash />

                <TabNav
                    label="Submissions"
                    tabs={TABS.map((tab) => ({
                        label: `${tab.label} (${counts[tab.value]})`,
                        href: route('admin.submissions.index', { status: tab.value }),
                        current: status === tab.value,
                    }))}
                />

                {status === 'approved' && submissions.length > 0 && (
                    <p className="text-muted-foreground text-sm">
                        Rejecting one here, or marking it as spam, also takes its event off the public calendar. Approving it again puts the event
                        back.
                    </p>
                )}

                {selected.size > 0 && (
                    <SelectionBar label={`${selected.size} selected`} onClear={() => setSelected(new Set())}>
                        {status !== 'approved' && (
                            <Button size="sm" onClick={() => act('approve', Array.from(selected))}>
                                Approve & publish
                            </Button>
                        )}
                        {status !== 'rejected' && (
                            <Button size="sm" variant="destructiveOutline" onClick={() => act('reject', Array.from(selected))}>
                                Reject
                            </Button>
                        )}
                        {status !== 'spam' && (
                            <Button size="sm" variant="outline" onClick={() => act('spam', Array.from(selected))}>
                                Mark as spam
                            </Button>
                        )}
                    </SelectionBar>
                )}

                {submissions.length === 0 ? (
                    <EmptyState title={status === 'pending' ? 'Nothing waiting for review right now.' : `No ${status} submissions.`} />
                ) : (
                    <ListCard>
                        <table className="stack-table stack-select w-full text-sm">
                            <thead>
                                <tr className="border-border text-muted-foreground border-b text-left">
                                    <th className="w-10 px-3 py-2"></th>
                                    <th className="px-3 py-2">Event</th>
                                    <th className="px-3 py-2">When</th>
                                    <th className="px-3 py-2">Where</th>
                                    <th className="px-3 py-2">Submitted by</th>
                                    <th className="px-3 py-2">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {submissions.map((submission) => (
                                    <tr key={submission.id} className="border-border hover:bg-accent/30 border-b last:border-b-0">
                                        <td className="px-3 py-2 align-top">
                                            <Checkbox
                                                checked={selected.has(submission.id)}
                                                onCheckedChange={() => toggleRow(submission.id)}
                                                aria-label={`Select ${submission.submitted_data.title}`}
                                            />
                                        </td>
                                        <td className="px-3 py-2 align-top">
                                            <div className="font-medium">{submission.submitted_data.title}</div>
                                            {submission.submitted_data.description && (
                                                <p className="text-muted-foreground line-clamp-2 max-w-sm text-xs">
                                                    {submission.submitted_data.description}
                                                </p>
                                            )}
                                            {submission.source_url && (
                                                <a
                                                    href={submission.source_url}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="text-muted-foreground text-xs underline underline-offset-2"
                                                >
                                                    original link
                                                </a>
                                            )}
                                        </td>
                                        <td data-label="When" className="text-muted-foreground px-3 py-2 align-top whitespace-nowrap">
                                            {formatWhen(submission.submitted_data)}
                                        </td>
                                        <td data-label="Where" className="text-muted-foreground px-3 py-2 align-top">
                                            {submission.submitted_data.location_name_override || '—'}
                                        </td>
                                        <td data-label="From" className="text-muted-foreground px-3 py-2 align-top break-words">
                                            {submission.name || submission.email ? (
                                                <>
                                                    {submission.name}
                                                    {submission.name && submission.email && ' · '}
                                                    {submission.email}
                                                </>
                                            ) : (
                                                'Anonymous'
                                            )}
                                        </td>
                                        <td className="px-3 py-2 align-top">
                                            <div className="flex flex-wrap gap-1.5">
                                                {status !== 'approved' && (
                                                    <Button size="sm" variant="outline" onClick={() => act('approve', [submission.id])}>
                                                        Approve
                                                    </Button>
                                                )}
                                                {status !== 'rejected' && (
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        className="text-destructive"
                                                        onClick={() => act('reject', [submission.id])}
                                                    >
                                                        Reject
                                                    </Button>
                                                )}
                                                {status !== 'spam' && (
                                                    <Button size="sm" variant="ghost" onClick={() => act('spam', [submission.id])}>
                                                        Spam
                                                    </Button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </ListCard>
                )}

                <ConfirmDialog
                    open={asking !== null}
                    title={asking && asking.events > 1 ? `Take ${asking.events} events off the calendar?` : 'Take the event off the calendar?'}
                    description={`${
                        asking && asking.ids.length > 1
                            ? `${asking.ids.length} submissions are ${asking.action === 'spam' ? 'marked as spam' : 'rejected'}.`
                            : `The submission is ${asking?.action === 'spam' ? 'marked as spam' : 'rejected'}.`
                    } ${
                        asking && asking.events > 1 ? 'The events made from them leave' : 'The event made from it leaves'
                    } the public calendar. Approving again puts ${asking && asking.events > 1 ? 'them' : 'it'} back.`}
                    confirmLabel={asking?.action === 'spam' ? 'Mark as spam and take down' : 'Reject and take down'}
                    destructive
                    onCancel={() => setAsking(null)}
                    onConfirm={() => {
                        if (asking) send(asking.action, asking.ids);
                        setAsking(null);
                    }}
                />
            </PageBody>
        </AppLayout>
    );
}
