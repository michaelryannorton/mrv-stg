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
import { guideListQuery, type GuideListChoices, type GuideOptions, type GuideRow } from '@/lib/lead-a-group-admin';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface Props {
    guides: GuideRow[];
    choices: GuideListChoices;
    statuses: Record<string, string>;
    options: GuideOptions;
    counts: { draft: number; ready: number; all: number };
    review: ReviewProps;
}

export default function LeadAGroupAdminIndex({ guides, choices, statuses, options, counts, review }: Props) {
    const [q, setQ] = useState(choices.q);
    const [selected, setSelected] = useState<number[]>([]);

    const go = (next: Partial<GuideListChoices>) =>
        router.get(route('lead.manage.index'), guideListQuery({ ...choices, ...next }), { preserveScroll: true });

    return (
        <AppLayout breadcrumbs={[{ title: 'Lead a Group', href: '/manage/lead-a-group' }]}>
            <Head title="Lead a Group" />
            <PageBody>
                <PageHeader
                    title={`Lead a Group (${counts.all})`}
                    facts={`${counts.ready} reviewed, ${counts.draft} drafts to review. The page shows reviewed guides always, and drafts only while the site is private.`}
                >
                    <Button size="sm" variant="outline" asChild>
                        <a href={route('lead.index')} target="_blank" rel="noopener">
                            View the page
                        </a>
                    </Button>
                    <Button size="sm" asChild>
                        <Link href={route('lead.manage.create')}>Add a guide</Link>
                    </Button>
                    <ExportLinks review={review} filters={guideListQuery(choices)} />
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
                        <Input id="q" type="search" value={q} placeholder="Title or summary" onChange={(e) => setQ(e.target.value)} />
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
                        <Label htmlFor="stage">Stage</Label>
                        <select id="stage" className={selectClass} value={choices.stage} onChange={(e) => go({ stage: e.target.value })}>
                            <option value="">All stages</option>
                            {Object.entries(options.stages).map(([id, label]) => (
                                <option key={id} value={id}>
                                    {label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <ReviewFilters review={review} attention={choices.attention} state={choices.state} onChange={(n) => go(n)} />
                </form>

                {guides.length === 0 ? (
                    <EmptyState title="No guides match." />
                ) : (
                    <Panel title={`${guides.length} ${guides.length === 1 ? 'guide' : 'guides'}`}>
                        <BulkBar
                            review={review}
                            routeName="lead.manage.bulk"
                            ids={guides.map((x) => x.id)}
                            selected={selected}
                            onSelect={setSelected}
                            total={guides.length}
                            filters={guideListQuery(choices)}
                        />
                        <RowList>
                            {guides.map((g) => (
                                <li
                                    key={g.id}
                                    className="flex flex-col items-start gap-3 py-3 text-sm first:pt-0 last:pb-0 sm:flex-row sm:justify-between"
                                >
                                    <input
                                        type="checkbox"
                                        className="mt-1"
                                        aria-label={`Select ${g.title}`}
                                        checked={selected.includes(g.id)}
                                        onChange={(e) => setSelected(e.target.checked ? [...selected, g.id] : selected.filter((id) => id !== g.id))}
                                    />
                                    <div className="flex w-full min-w-0 flex-col gap-1 sm:flex-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Link
                                                href={route('lead.manage.edit', g.id)}
                                                className="inline-flex min-h-6 items-center font-medium break-words underline underline-offset-4"
                                            >
                                                {g.title}
                                            </Link>
                                            {g.status_key === 'ready' ? <Badge>Reviewed</Badge> : <Badge variant="outline">Draft</Badge>}
                                            <ReviewBadges row={g} />
                                        </div>
                                        <span className="text-muted-foreground">
                                            {g.stage} · {g.minutes} min read · Reviewed by an editor: {g.reviewed}
                                        </span>
                                    </div>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => router.post(route('lead.manage.checked', g.id), {}, { preserveScroll: true })}
                                    >
                                        Mark as checked today
                                    </Button>
                                </li>
                            ))}
                        </RowList>
                    </Panel>
                )}
            </PageBody>
        </AppLayout>
    );
}
