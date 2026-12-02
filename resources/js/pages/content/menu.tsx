import { Button } from '@/components/ui/button';
import { send } from '@/editor/api';
import AppLayout from '@/layouts/app-layout';
import { AddItems, MenuRows, type MadePage } from '@/menu/menu-editor';
import { builtInMenu, type LeafItem, type Menu, type MenuItem } from '@/menu/model';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { useEffect, useState } from 'react';

interface Saved {
    at: string;
    by: string | null;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Header menu', href: '/content/menu' }];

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

                <MenuRows menu={menu} madePages={madePages} onChange={change} label="Menu items" />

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
