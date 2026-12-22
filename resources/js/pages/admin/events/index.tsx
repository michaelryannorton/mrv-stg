import { AccessScopeBadge } from '@/components/access-scope-badge';
import { ConfirmDialog } from '@/components/confirm-dialog';
import EventDescription from '@/components/event-description';
import { Flash } from '@/components/groups/flash';
import { ListCard, SelectionBar } from '@/components/layout/data-list';
import { PageBody, PageHeader } from '@/components/layout/page';
import { EmptyState, Panel } from '@/components/layout/panel';
import { TabNav } from '@/components/layout/tab-nav';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { formatWhen } from '@/lib/event-formatting';
import { matchesQuery } from '@/lib/queue-search';
import {
    compareRows,
    CONFIRM_ACCESS_SCOPES,
    flaggedByTitle,
    freeNote,
    mapNote,
    NOT_MAPPED,
    ONLINE,
    PAGE_SIZE,
    pageOf,
    rowCities,
    rowIds,
    rowInCity,
    rowScope,
    rowText,
    type QueueRow,
    type SortKey,
} from '@/lib/review-queue';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, ArrowDown, ArrowUp, ArrowUpDown, ChevronDown, ChevronRight } from 'lucide-react';
import { Fragment, useEffect, useMemo, useState } from 'react';

type StatusTab = 'pending' | 'past' | 'published' | 'rejected';
type SortDir = 'asc' | 'desc';
type BulkAction = 'approve' | 'reject' | 'revert';

interface AdminEventsIndexProps {
    rows: QueueRow[];
    status: StatusTab;
    counts: Record<StatusTab, number>;
    audiences: { id: number; name: string }[];
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Review queue', href: '/admin/events' }];

const TABS: { value: StatusTab; label: string }[] = [
    { value: 'pending', label: 'Pending' },
    { value: 'past', label: 'Past' },
    { value: 'published', label: 'Published' },
    { value: 'rejected', label: 'Rejected' },
];

const EMPTY: Record<StatusTab, string> = {
    pending: 'Nothing waiting for review right now.',
    past: 'No pending events have passed.',
    published: 'No published events.',
    rejected: 'No rejected events.',
};

const plural = (n: number, word: string) => `${n} ${word}${n === 1 ? '' : 's'}`;

export default function AdminEventsIndex({ rows, status, counts, audiences }: AdminEventsIndexProps) {
    // "Past" holds events still marked pending, so it offers the same actions as "Pending".
    const awaiting = status === 'pending' || status === 'past';

    const [search, setSearch] = useState('');
    const [categoryFilter, setCategoryFilter] = useState('all');
    const [sourceFilter, setSourceFilter] = useState('all');
    const [accessScopeFilter, setAccessScopeFilter] = useState('all');
    const [cityFilter, setCityFilter] = useState('all');
    const [settingDetails, setSettingDetails] = useState(false);
    const [sortKey, setSortKey] = useState<SortKey>('start_at');
    const [sortDir, setSortDir] = useState<SortDir>('asc');
    const [limit, setLimit] = useState(PAGE_SIZE);
    const [selected, setSelected] = useState<Set<number>>(new Set());
    const [open, setOpen] = useState<Set<string>>(new Set());
    const [pendingApproval, setPendingApproval] = useState<{ ids: number[]; flagged: number[] } | null>(null);
    const [pendingTakeDown, setPendingTakeDown] = useState<{ action: 'reject' | 'revert'; ids: number[] } | null>(null);

    useEffect(() => {
        setSelected(new Set());
        setOpen(new Set());
        setSortKey('start_at');
        setSortDir(status === 'past' ? 'desc' : 'asc');
        setLimit(PAGE_SIZE);
    }, [status]);

    // A new search, filter or order starts again at the first rows.
    useEffect(() => {
        setLimit(PAGE_SIZE);
    }, [search, categoryFilter, sourceFilter, accessScopeFilter, cityFilter, sortKey, sortDir]);

    const categoryOptions = useMemo(() => {
        const seen = new Map<string, string>();
        rows.forEach((r) => r.categories.forEach((c) => seen.set(c.slug, c.name)));
        return Array.from(seen, ([slug, name]) => ({ slug, name })).sort((a, b) => a.name.localeCompare(b.name));
    }, [rows]);

    const sourceOptions = useMemo(() => Array.from(new Set(rows.flatMap((r) => (r.source ? [r.source] : [])))).sort(), [rows]);

    const cityOptions = useMemo(() => Array.from(new Set(rows.flatMap(rowCities))).sort(), [rows]);

    const shown = useMemo(() => {
        const filtered = rows.filter((r) => {
            if (categoryFilter !== 'all' && !r.categories.some((c) => c.slug === categoryFilter)) return false;
            if (sourceFilter !== 'all' && r.source !== sourceFilter) return false;
            if (accessScopeFilter !== 'all' && !r.dates.some((d) => d.access_scope === accessScopeFilter)) return false;
            if (cityFilter !== 'all' && !rowInCity(r, cityFilter)) return false;
            return matchesQuery(rowText(r), search);
        });

        return filtered.sort((a, b) => (sortDir === 'asc' ? 1 : -1) * compareRows(a, b, sortKey));
    }, [rows, search, categoryFilter, sourceFilter, accessScopeFilter, cityFilter, sortKey, sortDir]);

    const { drawn, held } = useMemo(() => pageOf(shown, limit), [shown, limit]);
    // "Select everything" covers every row that matches, not only the ones drawn, so a whole search can be approved at once.
    const visibleIds = useMemo(() => shown.flatMap(rowIds), [shown]);
    const allVisibleSelected = visibleIds.length > 0 && visibleIds.every((id) => selected.has(id));
    const selectedRows = rows.filter((r) => r.dates.some((d) => selected.has(d.id))).length;
    const totalDates = rows.reduce((n, r) => n + r.dates.length, 0);

    function toggleSort(key: SortKey) {
        if (sortKey === key) {
            setSortDir((d) => (d === 'asc' ? 'desc' : 'asc'));
        } else {
            setSortKey(key);
            setSortDir('asc');
        }
    }

    function select(ids: number[], on: boolean) {
        setSelected((prev) => {
            const next = new Set(prev);
            ids.forEach((id) => (on ? next.add(id) : next.delete(id)));
            return next;
        });
    }

    function toggleOpen(key: string) {
        setOpen((prev) => {
            const next = new Set(prev);
            if (next.has(key)) next.delete(key);
            else next.add(key);
            return next;
        });
    }

    function act(action: BulkAction, ids: number[]) {
        if (ids.length === 0) return;
        router.post(
            route('admin.events.bulk'),
            { action, ids },
            { preserveScroll: true, preserveState: true, onSuccess: () => setSelected(new Set()) },
        );
    }

    // One gate for the bulk bar, a row and a single date: approves straight away unless some of the dates are not
    // fully public, in which case it asks first.
    function requestApprove(ids: number[]) {
        const idSet = new Set(ids);
        const flagged = rows.flatMap((r) => r.dates.filter((d) => idSet.has(d.id) && CONFIRM_ACCESS_SCOPES.has(d.access_scope)).map((d) => d.id));
        if (flagged.length === 0) {
            act('approve', ids);
            return;
        }
        setPendingApproval({ ids, flagged });
    }

    function confirmApproval(ids: number[]) {
        setPendingApproval(null);
        act('approve', ids);
    }

    // Rejecting or sending back a published date takes it off the public calendar, so that asks first.
    function takeDown(action: 'reject' | 'revert', ids: number[]) {
        if (status === 'published') {
            setPendingTakeDown({ action, ids });
            return;
        }
        act(action, ids);
    }

    // Quiet in a row, so that a long list is not a column of red; the selection bar's buttons are the strong ones.
    function actions(ids: number[], withCount: boolean, inBar = false) {
        const suffix = withCount && ids.length > 1 ? ` ${ids.length}` : '';

        return (
            <>
                {status !== 'published' && (
                    <Button size="sm" variant={inBar ? 'default' : 'outline'} onClick={() => requestApprove(ids)}>
                        Approve{suffix}
                    </Button>
                )}
                {status !== 'rejected' && (
                    <Button
                        size="sm"
                        variant={inBar ? 'destructiveOutline' : 'ghost'}
                        className={inBar ? undefined : 'text-destructive'}
                        onClick={() => takeDown('reject', ids)}
                    >
                        Reject{suffix}
                    </Button>
                )}
                {!awaiting && (
                    <Button size="sm" variant={inBar ? 'outline' : 'ghost'} onClick={() => takeDown('revert', ids)}>
                        Back{suffix}
                    </Button>
                )}
            </>
        );
    }

    function SortHeader({ label, sortKeyValue }: { label: string; sortKeyValue: SortKey }) {
        const Icon = sortKey !== sortKeyValue ? ArrowUpDown : sortDir === 'asc' ? ArrowUp : ArrowDown;
        return (
            <button type="button" onClick={() => toggleSort(sortKeyValue)} className="hover:text-foreground flex items-center gap-1 font-medium">
                {label}
                <Icon className={`size-3.5 ${sortKey === sortKeyValue ? '' : 'opacity-40'}`} />
            </button>
        );
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Review queue" />

            <PageBody width="wide">
                <PageHeader title="Review queue" facts="Events waiting to be approved before they are published." />
                <Flash />

                <TabNav
                    label="Review queue"
                    tabs={TABS.map((tab) => ({
                        label: `${tab.label} (${counts[tab.value]})`,
                        href: route('admin.events.index', { status: tab.value }),
                        current: status === tab.value,
                    }))}
                />

                <Panel tone="tools" className="flex flex-wrap items-center gap-2 p-3">
                    <input
                        type="text"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder={'Search… try coffee OR mixer, -cancelled, "open coffee" (typos ok)'}
                        aria-label="Search the queue"
                        className="border-input bg-card placeholder:text-muted-foreground focus:ring-ring h-10 min-w-0 flex-1 basis-80 rounded-md border px-3 py-2 text-sm focus:ring-2 focus:ring-offset-2 focus:outline-hidden"
                    />

                    <Select value={categoryFilter} onValueChange={setCategoryFilter}>
                        <SelectTrigger className="bg-card w-full sm:w-[160px]">
                            <SelectValue placeholder="All categories" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All categories</SelectItem>
                            {categoryOptions.map((c) => (
                                <SelectItem key={c.slug} value={c.slug}>
                                    {c.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select value={accessScopeFilter} onValueChange={setAccessScopeFilter}>
                        <SelectTrigger className="bg-card w-full sm:w-[180px]">
                            <SelectValue placeholder="All access scopes" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All access scopes</SelectItem>
                            <SelectItem value="public">Public</SelectItem>
                            <SelectItem value="mixed">Mixed access</SelectItem>
                            <SelectItem value="public_with_eligibility">Eligibility-gated</SelectItem>
                            <SelectItem value="public_with_registration">Registration required</SelectItem>
                            <SelectItem value="unknown">Unclassified</SelectItem>
                        </SelectContent>
                    </Select>

                    <Select value={cityFilter} onValueChange={setCityFilter}>
                        <SelectTrigger className="bg-card w-full sm:w-[180px]" aria-label="City">
                            <SelectValue placeholder="All cities" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All cities</SelectItem>
                            <SelectItem value={ONLINE}>Online</SelectItem>
                            <SelectItem value={NOT_MAPPED}>No map point</SelectItem>
                            {cityOptions.map((city) => (
                                <SelectItem key={city} value={city}>
                                    {city}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select value={sourceFilter} onValueChange={setSourceFilter}>
                        <SelectTrigger className="bg-card w-full sm:w-[200px]">
                            <SelectValue placeholder="All sources" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All sources</SelectItem>
                            {sourceOptions.map((name) => (
                                <SelectItem key={name} value={name}>
                                    {name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </Panel>

                {selected.size > 0 && (
                    <SelectionBar
                        label={`${plural(selected.size, 'date')} in ${plural(selectedRows, 'row')} selected`}
                        onClear={() => setSelected(new Set())}
                    >
                        {actions(Array.from(selected), false, true)}
                        <Button size="sm" variant="outline" onClick={() => setSettingDetails(true)}>
                            Set free or audience
                        </Button>
                    </SelectionBar>
                )}

                {shown.length === 0 ? (
                    <EmptyState title={rows.length === 0 ? EMPTY[status] : 'No events match your search or filters.'} />
                ) : (
                    <ListCard>
                        <table className="stack-table stack-select stack-head w-full text-sm">
                            <thead>
                                <tr className="border-border text-muted-foreground border-b text-left">
                                    <th className="w-10 px-3 py-2">
                                        <Checkbox
                                            checked={allVisibleSelected}
                                            onCheckedChange={() => select(visibleIds, !allVisibleSelected)}
                                            aria-label={held > 0 ? `Select all ${shown.length} that match` : 'Select everything shown'}
                                        />
                                    </th>
                                    <th className="px-3 py-2">
                                        <SortHeader label="Title" sortKeyValue="title" />
                                    </th>
                                    <th className="px-3 py-2">
                                        <SortHeader label="When" sortKeyValue="start_at" />
                                    </th>
                                    <th className="px-3 py-2">
                                        <SortHeader label="Place" sortKeyValue="place" />
                                    </th>
                                    <th className="px-3 py-2">
                                        <SortHeader label="Source" sortKeyValue="source" />
                                    </th>
                                    <th className="hidden px-3 py-2 2xl:table-cell">Categories</th>
                                    <th className="stack-hide px-3 py-2">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {drawn.map((row) => {
                                    const ids = rowIds(row);
                                    const first = row.dates[0];
                                    const expanded = open.has(row.key);
                                    const checked = ids.every((id) => selected.has(id))
                                        ? true
                                        : ids.some((id) => selected.has(id))
                                          ? 'indeterminate'
                                          : false;

                                    return (
                                        <Fragment key={row.key}>
                                            <tr className="border-border hover:bg-accent/30 border-b">
                                                <td className="px-3 py-2 align-top">
                                                    <Checkbox
                                                        checked={checked}
                                                        onCheckedChange={() => select(ids, checked !== true)}
                                                        aria-label={`Select ${row.title}`}
                                                    />
                                                </td>
                                                <td className="px-3 py-2 align-top">
                                                    <button
                                                        type="button"
                                                        onClick={() => toggleOpen(row.key)}
                                                        aria-expanded={expanded}
                                                        className="flex items-start gap-1 text-left font-medium"
                                                    >
                                                        {expanded ? (
                                                            <ChevronDown className="mt-0.5 size-4 shrink-0" />
                                                        ) : (
                                                            <ChevronRight className="mt-0.5 size-4 shrink-0" />
                                                        )}
                                                        {row.title}
                                                    </button>
                                                    <div className="mt-1 flex flex-wrap items-center gap-1">
                                                        {row.approved_before && (
                                                            <Badge variant="outline" className="border-success/40 text-success">
                                                                Approved before
                                                            </Badge>
                                                        )}
                                                        {row.by_manager && <Badge variant="outline">Edited by its organization</Badge>}
                                                        {row.places_differ && <Badge variant="outline">Places differ</Badge>}
                                                        {row.descriptions_differ && <Badge variant="outline">Descriptions differ</Badge>}
                                                        <AccessScopeBadge accessScope={rowScope(row)} />
                                                        {freeNote(row) && <Badge variant="outline">{freeNote(row)}</Badge>}
                                                        {row.audiences.map((name) => (
                                                            <Badge key={name} variant="outline">
                                                                {name}
                                                            </Badge>
                                                        ))}
                                                        {row.dates.some((d) => d.stale) && (
                                                            <AlertTriangle
                                                                className="text-warning size-3.5 shrink-0"
                                                                aria-label="Source has changed since a manual edit was locked"
                                                            />
                                                        )}
                                                    </div>
                                                </td>
                                                <td data-label="When" className="text-muted-foreground px-3 py-2 align-top whitespace-nowrap">
                                                    {formatWhen(first)}
                                                    {row.dates.length > 1 && <div className="stack-inline text-xs">{row.dates.length} dates</div>}
                                                </td>
                                                <td data-label="Place" className="text-muted-foreground px-3 py-2 align-top">
                                                    {row.places_differ ? 'Several places' : (first.place ?? '—')}
                                                    {mapNote(row) && <div className="stack-inline text-xs">{mapNote(row)}</div>}
                                                </td>
                                                <td data-label="Source" className="text-muted-foreground px-3 py-2 align-top">
                                                    {row.source ?? row.organizer ?? '—'}
                                                </td>
                                                <td className="hidden px-3 py-2 align-top 2xl:table-cell">
                                                    <div className="flex flex-wrap gap-1">
                                                        {row.categories.map((c) => (
                                                            <Badge key={c.slug} variant="secondary">
                                                                {c.name}
                                                            </Badge>
                                                        ))}
                                                    </div>
                                                </td>
                                                <td className="px-3 py-2 align-top">
                                                    <div className="flex flex-wrap gap-1.5">
                                                        {row.dates.length === 1 && (
                                                            <Button size="sm" variant="ghost" asChild>
                                                                <Link href={route('admin.events.edit', first.id)}>Edit</Link>
                                                            </Button>
                                                        )}
                                                        {actions(ids, true)}
                                                    </div>
                                                </td>
                                            </tr>
                                            {expanded && (
                                                <tr className="border-border bg-accent/20 border-b">
                                                    <td />
                                                    <td colSpan={6} className="px-3 py-3">
                                                        <RowDetail row={row} actions={(id) => actions([id], false)} />
                                                    </td>
                                                </tr>
                                            )}
                                        </Fragment>
                                    );
                                })}
                            </tbody>
                        </table>
                    </ListCard>
                )}

                {shown.length > 0 && (
                    <div className="flex flex-wrap items-center gap-3">
                        <p className="text-muted-foreground text-xs">
                            Showing {drawn.length} of {plural(rows.length, 'row')} ({plural(totalDates, 'date')} in this tab).
                        </p>
                        {held > 0 && (
                            <>
                                <Button type="button" variant="outline" size="sm" onClick={() => setLimit((n) => n + PAGE_SIZE)}>
                                    Show {Math.min(held, PAGE_SIZE)} more
                                </Button>
                                <Button type="button" variant="ghost" size="sm" onClick={() => setLimit(shown.length)}>
                                    Show all {shown.length}
                                </Button>
                            </>
                        )}
                    </div>
                )}
            </PageBody>

            <ConfirmDialog
                open={pendingTakeDown !== null}
                title={pendingTakeDown ? `Take ${plural(pendingTakeDown.ids.length, 'date')} off the public calendar?` : ''}
                description={
                    pendingTakeDown?.action === 'revert'
                        ? 'It goes back to Pending and is not shown until someone approves it again.'
                        : 'It is marked rejected and is not shown. You can approve it again under Rejected.'
                }
                confirmLabel={pendingTakeDown?.action === 'revert' ? 'Move to pending' : 'Reject'}
                destructive
                onConfirm={() => {
                    if (pendingTakeDown) act(pendingTakeDown.action, pendingTakeDown.ids);
                    setPendingTakeDown(null);
                }}
                onCancel={() => setPendingTakeDown(null)}
            />

            <Dialog open={settingDetails} onOpenChange={setSettingDetails}>
                <DialogContent>
                    {settingDetails && (
                        <DetailsBody
                            ids={Array.from(selected)}
                            audiences={audiences}
                            onDone={() => {
                                setSettingDetails(false);
                                setSelected(new Set());
                            }}
                            onCancel={() => setSettingDetails(false)}
                        />
                    )}
                </DialogContent>
            </Dialog>

            <Dialog open={pendingApproval !== null} onOpenChange={(isOpen) => !isOpen && setPendingApproval(null)}>
                <DialogContent>
                    {pendingApproval && (
                        <ApprovalConfirmBody
                            rows={rows}
                            pending={pendingApproval}
                            onConfirm={confirmApproval}
                            onCancel={() => setPendingApproval(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

function Description({ text }: { text: string | null }) {
    return text ? (
        <div className="max-w-prose space-y-2 break-words whitespace-pre-line [&_a]:underline">
            <EventDescription text={text} />
        </div>
    ) : (
        <p className="text-muted-foreground">No description.</p>
    );
}

/** What a curator reads before deciding: the description as the public will see it, and each date with its link. */
function RowDetail({ row, actions }: { row: QueueRow; actions: (id: number) => React.ReactNode }) {
    return (
        <div className="flex flex-col gap-3">
            {!row.descriptions_differ && <Description text={row.descriptions[0]} />}
            <ul className="flex flex-col gap-3">
                {row.dates.map((date) => (
                    <li key={date.id} className="border-border flex flex-col gap-1 border-t pt-2">
                        <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <span className="font-medium">{formatWhen(date)}</span>
                            <span className="text-muted-foreground">{date.place ?? 'No place'}</span>
                            <AccessScopeBadge accessScope={date.access_scope} />
                            {date.link ? (
                                <a href={date.link.url} target="_blank" rel="noopener noreferrer" className="underline underline-offset-2">
                                    {date.link.kind === 'event' ? 'More info' : 'Source calendar'}
                                </a>
                            ) : (
                                <span className="text-warning">No link</span>
                            )}
                            <span className="ml-auto flex gap-1.5">
                                <Button size="sm" variant="outline" asChild>
                                    <Link href={route('admin.events.edit', date.id)}>Edit</Link>
                                </Button>
                                {row.dates.length > 1 && actions(date.id)}
                            </span>
                        </div>
                        {row.descriptions_differ && <Description text={row.descriptions[date.description]} />}
                    </li>
                ))}
            </ul>
        </div>
    );
}

/** Cost and audience for the selected dates. A choice left alone changes nothing. */
function DetailsBody({
    ids,
    audiences,
    onDone,
    onCancel,
}: {
    ids: number[];
    audiences: { id: number; name: string }[];
    onDone: () => void;
    onCancel: () => void;
}) {
    const [free, setFree] = useState('leave');
    const [chosen, setChosen] = useState<number[]>([]);

    function save() {
        router.post(
            route('admin.events.details'),
            { ids, free: free === 'leave' ? null : free, audience_ids: chosen },
            { preserveScroll: true, preserveState: true, onSuccess: onDone },
        );
    }

    return (
        <>
            <DialogHeader>
                <DialogTitle>Set free or audience for {plural(ids.length, 'date')}</DialogTitle>
                <DialogDescription>What you leave alone does not change. Ticked audiences replace the ones there now.</DialogDescription>
            </DialogHeader>
            <label className="flex items-center gap-2 text-sm">
                Cost
                <select value={free} onChange={(e) => setFree(e.target.value)} className="border-input bg-card rounded-md border px-2 py-1">
                    <option value="leave">Leave as is</option>
                    <option value="yes">Free</option>
                    <option value="no">Not free</option>
                    <option value="unknown">Not known</option>
                </select>
            </label>
            <fieldset className="flex flex-wrap gap-3 text-sm">
                <legend className="mb-1 font-medium">Audience</legend>
                {audiences.map((audience) => (
                    <label key={audience.id} className="flex items-center gap-1.5">
                        <Checkbox
                            checked={chosen.includes(audience.id)}
                            onCheckedChange={(on) => setChosen((prev) => (on ? [...prev, audience.id] : prev.filter((id) => id !== audience.id)))}
                        />
                        {audience.name}
                    </label>
                ))}
            </fieldset>
            <DialogFooter>
                <Button variant="outline" onClick={onCancel}>
                    Cancel
                </Button>
                <Button onClick={save} disabled={free === 'leave' && chosen.length === 0}>
                    Save
                </Button>
            </DialogFooter>
        </>
    );
}

const FLAGGED_LIST_LIMIT = 8;

function ApprovalConfirmBody({
    rows,
    pending,
    onConfirm,
    onCancel,
}: {
    rows: QueueRow[];
    pending: { ids: number[]; flagged: number[] };
    onConfirm: (ids: number[]) => void;
    onCancel: () => void;
}) {
    const { ids, flagged } = pending;
    const flaggedIds = new Set(flagged);
    const unflaggedIds = ids.filter((id) => !flaggedIds.has(id));
    const titles = flaggedByTitle(rows, flaggedIds);
    const shown = titles.slice(0, FLAGGED_LIST_LIMIT);
    const hidden = titles.length - shown.length;

    return (
        <>
            <DialogHeader>
                <DialogTitle>
                    {flagged.length} of {ids.length} {ids.length === 1 ? 'date is' : 'dates are'} not fully public
                </DialogTitle>
                <DialogDescription>
                    Approving publishes to the public calendar. These come from sources classified as mixed-access or eligibility-gated, so check that
                    each one is open to the general public.
                </DialogDescription>
            </DialogHeader>

            <ul className="flex max-h-64 flex-col gap-2 overflow-y-auto text-sm">
                {shown.map((t) => (
                    <li key={t.key} className="flex items-start justify-between gap-3">
                        <span>
                            {t.title}
                            {t.count > 1 && ` (${t.count} dates)`}
                        </span>
                        <AccessScopeBadge accessScope={t.access_scope} />
                    </li>
                ))}
                {hidden > 0 && <li className="text-muted-foreground">…and {hidden} more</li>}
            </ul>

            <DialogFooter className="gap-2 sm:gap-2">
                <Button variant="ghost" onClick={onCancel}>
                    Cancel
                </Button>
                {unflaggedIds.length > 0 && (
                    <Button variant="outline" onClick={() => onConfirm(unflaggedIds)}>
                        Approve only the {unflaggedIds.length} fully public
                    </Button>
                )}
                <Button onClick={() => onConfirm(ids)}>Approve all {ids.length}</Button>
            </DialogFooter>
        </>
    );
}
