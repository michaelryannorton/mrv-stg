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
import { galleryListQuery, type GalleryListChoices, type GalleryOptions, type GalleryRow } from '@/lib/galleries-admin';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface Props {
    galleries: GalleryRow[];
    page: { current: number; last: number; total: number };
    choices: GalleryListChoices;
    statuses: Record<string, string>;
    options: GalleryOptions;
    counts: { shown: number; wording: number; all: number };
    review: ReviewProps;
}

export default function GalleriesAdminIndex({ galleries, page, choices, statuses, options, counts, review }: Props) {
    const [q, setQ] = useState(choices.q);
    const [selected, setSelected] = useState<number[]>([]);

    const go = (next: Partial<GalleryListChoices>, to = 1) =>
        router.get(route('galleries.manage.index'), galleryListQuery({ ...choices, ...next }, to), { preserveScroll: true });

    return (
        <AppLayout breadcrumbs={[{ title: 'Art galleries', href: '/manage/galleries' }]}>
            <Head title="Art galleries" />
            <PageBody>
                <PageHeader
                    title={`Art galleries (${counts.all})`}
                    facts={`${counts.shown} shown on the page, ${counts.wording} of them with no visitor wording yet. Only an administrator makes a record Public.`}
                >
                    <Button size="sm" variant="outline" asChild>
                        <a href={route('galleries.index')} target="_blank" rel="noopener">
                            View the page
                        </a>
                    </Button>
                    <Button size="sm" asChild>
                        <Link href={route('galleries.manage.create')}>Add a record</Link>
                    </Button>
                    <ExportLinks review={review} filters={galleryListQuery(choices)} />
                </PageHeader>
                <Flash />

                <form
                    className="grid gap-3 sm:grid-cols-3"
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
                        <Label htmlFor="area">Area</Label>
                        <select id="area" className={selectClass} value={choices.area} onChange={(e) => go({ area: e.target.value })}>
                            <option value="">All areas</option>
                            {options.areas.map((a) => (
                                <option key={a} value={a}>
                                    {a}
                                </option>
                            ))}
                        </select>
                    </div>
                    <ReviewFilters review={review} attention={choices.attention} state={choices.state} onChange={(n) => go(n)} />
                </form>

                {galleries.length === 0 ? (
                    <EmptyState title="No records match." />
                ) : (
                    <Panel title={`${page.total} ${page.total === 1 ? 'record' : 'records'}, page ${page.current} of ${page.last}`}>
                        <BulkBar
                            review={review}
                            routeName="galleries.manage.bulk"
                            ids={galleries.map((x) => x.id)}
                            selected={selected}
                            onSelect={setSelected}
                            total={page.total}
                            filters={galleryListQuery(choices)}
                        />
                        <RowList>
                            {galleries.map((g) => (
                                <li
                                    key={g.id}
                                    className="flex flex-col items-start gap-3 py-3 text-sm first:pt-0 last:pb-0 sm:flex-row sm:justify-between"
                                >
                                    <input
                                        type="checkbox"
                                        className="mt-1"
                                        aria-label={`Select ${g.name}`}
                                        checked={selected.includes(g.id)}
                                        onChange={(e) => setSelected(e.target.checked ? [...selected, g.id] : selected.filter((id) => id !== g.id))}
                                    />
                                    <div className="flex w-full min-w-0 flex-col gap-1 sm:flex-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Link
                                                href={route('galleries.manage.edit', g.id)}
                                                className="inline-flex min-h-6 items-center font-medium break-words underline underline-offset-4"
                                            >
                                                {g.name}
                                            </Link>
                                            <span className="text-muted-foreground">{g.city}</span>
                                            <ReviewBadges row={g} />
                                            {g.attention.map((reason) => (
                                                <Badge key={reason} variant="outline">
                                                    {reason}
                                                </Badge>
                                            ))}
                                        </div>
                                        <span className="text-muted-foreground">
                                            {g.type} · {g.area} · Last checked: {g.checked}
                                        </span>
                                    </div>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => router.post(route('galleries.manage.checked', g.id), {}, { preserveScroll: true })}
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
