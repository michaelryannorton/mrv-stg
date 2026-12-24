import { selectClass } from '@/components/arts/shared';
import { BulkBar } from '@/components/collections/bulk-bar';
import { ExportLinks } from '@/components/collections/export-links';
import { ReviewBadges } from '@/components/collections/review-badges';
import { ReviewFilters } from '@/components/collections/review-filters';
import { Flash } from '@/components/groups/flash';
import { PageBody, PageHeader } from '@/components/layout/page';
import { EmptyState, Panel, RowList } from '@/components/layout/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type ReviewProps } from '@/lib/collections';
import { helpListQuery, type HelpListChoices, type HelpOptions, type HelpRow } from '@/lib/find-help-admin';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface Props {
    resources: HelpRow[];
    page: { current: number; last: number; total: number };
    choices: HelpListChoices;
    statuses: Record<string, string>;
    options: HelpOptions;
    counts: { pending: number; ready: number; hold: number; all: number; notes: number };
    review: ReviewProps;
}

export default function FindHelpAdminIndex({ resources, page, choices, statuses, options, counts, review }: Props) {
    const [q, setQ] = useState(choices.q);
    const [selected, setSelected] = useState<number[]>([]);

    const go = (next: Partial<HelpListChoices>, to = 1) =>
        router.get(route('findhelp.manage.index'), helpListQuery({ ...choices, ...next }, to), { preserveScroll: true });

    return (
        <AppLayout breadcrumbs={[{ title: 'Find Help', href: '/manage/find-help' }]}>
            <Head title="Find Help" />
            <PageBody>
                <PageHeader
                    title={`Find Help (${counts.all})`}
                    facts={`${counts.ready} confirmed, ${counts.pending} listed and not confirmed, ${counts.hold} on hold or closed. The page shows confirmed records always, and the others only while the site is private.`}
                >
                    <Button size="sm" variant="outline" asChild>
                        <a href={route('findhelp.index')} target="_blank" rel="noopener">
                            View the page
                        </a>
                    </Button>
                    <Button size="sm" variant="outline" asChild>
                        <Link href={route('findhelp.manage.reports')}>Visitor notes ({counts.notes} open)</Link>
                    </Button>
                    <Button size="sm" asChild>
                        <Link href={route('findhelp.manage.create')}>Add a record</Link>
                    </Button>
                    <ExportLinks review={review} filters={helpListQuery(choices)} />
                </PageHeader>
                <Flash />

                <form
                    className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        go({ q: q.trim() });
                    }}
                >
                    <div className="grid gap-2">
                        <Label htmlFor="q">Search</Label>
                        <Input
                            id="q"
                            type="search"
                            value={q}
                            placeholder="Name, organization or record number"
                            onChange={(e) => setQ(e.target.value)}
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="status">Show</Label>
                        <select id="status" className={selectClass} value={choices.status} onChange={(e) => go({ status: e.target.value })}>
                            {Object.entries(statuses).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="need">Need</Label>
                        <select id="need" className={selectClass} value={choices.need} onChange={(e) => go({ need: e.target.value })}>
                            <option value="">All needs</option>
                            {options.needs.map((n) => (
                                <option key={n.id} value={n.id}>
                                    {n.label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="area">Area</Label>
                        <select id="area" className={selectClass} value={choices.area} onChange={(e) => go({ area: e.target.value })}>
                            <option value="">All areas</option>
                            {Object.entries(options.areas).map(([id, label]) => (
                                <option key={id} value={id}>
                                    {label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <ReviewFilters review={review} attention={choices.attention} state={choices.state} onChange={(n) => go(n)} />
                </form>

                {resources.length === 0 ? (
                    <EmptyState title="No records match." />
                ) : (
                    <Panel title={`${page.total} ${page.total === 1 ? 'record' : 'records'}, page ${page.current} of ${page.last}`}>
                        <BulkBar
                            review={review}
                            routeName="findhelp.manage.bulk"
                            ids={resources.map((x) => x.id)}
                            selected={selected}
                            onSelect={setSelected}
                            total={page.total}
                            filters={helpListQuery(choices)}
                        />
                        <RowList>
                            {resources.map((r) => (
                                <li
                                    key={r.id}
                                    className="flex flex-col items-start gap-3 py-3 text-sm first:pt-0 last:pb-0 sm:flex-row sm:justify-between"
                                >
                                    <input
                                        type="checkbox"
                                        className="mt-1"
                                        aria-label={`Select ${r.name}`}
                                        checked={selected.includes(r.id)}
                                        onChange={(e) => setSelected(e.target.checked ? [...selected, r.id] : selected.filter((id) => id !== r.id))}
                                    />
                                    <div className="flex w-full min-w-0 flex-col gap-1 sm:flex-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Link
                                                href={route('findhelp.manage.edit', r.id)}
                                                className="inline-flex min-h-6 items-center font-medium break-words underline underline-offset-4"
                                            >
                                                {r.name}
                                            </Link>
                                            <span className="text-muted-foreground">{r.source_id}</span>
                                            {r.status_key === 'ready' ? <Badge>Confirmed</Badge> : null}
                                            <ReviewBadges row={r} />
                                            {r.priority === 'high' ? <Badge variant="outline">High priority</Badge> : null}
                                            {r.attention.map((reason) => (
                                                <Badge key={reason} variant="outline">
                                                    {reason}
                                                </Badge>
                                            ))}
                                        </div>
                                        <span className="text-muted-foreground">
                                            {r.status} · {r.scope} · {r.needs.join(', ') || 'No kind of help'} · Confirmed with the provider:{' '}
                                            {r.confirmed}
                                        </span>
                                    </div>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => router.post(route('findhelp.manage.checked', r.id), {}, { preserveScroll: true })}
                                    >
                                        Mark as checked today
                                    </Button>
                                </li>
                            ))}
                        </RowList>
                        {page.last > 1 && (
                            <nav aria-label="Pages of the list" className="mt-4 flex items-center justify-between gap-3">
                                <Button size="sm" variant="outline" disabled={page.current <= 1} onClick={() => go({}, page.current - 1)}>
                                    Previous
                                </Button>
                                <span className="text-muted-foreground text-sm">
                                    Page {page.current} of {page.last}
                                </span>
                                <Button size="sm" variant="outline" disabled={page.current >= page.last} onClick={() => go({}, page.current + 1)}>
                                    Next
                                </Button>
                            </nav>
                        )}
                    </Panel>
                )}
            </PageBody>
        </AppLayout>
    );
}
