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
import { choicesQuery, type ReviewProps, type ReviewRow } from '@/lib/collections';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface Row extends ReviewRow {
    id: number;
    name: string;
    city: string;
    line: string;
    season: string;
    by_manager: boolean;
    hidden: boolean;
    checked: string;
    attention: string[];
}

interface Choices {
    status: string;
    q: string;
    city: string;
    attention: string;
    state: string;
}

interface Props {
    markets: Row[];
    page: { current: number; last: number; total: number };
    choices: Choices;
    statuses: Record<string, string>;
    cities: string[];
    counts: { shown: number; all: number };
    review: ReviewProps;
}

export default function MarketsAdminIndex({ markets, page, choices, statuses, cities, counts, review }: Props) {
    const [q, setQ] = useState(choices.q);
    const [selected, setSelected] = useState<number[]>([]);

    const go = (next: Partial<Choices>, to = 1) =>
        router.get(route('markets.manage.index'), choicesQuery({ ...choices, ...next }, to), { preserveScroll: true });

    return (
        <AppLayout breadcrumbs={[{ title: 'Farmers Markets', href: '/manage/markets' }]}>
            <Head title="Farmers Markets" />
            <PageBody>
                <PageHeader
                    title={`Farmers Markets (${counts.all})`}
                    facts={`${counts.shown} shown on the page. Only an administrator makes a record Public.`}
                >
                    <Button size="sm" variant="outline" asChild>
                        <a href={route('markets.index')} target="_blank" rel="noopener">
                            View the page
                        </a>
                    </Button>
                    <Button size="sm" asChild>
                        <Link href={route('markets.manage.create')}>Add a market</Link>
                    </Button>
                    <ExportLinks review={review} filters={choicesQuery(choices)} />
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
                        <Input id="q" type="search" value={q} placeholder="Name or town" onChange={(e) => setQ(e.target.value)} />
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
                        <Label htmlFor="city">Town</Label>
                        <select id="city" className={selectClass} value={choices.city} onChange={(e) => go({ city: e.target.value })}>
                            <option value="">All towns</option>
                            {cities.map((v) => (
                                <option key={v} value={v}>
                                    {v}
                                </option>
                            ))}
                        </select>
                    </div>
                    <ReviewFilters review={review} attention={choices.attention} state={choices.state} onChange={(n) => go(n)} />
                </form>

                {markets.length === 0 ? (
                    <EmptyState title="Nothing matches." />
                ) : (
                    <Panel title={`${page.total} ${page.total === 1 ? 'market' : 'markets'}, page ${page.current} of ${page.last}`}>
                        <BulkBar
                            review={review}
                            routeName="markets.manage.bulk"
                            ids={markets.map((x) => x.id)}
                            selected={selected}
                            onSelect={setSelected}
                            total={page.total}
                            filters={choicesQuery(choices)}
                        />
                        <RowList>
                            {markets.map((r) => (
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
                                                href={route('markets.manage.edit', r.id)}
                                                className="inline-flex min-h-6 items-center font-medium break-words underline underline-offset-4"
                                            >
                                                {r.name}
                                            </Link>
                                            <span className="text-muted-foreground">{r.city}</span>
                                            <ReviewBadges row={r} />
                                            {r.by_manager && <Badge variant="secondary">Last saved by its manager</Badge>}
                                            {r.attention.map((reason) => (
                                                <Badge key={reason} variant="outline">
                                                    {reason}
                                                </Badge>
                                            ))}
                                        </div>
                                        <span className="text-muted-foreground">
                                            {r.season} · {r.line} · Last checked: {r.checked}
                                        </span>
                                    </div>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => router.post(route('markets.manage.checked', r.id), {}, { preserveScroll: true })}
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
