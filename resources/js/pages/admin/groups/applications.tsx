import { ListCard } from '@/components/layout/data-list';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Panel } from '@/components/layout/panel';
import MrvChart from '@/components/mrv/chart';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { CATEGORICAL } from '@/lib/mrv/chart-theme';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { type ChartConfiguration } from 'chart.js';

interface Figures {
    waiting: number;
    oldestDays: number | null;
    decided: number;
    approved: number;
    declined: number;
    approvedShare: number | null;
    declinedShare: number | null;
    medianHours: number | null;
    meanHours: number | null;
    withdrawn: number;
    received: number;
}

interface Props {
    period: '30' | '90' | 'all';
    reapplies: {
        weekly: { week: string; repeats: number; afterDecline: number }[];
        accounts: { user: string; group: string; total: number; repeats: number; afterDecline: number; last: string; application: number }[];
        accountsTotal: number;
        groups: { group: string; repeats: number; afterDecline: number; people: number }[];
    };
    speed: {
        all: Figures & { oldestGroup: string | null };
        groups: (Figures & { group: string })[];
        weekly: { week: string; received: number }[];
        ages: { label: string; count: number }[];
    };
    recent: { id: number; user: string | null; group: string | null; status: string; asked: string; decided: string | null }[];
}

const PERIODS: { key: Props['period']; label: string }[] = [
    { key: '30', label: '30 days' },
    { key: '90', label: '90 days' },
    { key: 'all', label: 'All' },
];

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Manage groups', href: '/admin/groups' },
    { title: 'Join requests', href: '/admin/groups/applications' },
];

const day = (iso: string) => new Date(iso).toLocaleDateString('en-US', { dateStyle: 'medium', timeZone: 'America/Los_Angeles' });
const weekLabel = (week: string) => new Date(`${week}T12:00:00`).toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
const hours = (value: number | null) => (value === null ? '–' : value < 48 ? `${value} hours` : `${(value / 24).toFixed(1)} days`);
const days = (value: number | null) => (value === null ? '–' : `${value} days`);
const share = (value: number | null) => (value === null ? '–' : `${value}%`);

const axis = { grid: { color: 'rgba(0,0,0,0.06)' }, border: { display: false } };

/** Weekly bars, one or two series; two are stacked and carry a legend, one does not need it. */
function weeklyChart(weeks: string[], series: { label: string; values: number[]; color: string }[]): ChartConfiguration<'bar'> {
    return {
        type: 'bar',
        data: {
            labels: weeks.map(weekLabel),
            datasets: series.map((one) => ({
                label: one.label,
                data: one.values,
                backgroundColor: one.color,
                borderRadius: 3,
                borderSkipped: false,
                maxBarThickness: 18,
            })),
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: { x: { stacked: true, grid: { display: false } }, y: { stacked: true, beginAtZero: true, ticks: { precision: 0 }, ...axis } },
            plugins: { legend: { display: series.length > 1 } },
        },
    };
}

function Table({ caption, head, children }: { caption: string; head: string[]; children: React.ReactNode }) {
    return (
        <ListCard>
            <table className="stack-table w-full text-left text-sm">
                <caption className="text-muted-foreground px-3 py-2 text-left text-xs">{caption}</caption>
                <thead className="border-border bg-muted/40 text-muted-foreground border-b text-xs">
                    <tr>
                        {head.map((label, at) => (
                            <th key={label} className={`px-3 py-2 font-medium ${at > 0 ? 'text-right' : ''}`}>
                                {label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>{children}</tbody>
            </table>
        </ListCard>
    );
}

const cell = 'px-3 py-2 text-right tabular-nums';

export default function GroupApplications({ period, reapplies, speed, recent }: Props) {
    const weeks = reapplies.weekly.map((row) => row.week);
    const repeatChart = weeklyChart(weeks, [
        { label: 'Repeats after a decline', values: reapplies.weekly.map((row) => row.afterDecline), color: CATEGORICAL[0] },
        { label: 'Other repeats', values: reapplies.weekly.map((row) => row.repeats - row.afterDecline), color: CATEGORICAL[1] },
    ]);
    const receivedChart = weeklyChart(
        speed.weekly.map((row) => row.week),
        [{ label: 'Requests received', values: speed.weekly.map((row) => row.received), color: CATEGORICAL[1] }],
    );
    const ageChart: ChartConfiguration<'bar'> = {
        type: 'bar',
        data: {
            labels: speed.ages.map((band) => band.label),
            datasets: [
                {
                    label: 'Requests waiting',
                    data: speed.ages.map((band) => band.count),
                    backgroundColor: CATEGORICAL[2],
                    borderRadius: 3,
                    borderSkipped: false,
                },
            ],
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            scales: { x: { beginAtZero: true, ticks: { precision: 0 }, ...axis }, y: { grid: { display: false } } },
            plugins: { legend: { display: false } },
        },
    };
    const all = speed.all;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Join requests" />
            <PageBody width="wide">
                <PageHeader title="Join requests">
                    <nav aria-label="Period" className="flex gap-1">
                        {PERIODS.map((one) => (
                            <Button key={one.key} size="sm" variant={period === one.key ? 'default' : 'outline'} asChild>
                                <Link
                                    href={`${route('admin.groups.applications.index')}?period=${one.key}`}
                                    aria-current={period === one.key ? 'true' : undefined}
                                >
                                    {one.label}
                                </Link>
                            </Button>
                        ))}
                    </nav>
                </PageHeader>
                <p className="text-muted-foreground text-sm">
                    These figures come from the record of requests to join groups. They show no answers. Decision figures cover requests decided in
                    the period, and waiting figures are as of now. Weeks start on Monday, Pacific time. Nothing here stops anyone from asking.
                </p>

                <Panel title="Decision speed">
                    <div className="grid gap-5">
                        <dl className="grid grid-cols-2 gap-3 text-sm md:grid-cols-4">
                            {[
                                ['Waiting now', String(all.waiting)],
                                [
                                    'Oldest waiting',
                                    all.oldestDays === null ? '–' : `${days(all.oldestDays)}${all.oldestGroup ? `, ${all.oldestGroup}` : ''}`,
                                ],
                                ['Median time to a decision', hours(all.medianHours)],
                                ['Mean time to a decision', hours(all.meanHours)],
                                ['Approved', `${all.approved} (${share(all.approvedShare)})`],
                                ['Declined', `${all.declined} (${share(all.declinedShare)})`],
                                ['Taken back', String(all.withdrawn)],
                                ['Received', String(all.received)],
                            ].map(([label, value]) => (
                                <div key={label}>
                                    <dt className="text-muted-foreground">{label}</dt>
                                    <dd className="font-medium">{value}</dd>
                                </div>
                            ))}
                        </dl>

                        <div className="grid items-start gap-4 lg:grid-cols-2">
                            <div>
                                <h3 className="mb-2 text-sm font-medium">Requests received each week</h3>
                                <div
                                    role="img"
                                    aria-label="Bar chart of requests received each week. The table beside it has the same numbers."
                                    className="relative h-56"
                                >
                                    <MrvChart config={receivedChart} />
                                </div>
                            </div>
                            <Table caption="Requests received each week" head={['Week starting', 'Received']}>
                                {[...speed.weekly].reverse().map((row) => (
                                    <tr key={row.week} className="border-border border-b last:border-0">
                                        <td className="px-3 py-2">{weekLabel(row.week)}</td>
                                        <td data-label="Received" className={cell}>
                                            {row.received}
                                        </td>
                                    </tr>
                                ))}
                            </Table>
                        </div>

                        <div className="grid items-start gap-4 lg:grid-cols-2">
                            <div>
                                <h3 className="mb-2 text-sm font-medium">How long waiting requests have waited</h3>
                                <div
                                    role="img"
                                    aria-label="Bar chart of waiting requests by age. The table beside it has the same numbers."
                                    className="relative h-56"
                                >
                                    <MrvChart config={ageChart} />
                                </div>
                            </div>
                            <Table caption="Waiting requests by age, now" head={['Age', 'Waiting']}>
                                {speed.ages.map((band) => (
                                    <tr key={band.label} className="border-border border-b last:border-0">
                                        <td className="px-3 py-2">{band.label}</td>
                                        <td data-label="Waiting" className={cell}>
                                            {band.count}
                                        </td>
                                    </tr>
                                ))}
                            </Table>
                        </div>

                        <Table
                            caption="By group, busiest first"
                            head={['Group', 'Waiting', 'Oldest', 'Median', 'Mean', 'Approved', 'Declined', 'Taken back', 'Received']}
                        >
                            {speed.groups.map((row) => (
                                <tr key={row.group} className="border-border border-b last:border-0">
                                    <td className="px-3 py-2 font-medium">{row.group}</td>
                                    <td data-label="Waiting" className={cell}>
                                        {row.waiting}
                                    </td>
                                    <td data-label="Oldest" className={cell}>
                                        {days(row.oldestDays)}
                                    </td>
                                    <td data-label="Median" className={cell}>
                                        {hours(row.medianHours)}
                                    </td>
                                    <td data-label="Mean" className={cell}>
                                        {hours(row.meanHours)}
                                    </td>
                                    <td data-label="Approved" className={cell}>
                                        {row.approved} ({share(row.approvedShare)})
                                    </td>
                                    <td data-label="Declined" className={cell}>
                                        {row.declined} ({share(row.declinedShare)})
                                    </td>
                                    <td data-label="Taken back" className={cell}>
                                        {row.withdrawn}
                                    </td>
                                    <td data-label="Received" className={cell}>
                                        {row.received}
                                    </td>
                                </tr>
                            ))}
                        </Table>
                    </div>
                </Panel>

                <Panel
                    title="Asking again"
                    description="A repeat is a person’s second or later request to the same group. After a decline means an earlier request of theirs to that group had been declined."
                >
                    <div className="grid gap-5">
                        <div className="grid items-start gap-4 lg:grid-cols-2">
                            <div>
                                <h3 className="mb-2 text-sm font-medium">Repeat requests each week</h3>
                                <div
                                    role="img"
                                    aria-label="Stacked bar chart of repeat requests each week, split into those after a decline and others. The table beside it has the same numbers."
                                    className="relative h-56"
                                >
                                    <MrvChart config={repeatChart} />
                                </div>
                            </div>
                            <Table caption="Repeat requests each week" head={['Week starting', 'Repeats', 'After a decline']}>
                                {[...reapplies.weekly].reverse().map((row) => (
                                    <tr key={row.week} className="border-border border-b last:border-0">
                                        <td className="px-3 py-2">{weekLabel(row.week)}</td>
                                        <td data-label="Repeats" className={cell}>
                                            {row.repeats}
                                        </td>
                                        <td data-label="After a decline" className={cell}>
                                            {row.afterDecline}
                                        </td>
                                    </tr>
                                ))}
                            </Table>
                        </div>

                        <Table
                            caption="By group: repeats after a decline, and how many different people made them"
                            head={['Group', 'Repeats', 'After a decline', 'People after a decline']}
                        >
                            {reapplies.groups.length === 0 && (
                                <tr>
                                    <td className="text-muted-foreground px-3 py-2" colSpan={4}>
                                        No repeat requests in this period.
                                    </td>
                                </tr>
                            )}
                            {reapplies.groups.map((row) => (
                                <tr key={row.group} className="border-border border-b last:border-0">
                                    <td className="px-3 py-2 font-medium">{row.group}</td>
                                    <td data-label="Repeats" className={cell}>
                                        {row.repeats}
                                    </td>
                                    <td data-label="After a decline" className={cell}>
                                        {row.afterDecline}
                                    </td>
                                    <td data-label="People after a decline" className={cell}>
                                        {row.people}
                                    </td>
                                </tr>
                            ))}
                        </Table>

                        <Table
                            caption={`Accounts that asked again, most repeats first (${reapplies.accounts.length} of ${reapplies.accountsTotal} shown)`}
                            head={['Account', 'Group', 'Requests in all', 'Repeats', 'After a decline', 'Last request', '']}
                        >
                            {reapplies.accounts.length === 0 && (
                                <tr>
                                    <td className="text-muted-foreground px-3 py-2" colSpan={7}>
                                        No account asked again in this period.
                                    </td>
                                </tr>
                            )}
                            {reapplies.accounts.map((row) => (
                                <tr key={`${row.user}-${row.group}`} className="border-border border-b last:border-0">
                                    <td className="px-3 py-2 font-medium">{row.user}</td>
                                    <td data-label="Group" className={cell}>
                                        {row.group}
                                    </td>
                                    <td data-label="Requests in all" className={cell}>
                                        {row.total}
                                    </td>
                                    <td data-label="Repeats" className={cell}>
                                        {row.repeats}
                                    </td>
                                    <td data-label="After a decline" className={cell}>
                                        {row.afterDecline}
                                    </td>
                                    <td data-label="Last request" className={cell}>
                                        {day(row.last)}
                                    </td>
                                    <td className="px-3 py-2 text-right">
                                        <Link
                                            className="underline underline-offset-4"
                                            href={route('admin.groups.applications.show', row.application)}
                                        >
                                            Open
                                        </Link>
                                    </td>
                                </tr>
                            ))}
                        </Table>
                    </div>
                </Panel>

                <Panel
                    title="Newest requests"
                    description="A way into one request, for a dispute. Opening one shows what happened to it; its answers are on a further screen, and reading them is logged."
                >
                    <Table caption="The newest requests in this period" head={['Person', 'Group', 'Status', 'Asked', 'Decided', '']}>
                        {recent.length === 0 && (
                            <tr>
                                <td className="text-muted-foreground px-3 py-2" colSpan={6}>
                                    No requests in this period.
                                </td>
                            </tr>
                        )}
                        {recent.map((row) => (
                            <tr key={row.id} className="border-border border-b last:border-0">
                                <td className="px-3 py-2 font-medium">{row.user ?? 'Account removed'}</td>
                                <td data-label="Group" className={cell}>
                                    {row.group}
                                </td>
                                <td data-label="Status" className={cell}>
                                    {row.status}
                                </td>
                                <td data-label="Asked" className={cell}>
                                    {day(row.asked)}
                                </td>
                                <td data-label="Decided" className={cell}>
                                    {row.decided ? day(row.decided) : '–'}
                                </td>
                                <td className="px-3 py-2 text-right">
                                    <Link className="underline underline-offset-4" href={route('admin.groups.applications.show', row.id)}>
                                        Open
                                    </Link>
                                </td>
                            </tr>
                        ))}
                    </Table>
                </Panel>
            </PageBody>
        </AppLayout>
    );
}
