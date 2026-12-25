import { selectClass } from '@/components/arts/shared';
import { Flash } from '@/components/groups/flash';
import { PageBody, PageHeader } from '@/components/layout/page';
import { EmptyState, Panel, RowList } from '@/components/layout/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { clearedLine, restrictionText, RIGHTS_BASES, type RightsInfo } from '@/lib/pictures';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface Row {
    id: number;
    url: string;
    record: string;
    href: string;
    creator: string;
    license: string;
    approved: boolean;
    shown: boolean;
    rights: RightsInfo;
}

interface Filters {
    collection: string;
    status: string;
    basis: string;
    restriction: string;
    flag: string;
}

interface Props {
    rows: Row[];
    page: { current: number; last: number; total: number };
    filters: Filters;
    choices: {
        collections: Record<string, string>;
        statuses: Record<string, string>;
        bases: Record<string, string>;
        restrictions: Record<string, string>;
        flags: Record<string, string>;
    };
    counts: Record<string, number>;
    canExport: boolean;
}

function Select({
    id,
    label,
    value,
    options,
    all,
    onChange,
}: {
    id: string;
    label: string;
    value: string;
    options: Record<string, string>;
    all?: string;
    onChange: (value: string) => void;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <select id={id} className={selectClass} value={value} onChange={(e) => onChange(e.target.value)}>
                {all && <option value="all">{all}</option>}
                {Object.entries(options).map(([key, text]) => (
                    <option key={key} value={key}>
                        {text}
                    </option>
                ))}
            </select>
        </div>
    );
}

export default function PictureRights({ rows, page, filters, choices, counts, canExport }: Props) {
    const [selected, setSelected] = useState<number[]>([]);
    const go = (next: Partial<Filters>, to = 1) =>
        router.get(route('admin.picture-rights.index'), { ...filters, ...next, page: to }, { preserveScroll: true });
    const bulk = (action: 'confirm' | 'withdraw') =>
        router.post(
            route('admin.picture-rights.bulk'),
            { collection: filters.collection, action, ids: selected },
            { preserveScroll: true, onSuccess: () => setSelected([]) },
        );
    const query = new URLSearchParams(Object.entries(filters)).toString();

    return (
        <AppLayout breadcrumbs={[{ title: 'Picture rights', href: '/admin/picture-rights' }]}>
            <Head title="Picture rights" />
            <PageBody>
                <PageHeader
                    title="Picture rights"
                    facts={`${choices.collections[filters.collection]}: ${counts.pictures} pictures, ${counts.cleared} cleared, ${counts.at_import} of them at import with nobody having looked, ${counts.not_checked} not checked. ${counts.public_without_picture} of ${counts.records} records have no shown picture while Public.`}
                >
                    {canExport && (
                        <Button size="sm" variant="outline" asChild>
                            <a href={`${route('admin.picture-rights.export')}?${query}`}>Download this list (CSV)</a>
                        </Button>
                    )}
                </PageHeader>
                <Flash />
                <p className="text-sm">
                    A picture is shown to visitors only when it is ticked for the page and its rights are Cleared. Change one on the screen of the
                    record it is on. Here you can confirm pictures that were cleared at import, or take a clearing back. Confirming a picture also
                    states that you have seen it and that it is a photograph made without AI tools.
                </p>

                <form className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5" onSubmit={(e) => e.preventDefault()}>
                    <Select
                        id="collection"
                        label="Collection"
                        value={filters.collection}
                        options={choices.collections}
                        onChange={(v) => go({ collection: v })}
                    />
                    <Select
                        id="status"
                        label="Rights status"
                        value={filters.status}
                        options={choices.statuses}
                        all="Any"
                        onChange={(v) => go({ status: v })}
                    />
                    <Select id="basis" label="Basis" value={filters.basis} options={choices.bases} all="Any" onChange={(v) => go({ basis: v })} />
                    <Select
                        id="restriction"
                        label="License restrictions"
                        value={filters.restriction}
                        options={choices.restrictions}
                        all="Any"
                        onChange={(v) => go({ restriction: v })}
                    />
                    <Select
                        id="flag"
                        label="Needs a look"
                        value={filters.flag}
                        options={choices.flags}
                        all="Everything"
                        onChange={(v) => go({ flag: v })}
                    />
                </form>

                {rows.length === 0 ? (
                    <EmptyState title="Nothing matches." />
                ) : (
                    <Panel title={`${page.total} ${page.total === 1 ? 'picture' : 'pictures'}, page ${page.current} of ${page.last}`}>
                        <div className="mb-3 flex flex-wrap items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                aria-label="Select the pictures on this page"
                                checked={selected.length === rows.length}
                                onChange={(e) => setSelected(e.target.checked ? rows.map((r) => r.id) : [])}
                            />
                            <span>{selected.length === 0 ? 'Nothing selected.' : `${selected.length} selected.`}</span>
                            <Button size="sm" variant="outline" disabled={selected.length === 0} onClick={() => bulk('confirm')}>
                                Confirm as checked
                            </Button>
                            <Button size="sm" variant="outline" disabled={selected.length === 0} onClick={() => bulk('withdraw')}>
                                Take the clearing back
                            </Button>
                        </div>
                        <RowList>
                            {rows.map((r) => (
                                <li key={r.id} className="flex items-start gap-3 py-3 text-sm first:pt-0 last:pb-0">
                                    <input
                                        type="checkbox"
                                        className="mt-1"
                                        aria-label={`Select picture ${r.id} of ${r.record}`}
                                        checked={selected.includes(r.id)}
                                        onChange={(e) => setSelected(e.target.checked ? [...selected, r.id] : selected.filter((id) => id !== r.id))}
                                    />
                                    {r.url && (
                                        <img
                                            src={r.url}
                                            alt=""
                                            loading="lazy"
                                            referrerPolicy="no-referrer"
                                            className="bg-muted h-16 w-24 shrink-0 rounded-md object-cover"
                                        />
                                    )}
                                    <div className="flex min-w-0 flex-1 flex-col gap-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Link href={r.href} className="font-medium break-words underline underline-offset-4">
                                                {r.record}
                                            </Link>
                                            <Badge variant={r.shown ? 'default' : 'outline'}>{r.shown ? 'Shown' : 'Not shown'}</Badge>
                                            {!r.approved && <Badge variant="outline">Not ticked for the page</Badge>}
                                            {r.rights.restriction && <Badge variant="secondary">{restrictionText(r.rights.restriction)}</Badge>}
                                        </div>
                                        <span className="text-muted-foreground">
                                            {r.creator} · {r.license || 'no license written'}
                                            {r.rights.basis ? ` · ${RIGHTS_BASES[r.rights.basis] ?? r.rights.basis}` : ''}
                                        </span>
                                        <span>{clearedLine(r.rights)}</span>
                                        {r.rights.evidence && <span className="text-muted-foreground">Evidence: {r.rights.evidence}</span>}
                                        {r.rights.expires_on && <span className="text-muted-foreground">Permission ends {r.rights.expires_on}</span>}
                                    </div>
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
