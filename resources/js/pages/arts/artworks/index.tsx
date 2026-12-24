import { ArtsPage, selectClass } from '@/components/arts/shared';
import { BulkBar } from '@/components/collections/bulk-bar';
import { ExportLinks } from '@/components/collections/export-links';
import { ReviewBadges } from '@/components/collections/review-badges';
import { ReviewFilters } from '@/components/collections/review-filters';
import { EmptyState, Panel, RowList } from '@/components/layout/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { choicesQuery, type ReviewProps, type ReviewRow } from '@/lib/collections';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface Row extends ReviewRow {
    id: number;
    code: string;
    title: string;
    town: string;
    type: string;
    artists: string;
    pictures: number;
    withheld: boolean;
    hidden: boolean;
    checked: string;
    attention: string[];
}

interface Choices {
    status: string;
    q: string;
    town: string;
    type: string;
    attention: string;
    state: string;
}

interface Props {
    artworks: Row[];
    page: { current: number; last: number; total: number };
    choices: Choices;
    statuses: Record<string, string>;
    types: string[];
    towns: string[];
    counts: { shown: number; all: number };
    review: ReviewProps;
}

export default function ArtworksIndex({ artworks, page, choices, statuses, types, towns, counts, review }: Props) {
    const [q, setQ] = useState(choices.q);
    const [selected, setSelected] = useState<number[]>([]);

    const go = (next: Partial<Choices>, to = 1) =>
        router.get(route('arts.artworks.index'), choicesQuery({ ...choices, ...next }, to), { preserveScroll: true });

    return (
        <ArtsPage
            title={`Public Art (${counts.all})`}
            crumbs={[{ title: 'Artworks', href: '/manage/arts/artworks' }]}
            action={
                <>
                    <Button size="sm" variant="outline" asChild>
                        <a href={route('art.index')} target="_blank" rel="noopener">
                            View the page
                        </a>
                    </Button>
                    <Button size="sm" asChild>
                        <Link href={route('arts.artworks.create')}>Add an artwork</Link>
                    </Button>
                    <ExportLinks review={review} filters={choicesQuery(choices)} />
                </>
            }
        >
            <p className="text-muted-foreground text-sm">{counts.shown} shown on the pages. Only an administrator makes a record Public.</p>
            <form
                className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    go({ q: q.trim() });
                }}
            >
                <div className="grid gap-2">
                    <Label htmlFor="q">Search</Label>
                    <Input id="q" type="search" value={q} placeholder="Title, town or code" onChange={(e) => setQ(e.target.value)} />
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
                    <Label htmlFor="town">Town</Label>
                    <select id="town" className={selectClass} value={choices.town} onChange={(e) => go({ town: e.target.value })}>
                        <option value="">All towns</option>
                        {towns.map((v) => (
                            <option key={v} value={v}>
                                {v}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="type">Type</Label>
                    <select id="type" className={selectClass} value={choices.type} onChange={(e) => go({ type: e.target.value })}>
                        <option value="">All types</option>
                        {types.map((v) => (
                            <option key={v} value={v}>
                                {v}
                            </option>
                        ))}
                    </select>
                </div>
                <ReviewFilters review={review} attention={choices.attention} state={choices.state} onChange={(n) => go(n)} />
            </form>

            {artworks.length === 0 ? (
                <EmptyState title="Nothing matches." />
            ) : (
                <Panel title={`${page.total} ${page.total === 1 ? 'artwork' : 'artworks'}, page ${page.current} of ${page.last}`}>
                    <BulkBar
                        review={review}
                        routeName="arts.artworks.bulk"
                        ids={artworks.map((x) => x.id)}
                        selected={selected}
                        onSelect={setSelected}
                        total={page.total}
                        filters={choicesQuery(choices)}
                    />
                    <RowList>
                        {artworks.map((r) => (
                            <li
                                key={r.id}
                                className="flex flex-col items-start gap-3 py-3 text-sm first:pt-0 last:pb-0 sm:flex-row sm:justify-between"
                            >
                                <input
                                    type="checkbox"
                                    className="mt-1"
                                    aria-label={`Select ${r.title}`}
                                    checked={selected.includes(r.id)}
                                    onChange={(e) => setSelected(e.target.checked ? [...selected, r.id] : selected.filter((id) => id !== r.id))}
                                />
                                <div className="flex w-full min-w-0 flex-col gap-1 sm:flex-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Link
                                            href={route('arts.artworks.edit', r.id)}
                                            className="inline-flex min-h-6 items-center font-medium break-words underline underline-offset-4"
                                        >
                                            {r.title}
                                        </Link>
                                        <span className="text-muted-foreground">{r.town}</span>
                                        <ReviewBadges row={r} />
                                        {r.withheld && <Badge variant="secondary">Withheld</Badge>}
                                        {r.attention.map((reason) => (
                                            <Badge key={reason} variant="outline">
                                                {reason}
                                            </Badge>
                                        ))}
                                    </div>
                                    <span className="text-muted-foreground">
                                        {r.code} · {r.type} · {r.artists || 'No artist listed'} · {r.pictures}{' '}
                                        {r.pictures === 1 ? 'picture' : 'pictures'} · Last checked: {r.checked}
                                    </span>
                                </div>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => router.post(route('arts.artworks.checked', r.id), {}, { preserveScroll: true })}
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
        </ArtsPage>
    );
}
