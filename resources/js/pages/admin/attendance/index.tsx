import { ConfirmDialog } from '@/components/confirm-dialog';
import { Flash } from '@/components/groups/flash';
import { PageBody, PageHeader } from '@/components/layout/page';
import { EmptyState } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface Sum {
    events: number;
    going: number;
    came: number;
    notCame: number;
    others: number;
    share: number | null;
}

interface Props {
    from: string;
    to: string;
    groups: (Sum & { groupId: number; group: string | null })[];
    months: (Sum & { month: string })[];
    events: {
        id: number;
        groupId: number;
        group: string | null;
        title: string;
        date: string;
        going: number;
        came: number;
        notCame: number;
        others: number;
        share: number | null;
    }[];
    total: Sum;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Attendance', href: '/admin/attendance' }];

const share = (value: number | null) => (value === null ? '–' : `${value}%`);

export default function Attendance({ from, to, groups, months, events, total }: Props) {
    const [range, setRange] = useState({ from, to });
    const [deleting, setDeleting] = useState<{ kind: 'group' | 'event'; id: number; name: string } | null>(null);
    const query = { from: range.from, to: range.to };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Attendance" />
            <PageBody>
                <PageHeader title="Attendance" />
                <Flash />
                <p className="text-muted-foreground text-sm">
                    What the people who ran an event noted afterwards about who came. Only administrators see this. Each count is of the people who
                    said Going; people who came without saying so are counted under Others.
                </p>
                <form
                    className="flex flex-wrap items-end gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get(route('admin.attendance.index'), query, { preserveState: true });
                    }}
                >
                    <label className="grid gap-1 text-sm">
                        From
                        <Input type="date" value={range.from} onChange={(e) => setRange({ ...range, from: e.target.value })} />
                    </label>
                    <label className="grid gap-1 text-sm">
                        To
                        <Input type="date" value={range.to} onChange={(e) => setRange({ ...range, to: e.target.value })} />
                    </label>
                    <Button type="submit" size="sm">
                        Show
                    </Button>
                    <Button asChild variant="outline" size="sm">
                        <a href={route('admin.attendance.events-csv', query)}>Download counts by event (CSV)</a>
                    </Button>
                    <Button asChild variant="outline" size="sm">
                        <a href={route('admin.attendance.marks-csv', query)}>Download who was marked (CSV)</a>
                    </Button>
                </form>
                {total.events === 0 ? (
                    <EmptyState title="No attendance was noted in this range" />
                ) : (
                    <>
                        <p className="text-sm">
                            {total.events} {total.events === 1 ? 'event' : 'events'}: {total.came} of {total.going} who said Going came (
                            {share(total.share)}), and {total.others} others.
                        </p>
                        <h2 className="text-base font-semibold">By group</h2>
                        <Table
                            head={['Group', 'Events', 'Said Going', 'Came', 'Did not come', 'Share', 'Others', '']}
                            rows={groups.map((row) => [
                                row.group,
                                row.events,
                                row.going,
                                row.came,
                                row.notCame,
                                share(row.share),
                                row.others,
                                <Button
                                    key="d"
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => setDeleting({ kind: 'group', id: row.groupId, name: row.group ?? 'this group' })}
                                >
                                    Delete
                                </Button>,
                            ])}
                        />
                        <h2 className="text-base font-semibold">By month</h2>
                        <Table
                            head={['Month', 'Events', 'Said Going', 'Came', 'Did not come', 'Share', 'Others']}
                            rows={months.map((row) => [row.month, row.events, row.going, row.came, row.notCame, share(row.share), row.others])}
                        />
                        <h2 className="text-base font-semibold">By event</h2>
                        <Table
                            head={['Date', 'Group', 'Event', 'Said Going', 'Came', 'Share', 'Others', '']}
                            rows={events.map((row) => [
                                row.date,
                                row.group,
                                <Link key="e" href={route('admin.attendance.show', row.id)} className="underline">
                                    {row.title}
                                </Link>,
                                row.going,
                                row.came,
                                share(row.share),
                                row.others,
                                <Button
                                    key="d"
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => setDeleting({ kind: 'event', id: row.id, name: row.title })}
                                >
                                    Delete
                                </Button>,
                            ])}
                        />
                    </>
                )}
                <ConfirmDialog
                    open={deleting !== null}
                    onCancel={() => setDeleting(null)}
                    title={
                        deleting?.kind === 'group'
                            ? `Delete every attendance note for ${deleting.name}?`
                            : `Delete the attendance note for ${deleting?.name}?`
                    }
                    description="The counts and the names marked are removed and cannot be brought back."
                    confirmLabel="Delete"
                    destructive
                    onConfirm={() => {
                        if (deleting) {
                            router.post(
                                route(deleting.kind === 'group' ? 'admin.attendance.destroy-group' : 'admin.attendance.destroy-event', deleting.id),
                                {},
                                { onFinish: () => setDeleting(null) },
                            );
                        }
                    }}
                />
            </PageBody>
        </AppLayout>
    );
}

function Table({ head, rows }: { head: string[]; rows: (string | number | null | React.ReactNode)[][] }) {
    return (
        <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
                <thead>
                    <tr className="border-b">
                        {head.map((cell, i) => (
                            <th key={i} className="px-2 py-1 font-medium">
                                {cell}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row, i) => (
                        <tr key={i} className="border-b last:border-0">
                            {row.map((cell, j) => (
                                <td key={j} className="px-2 py-1">
                                    {cell}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
