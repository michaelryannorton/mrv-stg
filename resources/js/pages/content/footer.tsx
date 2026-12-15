import { ConfirmButton } from '@/components/confirm-button';
import { FormSection, SaveBar } from '@/components/layout/form-section';
import { PageBody, PageHeader } from '@/components/layout/page';
import { DangerZone, Row } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { send } from '@/editor/api';
import { useUnsavedWarning } from '@/hooks/use-unsaved-warning';
import AppLayout from '@/layouts/app-layout';
import { AddItems, MenuRows, type MadePage } from '@/menu/menu-editor';
import { builtInFooter, type FooterSettings, type LeafItem, type Menu } from '@/menu/model';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { useState } from 'react';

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

    useUnsavedWarning(dirty);

    const change = (next: FooterSettings) => {
        setFooter(next);
        setDirty(true);
        setMessage(null);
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

            return 'Visitors now see the footer built into the code.';
        });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Footer" />

            <PageBody>
                <PageHeader
                    title="Footer"
                    facts="The bottom of every public page: the line under the name, the social icons, the list of links, and the Subscribe area. Saving applies at once: there is no draft. The sign-up form itself (it posts to the organization’s Mailchimp list) and the line about the weather data’s source are part of the code and are not changed here."
                />
                <p className="text-muted-foreground text-sm">
                    {custom && saved
                        ? `Saved ${saved.at}${saved.by ? ` by ${saved.by}` : ''}.`
                        : 'No footer saved: visitors see the footer built into the code.'}
                </p>

                <FormSection title="Line under the name">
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
                </FormSection>

                <FormSection
                    title="Social icons"
                    description="An address starting with https:// shows that network’s icon, linking there. Leave it empty to leave the icon out. Until a footer is saved, the built-in footer shows all nine icons, linking nowhere."
                >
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
                </FormSection>

                <FormSection title="List of links">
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
                </FormSection>

                <FormSection title="Subscribe area">
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={footer.subscribe.show}
                            onCheckedChange={(on) => change({ ...footer, subscribe: { ...footer.subscribe, show: on === true } })}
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
                </FormSection>

                <SaveBar
                    note={<span role="status">{message && !message.error ? message.text : dirty ? 'You have changes that are not saved.' : ''}</span>}
                    problem={message?.error ? message.text : undefined}
                >
                    <a href={route('home')} className="text-sm underline underline-offset-4">
                        View the site
                    </a>
                    <Button onClick={save} disabled={busy || !dirty}>
                        Save the footer
                    </Button>
                </SaveBar>

                {custom && (
                    <DangerZone title="Start again">
                        <Row title="Go back to the built-in footer" description="The footer saved here is removed.">
                            <ConfirmButton
                                title="Go back to the built-in footer?"
                                description="The footer saved here is removed, and visitors see the footer built into the code."
                                confirmLabel="Use the built-in footer"
                                disabled={busy}
                                onConfirm={reset}
                            >
                                Use the built-in footer
                            </ConfirmButton>
                        </Row>
                    </DangerZone>
                )}
            </PageBody>
        </AppLayout>
    );
}
