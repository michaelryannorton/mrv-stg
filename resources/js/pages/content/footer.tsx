import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { send } from '@/editor/api';
import AppLayout from '@/layouts/app-layout';
import { AddItems, MenuRows, type MadePage } from '@/menu/menu-editor';
import { builtInFooter, type FooterSettings, type LeafItem, type Menu } from '@/menu/model';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { useEffect, useState } from 'react';

interface Saved {
    at: string;
    by: string | null;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Footer', href: '/content/footer' }];

export default function FooterScreen({
    footer: stored,
    saved: storedSaved,
    networks,
    madePages,
}: {
    footer: FooterSettings | null;
    saved: Saved | null;
    networks: string[];
    madePages: MadePage[];
}) {
    const [footer, setFooter] = useState<FooterSettings>(stored ?? builtInFooter(networks));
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

    const change = (next: FooterSettings) => {
        setFooter(next);
        setDirty(true);
        setMessage(null);
        setConfirmingReset(false);
    };
    const links: Menu = { items: footer.explore.items };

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
            const answer = await send<{ footer: FooterSettings; saved: Saved }>('PUT', route('content.footer.save'), footer);
            setFooter(answer.footer);
            setSaved(answer.saved);
            setCustom(true);
            setDirty(false);

            return 'Saved. Visitors see this footer within a minute.';
        });

    const reset = () =>
        run(async () => {
            await send('DELETE', route('content.footer.reset'));
            setFooter(builtInFooter(networks));
            setSaved(null);
            setCustom(false);
            setDirty(false);
            setConfirmingReset(false);

            return 'Visitors now see the footer built into the code.';
        });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Footer" />

            <div className="flex max-w-3xl flex-col gap-5 p-4">
                <h1 className="text-xl font-semibold">Footer</h1>
                <p className="text-muted-foreground max-w-prose text-sm">
                    The bottom of every public page: the line under the name, the social icons, the list of links, and the Subscribe area. Saving
                    applies at once: there is no draft. The sign-up form itself (it posts to the organization&apos;s Mailchimp list) and the line
                    about the weather data&apos;s source are part of the code and are not changed here.
                </p>
                <p role="status" className="text-sm">
                    {custom && saved
                        ? `Saved ${saved.at}${saved.by ? ` by ${saved.by}` : ''}.`
                        : 'No footer saved: visitors see the footer built into the code.'}
                    {dirty ? ' You have changes that are not saved.' : ''}
                </p>

                <section className="grid gap-2" aria-labelledby="f-tagline">
                    <h2 id="f-tagline" className="font-semibold">
                        Line under the name
                    </h2>
                    <Label htmlFor="tagline" className="sr-only">
                        Line under the name
                    </Label>
                    <Textarea
                        id="tagline"
                        value={footer.tagline}
                        maxLength={200}
                        rows={2}
                        onChange={(event) => change({ ...footer, tagline: event.target.value })}
                    />
                </section>

                <section className="grid gap-2" aria-labelledby="f-social">
                    <h2 id="f-social" className="font-semibold">
                        Social icons
                    </h2>
                    <p className="text-muted-foreground text-sm">
                        An address starting with https:// shows that network&apos;s icon, linking there. Leave it empty to leave the icon out. Until a
                        footer is saved, the built-in footer shows all nine icons, linking nowhere.
                    </p>
                    {footer.social.map((one) => (
                        <div key={one.name} className="flex flex-wrap items-center gap-2">
                            <Label htmlFor={`social-${one.name}`} className="w-28">
                                {one.name}
                            </Label>
                            <Input
                                id={`social-${one.name}`}
                                className="max-w-md flex-1"
                                value={one.url}
                                placeholder="https://"
                                onChange={(event) =>
                                    change({
                                        ...footer,
                                        social: footer.social.map((s) => (s.name === one.name ? { ...s, url: event.target.value } : s)),
                                    })
                                }
                            />
                        </div>
                    ))}
                </section>

                <section className="grid gap-3" aria-labelledby="f-links">
                    <h2 id="f-links" className="font-semibold">
                        List of links
                    </h2>
                    <div className="grid max-w-xs gap-1">
                        <Label htmlFor="explore-heading">Heading</Label>
                        <Input
                            id="explore-heading"
                            value={footer.explore.heading}
                            maxLength={40}
                            onChange={(event) => change({ ...footer, explore: { ...footer.explore, heading: event.target.value } })}
                        />
                    </div>
                    <MenuRows
                        menu={links}
                        madePages={madePages}
                        label="Footer links"
                        onChange={(menu) => change({ ...footer, explore: { ...footer.explore, items: menu.items as LeafItem[] } })}
                    />
                    <AddItems
                        menu={links}
                        madePages={madePages}
                        allowGroups={false}
                        onChange={(menu) => change({ ...footer, explore: { ...footer.explore, items: menu.items as LeafItem[] } })}
                    />
                </section>

                <section className="grid gap-2" aria-labelledby="f-subscribe">
                    <h2 id="f-subscribe" className="font-semibold">
                        Subscribe area
                    </h2>
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={footer.subscribe.show}
                            onChange={(event) => change({ ...footer, subscribe: { ...footer.subscribe, show: event.target.checked } })}
                        />
                        Show the Subscribe area
                    </label>
                    <div className="grid max-w-xs gap-1">
                        <Label htmlFor="subscribe-heading">Heading</Label>
                        <Input
                            id="subscribe-heading"
                            value={footer.subscribe.heading}
                            maxLength={40}
                            onChange={(event) => change({ ...footer, subscribe: { ...footer.subscribe, heading: event.target.value } })}
                        />
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="subscribe-text">Line under the heading</Label>
                        <Textarea
                            id="subscribe-text"
                            value={footer.subscribe.text}
                            maxLength={200}
                            rows={2}
                            onChange={(event) => change({ ...footer, subscribe: { ...footer.subscribe, text: event.target.value } })}
                        />
                    </div>
                </section>

                <div className="flex flex-wrap items-center gap-2">
                    <Button onClick={save} disabled={busy || !dirty}>
                        Save the footer
                    </Button>
                    {custom && (
                        <Button variant="secondary" disabled={busy} onClick={() => (confirmingReset ? reset() : setConfirmingReset(true))}>
                            {confirmingReset ? 'Press again to use the built-in footer' : 'Go back to the built-in footer'}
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
            </div>
        </AppLayout>
    );
}
