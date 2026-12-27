import { PageBody, PageHeader } from '@/components/layout/page';
import { EmptyState, Panel } from '@/components/layout/panel';
import { SafetyTabs } from '@/components/safety/safety-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';

interface Hold {
    id: number;
    kind: string;
    kindLabel: string;
    status: 'pending' | 'approved' | 'rejected' | 'replaced';
    rules: string[];
    text: string;
    written: string;
    group: string | null;
    person: { id: number; name: string; email: string; made: string; tier: string; suspended: boolean } | null;
    reviewer: string | null;
    reviewed: string | null;
    note: string | null;
}

interface QueueProps {
    status: string;
    search: string;
    rule: string | null;
    rules: { key: string; label: string }[];
    counts: Record<string, number>;
    canConfigure: boolean;
    holds: Hold[];
    page: { current: number; last: number; total: number; prev: string | null; next: string | null };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Safety', href: '/admin/safety/queue' }];

const STATUS_LABEL: Record<string, string> = {
    pending: 'Waiting',
    approved: 'Approved',
    rejected: 'Not approved',
    replaced: 'Replaced by its writer',
};

/** One held item: what was written, by whom, and what to do. */
function Item({ hold, selected, onSelect }: { hold: Hold; selected: boolean; onSelect: (on: boolean) => void }) {
    const [note, setNote] = useState('');
    const [suspend, setSuspend] = useState(false);
    const act = (name: 'approve' | 'reject' | 'reopen') =>
        router.post(route(`admin.safety.queue.${name}`, hold.id), name === 'reject' ? { note, suspend } : { note }, { preserveScroll: true });

    return (
        <li className="bg-card flex flex-col gap-3 rounded-xl border p-4" data-hold={hold.id}>
            <div className="flex flex-wrap items-start gap-3">
                {hold.status === 'pending' && (
                    <Checkbox
                        aria-label={`Select the ${hold.kind} by ${hold.person?.name ?? 'a removed account'}`}
                        checked={selected}
                        onCheckedChange={(on) => onSelect(on === true)}
                        className="mt-1"
                    />
                )}
                <div className="min-w-0 flex-1">
                    <p className="text-sm font-medium">
                        {hold.person?.name ?? 'A removed account'}
                        {hold.person && <span className="text-muted-foreground font-normal"> · {hold.person.email}</span>}
                    </p>
                    <p className="text-muted-foreground text-xs">
                        {hold.kindLabel}
                        {hold.group ? ` in ${hold.group}` : ''} · written {hold.written}
                    </p>
                    {hold.person && (
                        <p className="text-muted-foreground text-xs">
                            Account made {hold.person.made} · limits: {hold.person.tier}
                            {hold.person.suspended ? ' · suspended' : ''}
                        </p>
                    )}
                </div>
                <div className="flex flex-wrap items-center gap-1">
                    {hold.rules.map((rule) => (
                        <Badge key={rule} variant="outline">
                            {rule}
                        </Badge>
                    ))}
                    <Badge variant={hold.status === 'pending' ? 'default' : 'secondary'}>{STATUS_LABEL[hold.status]}</Badge>
                </div>
            </div>

            <pre className="bg-muted overflow-x-auto rounded-lg px-3 py-2 font-sans text-sm break-words whitespace-pre-wrap">{hold.text}</pre>

            {hold.status === 'pending' ? (
                <div className="flex flex-wrap items-end gap-2">
                    <label className="grid min-w-48 flex-1 gap-1 text-xs">
                        <span>Note for the history (optional)</span>
                        <Input value={note} maxLength={500} onChange={(e) => setNote(e.target.value)} />
                    </label>
                    <Button type="button" onClick={() => act('approve')}>
                        Approve
                    </Button>
                    <Button type="button" variant="outline" onClick={() => act('reject')}>
                        Do not approve
                    </Button>
                    <label className="flex items-center gap-2 text-xs">
                        <Checkbox checked={suspend} onCheckedChange={(on) => setSuspend(on === true)} />
                        <span>Also suspend the account</span>
                    </label>
                </div>
            ) : (
                <div className="flex flex-wrap items-center gap-3 text-xs">
                    <span className="text-muted-foreground">
                        {STATUS_LABEL[hold.status]} by {hold.reviewer ?? 'a removed account'} · {hold.reviewed}
                        {hold.note ? ` · ${hold.note}` : ''}
                    </span>
                    {hold.status === 'rejected' && (
                        <Button type="button" variant="outline" size="sm" onClick={() => act('reopen')}>
                            Put back in the queue
                        </Button>
                    )}
                </div>
            )}
        </li>
    );
}

export default function Queue({ status, search, rule, rules, counts, canConfigure, holds, page }: QueueProps) {
    const [selected, setSelected] = useState<number[]>([]);
    const [q, setQ] = useState(search);
    const [ruleChoice, setRuleChoice] = useState(rule ?? '');
    const pending = holds.filter((hold) => hold.status === 'pending');

    const filter = (e: FormEvent) => {
        e.preventDefault();
        router.get(route('admin.safety.queue'), { status, q: q || undefined, rule: ruleChoice || undefined }, { preserveState: true });
    };
    const bulk = (action: 'approve' | 'reject') => {
        router.post(route('admin.safety.queue.bulk'), { action, ids: selected }, { preserveScroll: true, onSuccess: () => setSelected([]) });
    };
    const tab = (key: string, label: string, count?: number) => (
        <Link
            key={key}
            href={route('admin.safety.queue', { status: key, q: q || undefined, rule: ruleChoice || undefined })}
            aria-current={status === key ? 'page' : undefined}
            className={status === key ? 'bg-brand text-brand-foreground rounded-full px-3 py-1 text-sm' : 'rounded-full border px-3 py-1 text-sm'}
        >
            {label}
            {count !== undefined ? ` (${count})` : ''}
        </Link>
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Held posts" />
            <PageBody width="wide">
                <PageHeader title="Safety" />
                <SafetyTabs current="queue" held={counts.pending} canConfigure={canConfigure} />

                <Panel description="Posts the site holds for review. Only you and the other reviewers can see them. The person who wrote one sees it as posted and is told nothing, whatever you decide.">
                    <div className="flex flex-wrap items-center gap-2">
                        {tab('pending', 'Waiting', counts.pending ?? 0)}
                        {tab('approved', 'Approved', counts.approved ?? 0)}
                        {tab('rejected', 'Not approved', counts.rejected ?? 0)}
                        {tab('all', 'All')}
                    </div>
                    <form onSubmit={filter} className="mt-3 flex flex-wrap items-end gap-2" role="search">
                        <label className="grid min-w-56 flex-1 gap-1 text-xs">
                            <span>Search the text, the person or the group</span>
                            <Input value={q} onChange={(e) => setQ(e.target.value)} />
                        </label>
                        <label className="grid gap-1 text-xs">
                            <span>Reason</span>
                            <select
                                value={ruleChoice}
                                onChange={(e) => setRuleChoice(e.target.value)}
                                className="border-input bg-card h-10 rounded-md border px-2 text-sm"
                            >
                                <option value="">Any</option>
                                {rules.map((r) => (
                                    <option key={r.key} value={r.key}>
                                        {r.label}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <Button type="submit" variant="outline">
                            Search
                        </Button>
                    </form>
                </Panel>

                {pending.length > 0 && (
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                        <Checkbox
                            aria-label="Select every waiting item on this page"
                            checked={selected.length === pending.length && pending.length > 0}
                            onCheckedChange={(on) => setSelected(on === true ? pending.map((hold) => hold.id) : [])}
                        />
                        <span>{selected.length === 0 ? 'Select several to decide them together' : `${selected.length} selected`}</span>
                        {selected.length > 0 && (
                            <>
                                <Button size="sm" onClick={() => bulk('approve')}>
                                    Approve selected
                                </Button>
                                <Button size="sm" variant="outline" onClick={() => bulk('reject')}>
                                    Do not approve selected
                                </Button>
                            </>
                        )}
                    </div>
                )}

                {holds.length === 0 ? (
                    <EmptyState title={status === 'pending' ? 'Nothing is waiting' : 'Nothing here'} />
                ) : (
                    <ul className="flex flex-col gap-3">
                        {holds.map((hold) => (
                            <Item
                                key={hold.id}
                                hold={hold}
                                selected={selected.includes(hold.id)}
                                onSelect={(on) => setSelected(on ? [...selected, hold.id] : selected.filter((id) => id !== hold.id))}
                            />
                        ))}
                    </ul>
                )}

                {page.last > 1 && (
                    <nav aria-label="Pages" className="flex items-center gap-3 text-sm">
                        {page.prev ? <Link href={page.prev}>Earlier</Link> : <span className="text-muted-foreground">Earlier</span>}
                        <span>
                            Page {page.current} of {page.last}
                        </span>
                        {page.next ? <Link href={page.next}>Later</Link> : <span className="text-muted-foreground">Later</span>}
                    </nav>
                )}
            </PageBody>
        </AppLayout>
    );
}
