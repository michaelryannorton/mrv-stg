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
import { listQuery, type OutingListChoices, type OutingOptions, type OutingRow } from '@/lib/outdoors-admin';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface Props {
    outings: OutingRow[];
    page: { current: number; last: number; total: number };
    choices: OutingListChoices;
    statuses: Record<string, string>;
    options: OutingOptions;
    counts: { shown: number; wording: number; all: number };
    review: ReviewProps;
}

export default function OutdoorsAdminIndex({ outings, page, choices, statuses, options, counts, review }: Props) {
    const [q, setQ] = useState(choices.q);
    const [selected, setSelected] = useState<number[]>([]);

    const go = (next: Partial<OutingListChoices>, to = 1) =>
        router.get(route('outdoors.manage.index'), listQuery({ ...choices, ...next }, to), { preserveScroll: true });

    return (
        <AppLayout breadcrumbs={[{ title: 'Outdoors', href: '/manage/outdoors' }]}>
            <Head title="Outdoors" />
            <PageBody>
                <PageHeader
                    title={`Outdoors (${counts.all})`}
                    facts={`${counts.shown} shown on the page, ${counts.wording} of them with no visitor wording yet. Only an administrator makes a record Public.`}
                >
                    <Button size="sm" variant="outline" asChild>
                        <a href={route('outdoors.index')} target="_blank" rel="noopener">
                            View the page
                        </a>
                    </Button>
                    <Button size="sm" asChild>
                        <Link href={route('outdoors.manage.create')}>Add a place</Link>
                    </Button>
                    <ExportLinks review={review} filters={listQuery(choices)} />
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
                        <Input id="q" type="search" value={q} placeholder="Name, town or record number" onChange={(e) => setQ(e.target.value)} />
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
                        <Label htmlFor="region">Area</Label>
                        <select id="region" className={selectClass} value={choices.region} onChange={(e) => go({ region: e.target.value })}>
                            <option value="">All areas</option>
                            {options.regions.map((r) => (
                                <option key={r} value={r}>
                                    {r}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="reach">Distance group</Label>
                        <select id="reach" className={selectClass} value={choices.reach} onChange={(e) => go({ reach: e.target.value })}>
                            <option value="">All</option>
                            {Object.entries(options.reach).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <ReviewFilters review={review} attention={choices.attention} state={choices.state} onChange={(n) => go(n)} />
                </form>

                {outings.length === 0 ? (
                    <EmptyState title="No places match." />
                ) : (
                    <Panel title={`${page.total} ${page.total === 1 ? 'place' : 'places'}, page ${page.current} of ${page.last}`}>
                        <BulkBar
                            review={review}
                            routeName="outdoors.manage.bulk"
                            ids={outings.map((x) => x.id)}
                            selected={selected}
                            onSelect={setSelected}
                            total={page.total}
                            filters={listQuery(choices)}
                        />
                        <RowList>
                            {outings.map((o) => (
                                <li
                                    key={o.id}
                                    className="flex flex-col items-start gap-3 py-3 text-sm first:pt-0 last:pb-0 sm:flex-row sm:justify-between"
                                >
                                    <input
                                        type="checkbox"
                                        className="mt-1"
                                        aria-label={`Select ${o.name}`}
                                        checked={selected.includes(o.id)}
                                        onChange={(e) => setSelected(e.target.checked ? [...selected, o.id] : selected.filter((id) => id !== o.id))}
                                    />
                                    <div className="flex w-full min-w-0 flex-col gap-1 sm:flex-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Link
                                                href={route('outdoors.manage.edit', o.id)}
                                                className="inline-flex min-h-6 items-center font-medium break-words underline underline-offset-4"
                                            >
                                                {o.name}
                                            </Link>
                                            <span className="text-muted-foreground">{o.locality}</span>
                                            <ReviewBadges row={o} />
                                            {o.attention.map((reason) => (
                                                <Badge key={reason} variant="outline">
                                                    {reason}
                                                </Badge>
                                            ))}
                                        </div>
                                        <span className="text-muted-foreground">
                                            {o.kind} · {o.reach} · {o.access} · Last checked: {o.checked}
                                        </span>
                                    </div>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => router.post(route('outdoors.manage.checked', o.id), {}, { preserveScroll: true })}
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
