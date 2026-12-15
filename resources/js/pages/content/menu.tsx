import { ConfirmButton } from '@/components/confirm-button';
import { SaveBar } from '@/components/layout/form-section';
import { PageBody, PageHeader } from '@/components/layout/page';
import { DangerZone, Panel, Row } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import { send } from '@/editor/api';
import { useUnsavedWarning } from '@/hooks/use-unsaved-warning';
import AppLayout from '@/layouts/app-layout';
import { AddItems, MenuRows, type MadePage } from '@/menu/menu-editor';
import { builtInMenu, type LeafItem, type Menu, type MenuItem } from '@/menu/model';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { useState } from 'react';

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

    useUnsavedWarning(dirty);

    const change = (next: Menu) => {
        setMenu(next);
        setDirty(true);
        setMessage(null);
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

            return 'Visitors now see the header built into the code.';
        });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Header menu" />

            <PageBody>
                <PageHeader
                    title="Header menu"
                    facts="The links across the top of every public page. Change the labels, the order and the groups, hide an item, or add a page, a page you made, or a link. Saving applies at once: there is no draft. The footer is not changed by this screen."
                />
                <p className="text-muted-foreground text-sm">
                    {custom && saved
                        ? `Saved ${saved.at}${saved.by ? ` by ${saved.by}` : ''}.`
                        : 'No menu saved: visitors see the header built into the code.'}
                </p>

                <Panel title="Menu items">
                    <div className="flex flex-col gap-4">
                        <MenuRows menu={menu} madePages={madePages} onChange={change} label="Menu items" />
                        <AddItems menu={menu} madePages={madePages} onChange={change} />
                    </div>
                </Panel>

                <Outline menu={menu} madePages={madePages} />

                <SaveBar
                    note={<span role="status">{message && !message.error ? message.text : dirty ? 'You have changes that are not saved.' : ''}</span>}
                    problem={message?.error ? message.text : undefined}
                >
                    <a href={route('home')} className="text-sm underline underline-offset-4">
                        View the site
                    </a>
                    <Button onClick={save} disabled={busy || !dirty}>
                        Save the menu
                    </Button>
                </SaveBar>

                {custom && (
                    <DangerZone title="Start again">
                        <Row title="Go back to the built-in header" description="The menu saved here is removed.">
                            <ConfirmButton
                                title="Go back to the built-in header?"
                                description="The menu saved here is removed, and visitors see the header built into the code."
                                confirmLabel="Use the built-in header"
                                disabled={busy}
                                onConfirm={reset}
                            >
                                Use the built-in header
                            </ConfirmButton>
                        </Row>
                    </DangerZone>
                )}
            </PageBody>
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
        <Panel title="How the header will read">
            <ol className="list-decimal pl-6 text-sm">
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
        </Panel>
    );
}
