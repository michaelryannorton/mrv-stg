import { PageBody, PageHeader } from '@/components/layout/page';
import { EmptyState, Panel } from '@/components/layout/panel';
import { SafetyTabs } from '@/components/safety/safety-tabs';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';

interface Entry {
    id: number;
    when: string;
    action: string;
    what: string;
    who: string | null;
    person: string | null;
    group: string | null;
    note: string | null;
    hold: number | null;
    restorable: boolean;
}

interface Filters {
    action: string;
    who: string;
    person: string;
    group: string;
    from: string;
    to: string;
    q: string;
}

interface HistoryProps {
    source: 'safety' | 'groups';
    filters: Filters;
    actions: { key: string; label: string }[];
    entries: Entry[];
    page: { current: number; last: number; total: number; prev: string | null; next: string | null };
    canConfigure: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Safety', href: '/admin/safety/queue' },
    { title: 'History', href: '/admin/safety/history' },
];

export default function History({ source, filters, actions, entries, page, canConfigure }: HistoryProps) {
    const [form, setForm] = useState<Filters>(filters);
    const set = (name: keyof Filters, value: string) => setForm({ ...form, [name]: value });
    const apply = (e: FormEvent) => {
        e.preventDefault();
        const query = Object.fromEntries(Object.entries(form).filter(([, value]) => value !== ''));
        router.get(route('admin.safety.history'), { source, ...query }, { preserveState: true });
    };
    const field = (name: keyof Filters, label: string, type: 'text' | 'date' = 'text') => (
        <label className="grid gap-1 text-xs">
            <span>{label}</span>
            <Input type={type} value={form[name]} onChange={(e) => set(name, e.target.value)} />
        </label>
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Safety history" />
            <PageBody width="wide">
                <PageHeader title="Safety" />
                <SafetyTabs current="history" canConfigure={canConfigure} />

                <Panel description="Every decision on a held post and every change to the safety settings, with who did it. Dates are Pacific time.">
                    <div className="mb-3 flex flex-wrap gap-2 text-sm">
                        <Link
                            href={route('admin.safety.history')}
                            aria-current={source === 'safety' ? 'page' : undefined}
                            className={
                                source === 'safety' ? 'bg-brand text-brand-foreground rounded-full px-3 py-1' : 'rounded-full border px-3 py-1'
                            }
                        >
                            Held posts and settings
                        </Link>
                        <Link
                            href={route('admin.safety.history', { source: 'groups' })}
                            aria-current={source === 'groups' ? 'page' : undefined}
                            className={
                                source === 'groups' ? 'bg-brand text-brand-foreground rounded-full px-3 py-1' : 'rounded-full border px-3 py-1'
                            }
                        >
                            What group leaders and moderators did
                        </Link>
                    </div>
                    <form onSubmit={apply} className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" role="search">
                        <label className="grid gap-1 text-xs">
                            <span>What was done</span>
                            <select
                                value={form.action}
                                onChange={(e) => set('action', e.target.value)}
                                className="border-input bg-card h-10 rounded-md border px-2 text-sm"
                            >
                                <option value="">Anything</option>
                                {actions.map((action) => (
                                    <option key={action.key} value={action.key}>
                                        {action.label}
                                    </option>
                                ))}
                            </select>
                        </label>
                        {field('who', 'Done by (name or email)')}
                        {field('person', 'Done to or written by (name or email)')}
                        {field('group', 'Group')}
                        {field('from', 'From', 'date')}
                        {field('to', 'To', 'date')}
                        {field('q', 'Search the notes')}
                        <div className="flex items-end gap-2">
                            <Button type="submit">Show</Button>
                            <Button type="button" variant="outline" onClick={() => router.get(route('admin.safety.history'), { source })}>
                                Clear
                            </Button>
                        </div>
                    </form>
                </Panel>

                {entries.length === 0 ? (
                    <EmptyState title="Nothing matches" />
                ) : (
                    <div className="bg-card overflow-x-auto rounded-xl border">
                        <table className="w-full text-left text-sm">
                            <caption className="sr-only">History, newest first</caption>
                            <thead className="bg-muted text-xs">
                                <tr>
                                    <th scope="col" className="px-3 py-2">
                                        When
                                    </th>
                                    <th scope="col" className="px-3 py-2">
                                        What
                                    </th>
                                    <th scope="col" className="px-3 py-2">
                                        By
                                    </th>
                                    <th scope="col" className="px-3 py-2">
                                        About
                                    </th>
                                    <th scope="col" className="px-3 py-2">
                                        Group
                                    </th>
                                    <th scope="col" className="px-3 py-2">
                                        Note
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-border divide-y">
                                {entries.map((entry) => (
                                    <tr key={entry.id} className="align-top">
                                        <td className="px-3 py-2 whitespace-nowrap">{entry.when}</td>
                                        <td className="px-3 py-2">
                                            {entry.what}
                                            {entry.restorable && canConfigure && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    className="mt-1 block"
                                                    onClick={() =>
                                                        router.post(route('admin.safety.settings.restore', entry.id), {}, { preserveScroll: true })
                                                    }
                                                >
                                                    Put the settings back as they were before this
                                                </Button>
                                            )}
                                        </td>
                                        <td className="px-3 py-2">{entry.who ?? 'The site'}</td>
                                        <td className="px-3 py-2">{entry.person ?? ''}</td>
                                        <td className="px-3 py-2">{entry.group ?? ''}</td>
                                        <td className="px-3 py-2 break-words">{entry.note ?? ''}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                {page.last > 1 && (
                    <nav aria-label="Pages" className="flex items-center gap-3 text-sm">
                        {page.prev ? <Link href={page.prev}>Newer</Link> : <span className="text-muted-foreground">Newer</span>}
                        <span>
                            Page {page.current} of {page.last} · {page.total} entries
                        </span>
                        {page.next ? <Link href={page.next}>Older</Link> : <span className="text-muted-foreground">Older</span>}
                    </nav>
                )}
            </PageBody>
        </AppLayout>
    );
}
