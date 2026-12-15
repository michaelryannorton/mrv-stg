import { SaveBar } from '@/components/layout/form-section';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { send } from '@/editor/api';
import { type LibraryPicture } from '@/editor/types';
import { useUnsavedWarning } from '@/hooks/use-unsaved-warning';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { useState } from 'react';

interface NoticeForm {
    show: boolean;
    tone: 'info' | 'warning';
    text: string;
    link: { label: string; url: string } | null;
    dismissible: boolean;
    /** Pacific date and time as typed ("2026-12-05T08:00"), or null. */
    from: string | null;
    until: string | null;
}

interface SettingsForm {
    name: string;
    description: string;
    share_image: number | null;
    notice: NoticeForm;
}

interface Saved {
    at: string;
    by: string | null;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Site settings', href: '/content/settings' }];

const selectClass = 'border-input bg-card h-9 rounded-md border px-3 text-sm';

const builtInSettings = (name: string): SettingsForm => ({
    name,
    description: '',
    share_image: null,
    notice: { show: false, tone: 'info', text: '', link: null, dismissible: true, from: null, until: null },
});

export default function SettingsScreen({
    settings: stored,
    saved: storedSaved,
    builtIn,
    pictures,
}: {
    settings: SettingsForm | null;
    saved: Saved | null;
    builtIn: { name: string; description: string };
    pictures: LibraryPicture[];
}) {
    const [settings, setSettings] = useState<SettingsForm>(stored ?? builtInSettings(builtIn.name));
    const [saved, setSaved] = useState<Saved | null>(storedSaved);
    const [custom, setCustom] = useState(stored !== null);
    const [dirty, setDirty] = useState(false);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState<{ text: string; error: boolean } | null>(null);
    const [confirmingReset, setConfirmingReset] = useState(false);

    useUnsavedWarning(dirty);

    const change = (next: SettingsForm) => {
        setSettings(next);
        setDirty(true);
        setMessage(null);
        setConfirmingReset(false);
    };
    const notice = settings.notice;
    const setNotice = (patch: Partial<NoticeForm>) => change({ ...settings, notice: { ...notice, ...patch } });
    const link = notice.link ?? { label: '', url: '' };
    const picture = pictures.find((candidate) => candidate.id === settings.share_image);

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
            const answer = await send<{ settings: SettingsForm; saved: Saved }>('PUT', route('content.settings.save'), settings);
            setSettings(answer.settings);
            setSaved(answer.saved);
            setCustom(true);
            setDirty(false);

            return 'Saved. Visitors see this within a minute.';
        });

    const reset = () =>
        run(async () => {
            await send('DELETE', route('content.settings.reset'));
            setSettings(builtInSettings(builtIn.name));
            setSaved(null);
            setCustom(false);
            setDirty(false);
            setConfirmingReset(false);

            return 'Visitors now see the built-in name and description, no share picture and no notice.';
        });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Site settings" />

            <PageBody>
                <PageHeader
                    title="Site settings"
                    facts="The site’s name, what search engines and link previews say about it, and a notice banner above the header. Saving applies at once: there is no draft."
                />
                <p role="status" className="text-sm">
                    {custom && saved
                        ? `Saved ${saved.at}${saved.by ? ` by ${saved.by}` : ''}.`
                        : 'No settings saved: visitors see the built-in name and description, no share picture and no notice.'}
                    {dirty ? ' You have changes that are not saved.' : ''}
                </p>

                <Panel title="Name and description">
                    <div className="grid gap-3">
                        <div className="grid max-w-md gap-1">
                            <Label htmlFor="site-name">Site name</Label>
                            <Input
                                id="site-name"
                                value={settings.name}
                                maxLength={60}
                                aria-describedby="site-name-help"
                                onChange={(event) => change({ ...settings, name: event.target.value })}
                            />
                            <p id="site-name-help" className="text-muted-foreground text-sm">
                                Used for the name in the header and footer (its last word is in the accent color), the end of page titles, the
                                copyright line and link previews. It does not change the text of pages.
                            </p>
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor="site-description">Description for search engines and link previews</Label>
                            <Textarea
                                id="site-description"
                                rows={3}
                                maxLength={300}
                                value={settings.description}
                                placeholder={builtIn.description}
                                aria-describedby="site-description-help"
                                onChange={(event) => change({ ...settings, description: event.target.value })}
                            />
                            <p id="site-description-help" className="text-muted-foreground text-sm">
                                Said for every page that has none of its own (pages made in the editor have their own). Empty: the built-in
                                description shown above in grey. Up to 300 characters.
                            </p>
                        </div>
                    </div>
                </Panel>

                <Panel title="Share picture">
                    <div className="grid gap-3">
                        <div className="grid max-w-md gap-1">
                            <Label htmlFor="share-image">Picture shown in link previews</Label>
                            <select
                                id="share-image"
                                className={selectClass}
                                value={settings.share_image ?? ''}
                                onChange={(event) =>
                                    change({ ...settings, share_image: event.target.value === '' ? null : Number(event.target.value) })
                                }
                            >
                                <option value="">None</option>
                                {pictures.map((candidate) => (
                                    <option key={candidate.id} value={candidate.id}>
                                        {candidate.alt || candidate.name}
                                        {candidate.missing.length > 0 ? ' (details missing)' : ''}
                                    </option>
                                ))}
                            </select>
                        </div>
                        {picture && (
                            <div className="grid gap-2">
                                <img src={picture.thumbnail} alt={picture.alt} className="max-w-xs rounded" />
                                {picture.missing.length > 0 && (
                                    <p role="alert" className="text-destructive text-sm">
                                        This picture needs {picture.missing.join(', ')} before it can be used. Add them at Pictures.
                                    </p>
                                )}
                                {picture.width < 1200 && (
                                    <p className="text-muted-foreground text-sm">
                                        This picture is {picture.width} pixels wide. Link previews look best from 1200 pixels (about 1200 by 630).
                                    </p>
                                )}
                            </div>
                        )}
                        <a href={route('content.media.index')} className="text-sm underline">
                            Add pictures or edit their details
                        </a>
                    </div>
                </Panel>

                <Panel title="Notice banner">
                    <div className="grid gap-3">
                        <label className="flex items-center gap-2 text-sm">
                            <input type="checkbox" checked={notice.show} onChange={(event) => setNotice({ show: event.target.checked })} />
                            Show the notice
                        </label>
                        <div className="grid gap-1">
                            <Label htmlFor="notice-text">Text</Label>
                            <Textarea
                                id="notice-text"
                                rows={2}
                                maxLength={300}
                                value={notice.text}
                                onChange={(event) => setNotice({ text: event.target.value })}
                            />
                        </div>
                        <div className="flex flex-wrap items-end gap-3">
                            <div className="grid gap-1">
                                <Label htmlFor="notice-link-label">Link label (optional)</Label>
                                <Input
                                    id="notice-link-label"
                                    value={link.label}
                                    maxLength={40}
                                    onChange={(event) => setNotice({ link: { ...link, label: event.target.value } })}
                                />
                            </div>
                            <div className="grid min-w-60 flex-1 gap-1">
                                <Label htmlFor="notice-link-url">Link address (/page or https://…)</Label>
                                <Input
                                    id="notice-link-url"
                                    value={link.url}
                                    onChange={(event) => setNotice({ link: { ...link, url: event.target.value } })}
                                />
                            </div>
                        </div>
                        <div className="flex flex-wrap items-end gap-3">
                            <div className="grid gap-1">
                                <Label htmlFor="notice-tone">Look</Label>
                                <select
                                    id="notice-tone"
                                    className={selectClass}
                                    value={notice.tone}
                                    onChange={(event) => setNotice({ tone: event.target.value as 'info' | 'warning' })}
                                >
                                    <option value="info">Information (blue)</option>
                                    <option value="warning">Warning (amber)</option>
                                </select>
                            </div>
                            <label className="flex items-center gap-2 pb-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={notice.dismissible}
                                    onChange={(event) => setNotice({ dismissible: event.target.checked })}
                                />
                                Visitors can dismiss it
                            </label>
                        </div>
                        <div className="flex flex-wrap items-end gap-3">
                            <div className="grid gap-1">
                                <Label htmlFor="notice-from">Starts (Pacific time, optional)</Label>
                                <Input
                                    id="notice-from"
                                    type="datetime-local"
                                    value={notice.from ?? ''}
                                    onChange={(event) => setNotice({ from: event.target.value || null })}
                                />
                            </div>
                            <div className="grid gap-1">
                                <Label htmlFor="notice-until">Ends (Pacific time, optional)</Label>
                                <Input
                                    id="notice-until"
                                    type="datetime-local"
                                    value={notice.until ?? ''}
                                    onChange={(event) => setNotice({ until: event.target.value || null })}
                                />
                            </div>
                        </div>
                        <p className="text-muted-foreground text-sm">
                            With no times, the notice shows while &quot;Show the notice&quot; is on. A dismissed notice stays dismissed for that
                            visitor until its text or link changes.
                        </p>
                        {notice.text.trim() !== '' && (
                            <div className="grid gap-1">
                                <p className="text-sm font-medium">How it will read</p>
                                <p
                                    className={`rounded px-3 py-2 text-center text-sm ${notice.tone === 'warning' ? 'bg-amber-100 text-stone-900' : 'bg-sky-900 text-white'}`}
                                >
                                    {notice.text}
                                    {link.label && link.url ? <span className="font-semibold underline"> {link.label}</span> : null}
                                </p>
                            </div>
                        )}
                    </div>
                </Panel>

                <SaveBar>
                    {message && (
                        <p role={message.error ? 'alert' : 'status'} className={message.error ? 'text-destructive w-full text-sm' : 'w-full text-sm'}>
                            {message.text}
                        </p>
                    )}
                    <a href={route('home')} className="mr-auto text-sm underline">
                        View the site
                    </a>
                    {custom && (
                        <Button variant="outline" disabled={busy} onClick={() => (confirmingReset ? reset() : setConfirmingReset(true))}>
                            {confirmingReset ? 'Press again to use the built-in settings' : 'Go back to the built-in settings'}
                        </Button>
                    )}
                    <Button onClick={save} disabled={busy || !dirty}>
                        Save the settings
                    </Button>
                </SaveBar>
            </PageBody>
        </AppLayout>
    );
}
