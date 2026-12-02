import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { send } from '@/editor/api';
import AppLayout from '@/layouts/app-layout';
import {
    add,
    allLeaves,
    builtInMenu,
    describe,
    moveTo,
    newId,
    placeOf,
    remove,
    shift,
    unusedBuiltIn,
    update,
    type LeafItem,
    type Menu,
    type MenuItem,
} from '@/menu/model';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { useEffect, useState } from 'react';

interface MadePage {
    id: number;
    name: string;
    address: string;
    live: boolean;
}

interface Saved {
    at: string;
    by: string | null;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Header menu', href: '/content/menu' }];

const selectClass = 'border-input bg-background h-9 rounded-md border px-3 text-sm';

export default function MenuScreen({
    menu: stored,
    saved: storedSaved,
    madePages,
}: {
    menu: Menu | null;
    saved: Saved | null;
    madePages: MadePage[];
}) {
    const [menu, setMenu] = useState<Menu>(stored ?? builtInMenu());
    const [saved, setSaved] = useState<Saved | null>(storedSaved);
    const [custom, setCustom] = useState(stored !== null);
    const [dirty, setDirty] = useState(false);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState<{ text: string; error: boolean } | null>(null);
    const [confirmingReset, setConfirmingReset] = useState(false);

    // The same guard the page editor has: leaving with unsaved changes asks first.
    useEffect(() => {
        if (!dirty) return;
        const warn = (event: BeforeUnloadEvent) => event.preventDefault();
        window.addEventListener('beforeunload', warn);

        return () => window.removeEventListener('beforeunload', warn);
    }, [dirty]);

    const change = (next: Menu) => {
        setMenu(next);
        setDirty(true);
        setMessage(null);
        setConfirmingReset(false);
    };

    const madeName = (id: number) => madePages.find((page) => page.id === id)?.name;
    const groups = menu.items.filter((item): item is Extract<MenuItem, { kind: 'group' }> => item.kind === 'group');

    const run = async (action: () => Promise<string>) => {
        setBusy(true);
        setMessage(null);
        try {
            setMessage({ text: await action(), error: false });
        } catch (error) {
            setMessage({ text: error instanceof Error ? error.message : 'That did not work.', error: true });
        } finally {
            setBusy(false);
        }
    };

    const save = () =>
        run(async () => {
            const answer = await send<{ menu: Menu; saved: Saved }>('PUT', route('content.menu.save'), menu);
            setMenu(answer.menu);
            setSaved(answer.saved);
            setCustom(true);
            setDirty(false);

            return 'Saved. Visitors see this header within a minute.';
        });

    const reset = () =>
        run(async () => {
            await send('DELETE', route('content.menu.reset'));
            setMenu(builtInMenu());
            setSaved(null);
            setCustom(false);
            setDirty(false);
            setConfirmingReset(false);

            return 'Visitors now see the header built into the code.';
        });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Header menu" />

            <div className="flex max-w-3xl flex-col gap-4 p-4">
                <h1 className="text-xl font-semibold">Header menu</h1>
                <p className="text-muted-foreground max-w-prose text-sm">
                    The links across the top of every public page. Change the labels, the order and the groups, hide an item, or add a page, a page
                    you made, or a link. Saving applies at once: there is no draft. The footer is not changed by this screen.
                </p>
                <p role="status" className="text-sm">
                    {custom && saved
                        ? `Saved ${saved.at}${saved.by ? ` by ${saved.by}` : ''}.`
                        : 'No menu saved: visitors see the header built into the code.'}
                    {dirty ? ' You have changes that are not saved.' : ''}
                </p>

                <ul className="border-sidebar-border/70 dark:border-sidebar-border rounded-md border" aria-label="Menu items">
                    {menu.items.map((item) => (
                        <li key={item.id} className="border-sidebar-border/70 dark:border-sidebar-border border-b p-3 last:border-b-0">
                            <Row item={item} menu={menu} groups={groups} madePages={madePages} madeName={madeName} onChange={change} />
                            {item.kind === 'group' && (
                                <ul className="mt-2 ml-6 border-l pl-3" aria-label={`Items in ${item.label}`}>
                                    {item.children.map((child) => (
                                        <li key={child.id} className="py-2">
                                            <Row
                                                item={child}
                                                menu={menu}
                                                groups={groups}
                                                madePages={madePages}
                                                madeName={madeName}
                                                onChange={change}
                                            />
                                        </li>
                                    ))}
                                    {item.children.length === 0 && (
                                        <li className="text-muted-foreground py-2 text-sm">Empty. A group with nothing in it is not shown.</li>
                                    )}
                                </ul>
                            )}
                        </li>
                    ))}
                </ul>

                <AddItems menu={menu} madePages={madePages} onChange={change} />

                <div className="flex flex-wrap items-center gap-2">
                    <Button onClick={save} disabled={busy || !dirty}>
                        Save the menu
                    </Button>
                    {custom && (
                        <Button variant="secondary" disabled={busy} onClick={() => (confirmingReset ? reset() : setConfirmingReset(true))}>
                            {confirmingReset ? 'Press again to use the built-in header' : 'Go back to the built-in header'}
                        </Button>
                    )}
                    <a href={route('home')} className="text-sm underline">
                        View the site
                    </a>
                </div>
                {message && (
                    <p role={message.error ? 'alert' : 'status'} className={message.error ? 'text-destructive text-sm' : 'text-sm'}>
                        {message.text}
                    </p>
                )}

                <Outline menu={menu} madePages={madePages} />
            </div>
        </AppLayout>
    );
}

function Row({
    item,
    menu,
    groups,
    madePages,
    madeName,
    onChange,
}: {
    item: MenuItem;
    menu: Menu;
    groups: Extract<MenuItem, { kind: 'group' }>[];
    madePages: MadePage[];
    madeName: (id: number) => string | undefined;
    onChange: (menu: Menu) => void;
}) {
    const place = placeOf(menu, item.id);
    const made = item.kind === 'made' ? madePages.find((page) => page.id === item.page) : undefined;
    const name = item.label || 'this item';

    return (
        <div className="flex flex-wrap items-end gap-x-3 gap-y-2">
            <div className="grid min-w-40 flex-1 gap-1">
                <Label htmlFor={`label-${item.id}`}>Label</Label>
                <Input
                    id={`label-${item.id}`}
                    value={item.label}
                    maxLength={40}
                    onChange={(event) => onChange(update(menu, item.id, { label: event.target.value }))}
                />
            </div>
            <div className="text-muted-foreground order-last grid basis-full gap-1 text-sm break-words">
                {describe(item, madeName)}
                {item.kind === 'link' && (
                    <>
                        <Label htmlFor={`url-${item.id}`} className="sr-only">
                            Address for {name}
                        </Label>
                        <Input
                            id={`url-${item.id}`}
                            value={item.url}
                            onChange={(event) => onChange(update(menu, item.id, { url: event.target.value }))}
                        />
                    </>
                )}
                {item.kind === 'made' && made && !made.live && <Badge variant="outline"> Not published, so not shown yet</Badge>}
                {item.kind === 'made' && !made && <Badge variant="outline"> The page is gone</Badge>}
            </div>
            <label className="flex items-center gap-2 pb-2 text-sm">
                <input
                    type="checkbox"
                    checked={!item.hidden}
                    onChange={(event) => onChange(update(menu, item.id, { hidden: !event.target.checked }))}
                />
                Show<span className="sr-only"> {name}</span>
            </label>
            <div className="flex gap-1 pb-0.5">
                <Button size="sm" variant="outline" aria-label={`Move ${name} up`} onClick={() => onChange(shift(menu, item.id, -1))}>
                    Up
                </Button>
                <Button size="sm" variant="outline" aria-label={`Move ${name} down`} onClick={() => onChange(shift(menu, item.id, 1))}>
                    Down
                </Button>
            </div>
            {item.kind !== 'group' && (
                <div className="grid gap-1">
                    <Label htmlFor={`move-${item.id}`} className="text-xs">
                        In
                    </Label>
                    <select
                        id={`move-${item.id}`}
                        className={selectClass}
                        value={place ?? ''}
                        aria-label={`Where ${name} sits`}
                        onChange={(event) => onChange(moveTo(menu, item.id, event.target.value === '' ? null : event.target.value))}
                    >
                        <option value="">Across the top</option>
                        {groups.map((group) => (
                            <option key={group.id} value={group.id}>
                                In {group.label || 'a group'}
                            </option>
                        ))}
                    </select>
                </div>
            )}
            <Button size="sm" variant="secondary" aria-label={`Remove ${name} from the menu`} onClick={() => onChange(remove(menu, item.id))}>
                Remove
            </Button>
        </div>
    );
}

function AddItems({ menu, madePages, onChange }: { menu: Menu; madePages: MadePage[]; onChange: (menu: Menu) => void }) {
    const [choice, setChoice] = useState('');
    const [group, setGroup] = useState('');
    const [linkLabel, setLinkLabel] = useState('');
    const [linkUrl, setLinkUrl] = useState('');

    const unused = unusedBuiltIn(menu);
    const usedMade = new Set(allLeaves(menu).flatMap((item) => (item.kind === 'made' ? [item.page] : [])));
    const freeMade = madePages.filter((page) => !usedMade.has(page.id));

    const addChoice = () => {
        if (choice.startsWith('page:')) {
            const id = choice.slice(5);
            const page = unused.find((p) => p.id === id);
            if (page) onChange(add(menu, { id: newId(menu, id), kind: 'page', page: id, label: page.label, hidden: false }));
        } else if (choice.startsWith('made:')) {
            const id = Number(choice.slice(5));
            const page = freeMade.find((p) => p.id === id);
            if (page) onChange(add(menu, { id: newId(menu, 'made'), kind: 'made', page: id, label: page.name, hidden: false }));
        }
        setChoice('');
    };

    return (
        <div className="border-sidebar-border/70 dark:border-sidebar-border flex flex-col gap-4 rounded-md border p-4">
            <h2 className="font-semibold">Add to the menu</h2>
            <div className="flex flex-wrap items-end gap-2">
                <div className="grid gap-1">
                    <Label htmlFor="add-page">A page</Label>
                    <select id="add-page" className={selectClass} value={choice} onChange={(event) => setChoice(event.target.value)}>
                        <option value="">Choose a page</option>
                        {unused.length > 0 && (
                            <optgroup label="Pages of the site">
                                {unused.map((page) => (
                                    <option key={page.id} value={`page:${page.id}`}>
                                        {page.label}
                                    </option>
                                ))}
                            </optgroup>
                        )}
                        {freeMade.length > 0 && (
                            <optgroup label="Pages you made">
                                {freeMade.map((page) => (
                                    <option key={page.id} value={`made:${page.id}`}>
                                        {page.name} ({page.address})
                                    </option>
                                ))}
                            </optgroup>
                        )}
                    </select>
                </div>
                <Button variant="secondary" disabled={choice === ''} onClick={addChoice}>
                    Add the page
                </Button>
            </div>

            <div className="flex flex-wrap items-end gap-2">
                <div className="grid gap-1">
                    <Label htmlFor="add-link-label">A link: label</Label>
                    <Input id="add-link-label" value={linkLabel} maxLength={40} onChange={(event) => setLinkLabel(event.target.value)} />
                </div>
                <div className="grid gap-1">
                    <Label htmlFor="add-link-url">Address (/page or https://…)</Label>
                    <Input id="add-link-url" value={linkUrl} onChange={(event) => setLinkUrl(event.target.value)} />
                </div>
                <Button
                    variant="secondary"
                    disabled={linkLabel.trim() === '' || linkUrl.trim() === ''}
                    onClick={() => {
                        onChange(add(menu, { id: newId(menu, 'link'), kind: 'link', url: linkUrl.trim(), label: linkLabel.trim(), hidden: false }));
                        setLinkLabel('');
                        setLinkUrl('');
                    }}
                >
                    Add the link
                </Button>
            </div>

            <div className="flex flex-wrap items-end gap-2">
                <div className="grid gap-1">
                    <Label htmlFor="add-group">A group (a dropdown): label</Label>
                    <Input id="add-group" value={group} maxLength={40} onChange={(event) => setGroup(event.target.value)} />
                </div>
                <Button
                    variant="secondary"
                    disabled={group.trim() === ''}
                    onClick={() => {
                        onChange(add(menu, { id: newId(menu, 'group'), kind: 'group', label: group.trim(), hidden: false, children: [] }));
                        setGroup('');
                    }}
                >
                    Add the group
                </Button>
            </div>
        </div>
    );
}

/** How the header will read, in order, as plain text. Items that are hidden or not published are marked. */
function Outline({ menu, madePages }: { menu: Menu; madePages: MadePage[] }) {
    const mark = (item: LeafItem | MenuItem) => {
        if (item.hidden) return ' (hidden)';
        if (item.kind === 'made' && !madePages.find((page) => page.id === item.page)?.live) return ' (not published, so not shown)';

        return '';
    };

    return (
        <section aria-labelledby="outline-heading" className="border-sidebar-border/70 dark:border-sidebar-border rounded-md border p-4">
            <h2 id="outline-heading" className="font-semibold">
                How the header will read
            </h2>
            <ol className="mt-2 list-decimal pl-6 text-sm">
                {menu.items.map((item) => (
                    <li key={item.id}>
                        {item.label}
                        {mark(item)}
                        {item.kind === 'group' && item.children.length > 0 && (
                            <ul className="list-disc pl-6">
                                {item.children.map((child) => (
                                    <li key={child.id}>
                                        {child.label}
                                        {mark(child)}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </li>
                ))}
            </ol>
        </section>
    );
}
