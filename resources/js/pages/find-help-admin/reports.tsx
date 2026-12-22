import { selectClass } from '@/components/arts/shared';
import { Flash } from '@/components/groups/flash';
import { PageBody, PageHeader } from '@/components/layout/page';
import { EmptyState, Panel, RowList } from '@/components/layout/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { Head, Link, router } from '@inertiajs/react';

interface Report {
    id: number;
    resource_id: number;
    resource: string;
    source_id: string | null;
    kind: string;
    description: string;
    received: string | null;
    handled: boolean;
    handled_label: string | null;
}

interface Props {
    reports: Report[];
    choices: { status: string };
    statuses: Record<string, string>;
    counts: { open: number; handled: number };
}

export default function FindHelpReports({ reports, choices, statuses, counts }: Props) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Find Help', href: '/manage/find-help' },
                { title: 'Visitor notes', href: '/manage/find-help/reports' },
            ]}
        >
            <Head title="Find Help visitor notes" />
            <PageBody>
                <PageHeader
                    title={`Visitor notes (${counts.open} open)`}
                    facts={`${counts.handled} handled. Visitors use the form at the foot of a listing to say something is wrong. The note holds no name or contact, so it cannot be answered; check the listing, fix it, then mark the note handled.`}
                >
                    <Button size="sm" variant="outline" asChild>
                        <Link href={route('findhelp.manage.index')}>Back to the records</Link>
                    </Button>
                </PageHeader>
                <Flash />

                <div className="grid max-w-xs gap-2">
                    <Label htmlFor="status">Show</Label>
                    <select
                        id="status"
                        className={selectClass}
                        value={choices.status}
                        onChange={(e) => router.get(route('findhelp.manage.reports'), { status: e.target.value }, { preserveScroll: true })}
                    >
                        {Object.entries(statuses).map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                </div>

                {reports.length === 0 ? (
                    <EmptyState title="No notes." />
                ) : (
                    <Panel title={`${reports.length} ${reports.length === 1 ? 'note' : 'notes'}`}>
                        <RowList>
                            {reports.map((r) => (
                                <li
                                    key={r.id}
                                    className="flex flex-col items-start gap-3 py-3 text-sm first:pt-0 last:pb-0 sm:flex-row sm:justify-between"
                                >
                                    <div className="flex w-full min-w-0 flex-col gap-1 sm:flex-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Link
                                                href={route('findhelp.manage.edit', r.resource_id)}
                                                className="inline-flex min-h-6 items-center font-medium break-words underline underline-offset-4"
                                            >
                                                {r.resource}
                                            </Link>
                                            {r.source_id ? <span className="text-muted-foreground">{r.source_id}</span> : null}
                                            <Badge variant={r.handled ? 'secondary' : 'outline'}>{r.kind}</Badge>
                                        </div>
                                        <p className="break-words whitespace-pre-line">{r.description}</p>
                                        <span className="text-muted-foreground">
                                            Received {r.received}
                                            {r.handled_label ? ` · ${r.handled_label}` : ''}
                                        </span>
                                    </div>
                                    {r.handled ? null : (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() => router.post(route('findhelp.manage.reports.handled', r.id), {}, { preserveScroll: true })}
                                        >
                                            Mark as handled
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </RowList>
                    </Panel>
                )}
            </PageBody>
        </AppLayout>
    );
}
