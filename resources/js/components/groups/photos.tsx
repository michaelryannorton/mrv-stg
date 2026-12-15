import { ConfirmDialog } from '@/components/confirm-dialog';
import { ReportDialog } from '@/components/groups/report-dialog';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useReturnFocus } from '@/hooks/use-return-focus';
import { t } from '@/lib/i18n';
import { Link, router, useForm } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

export interface Photo {
    uuid: string;
    small: string;
    large: string;
    width: number;
    height: number;
    caption: string | null;
    author: string | null;
    made: string;
    event: { uuid: string; title: string } | null;
    waiting: boolean;
    canRemove: boolean;
    canReport: boolean;
    onPublicPage: boolean;
    publicNote: string | null;
    canShowPublicly: boolean;
    canTakeOff: boolean;
}

/** Thumbnails that open the larger picture, each with who added it and what may be done with it. */
export function PhotoGrid({ group, photos, categories }: { group: string; photos: Photo[]; categories: Record<string, string> }) {
    const [reporting, setReporting] = useState<Photo | null>(null);
    const [removing, setRemoving] = useState<Photo | null>(null);
    const [showing, setShowing] = useState<Photo | null>(null);
    const who = (photo: Photo) => photo.author ?? t('topic.someone');

    return (
        <>
            <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                {photos.map((photo) => (
                    <li key={photo.uuid} className="flex min-w-0 flex-col gap-1">
                        <a href={photo.large} target="_blank" rel="noreferrer">
                            <img
                                src={photo.small}
                                alt={photo.caption ?? t('photo.by', { name: who(photo) })}
                                width={photo.width}
                                height={photo.height}
                                loading="lazy"
                                className="bg-muted aspect-square w-full rounded-md object-cover"
                            />
                        </a>
                        {photo.caption && <p className="text-sm break-words">{photo.caption}</p>}
                        <p className="text-muted-foreground text-xs">{[photo.author, photo.made].filter(Boolean).join(' · ')}</p>
                        {photo.event && (
                            <Link
                                href={route('groups.events.show', [group, photo.event.uuid])}
                                className="text-xs break-words underline underline-offset-4"
                            >
                                {photo.event.title}
                            </Link>
                        )}
                        {photo.waiting && (
                            <div>
                                <Badge variant="outline">{t('topic.waiting')}</Badge>
                            </div>
                        )}
                        {photo.onPublicPage && (
                            <div>
                                <Badge variant="secondary">{t('photo.onPublicPage')}</Badge>
                            </div>
                        )}
                        <div className="text-muted-foreground flex flex-wrap gap-x-3 gap-y-1 text-xs">
                            {photo.canShowPublicly && (
                                <button type="button" className="underline underline-offset-4" onClick={() => setShowing(photo)}>
                                    {t('photo.showPublicly')}
                                    <span className="sr-only"> {photo.caption ?? who(photo)}</span>
                                </button>
                            )}
                            {photo.canTakeOff && (
                                <button
                                    type="button"
                                    className="underline underline-offset-4"
                                    onClick={() =>
                                        router.delete(route('groups.photos.public.destroy', [group, photo.uuid]), { preserveScroll: true })
                                    }
                                >
                                    {t('photo.takeOff')}
                                    <span className="sr-only"> {photo.caption ?? who(photo)}</span>
                                </button>
                            )}
                            {photo.canReport && (
                                <button type="button" className="underline underline-offset-4" onClick={() => setReporting(photo)}>
                                    {t('group.report')}
                                    <span className="sr-only"> {photo.caption ?? who(photo)}</span>
                                </button>
                            )}
                            {photo.canRemove && (
                                <button type="button" className="underline underline-offset-4" onClick={() => setRemoving(photo)}>
                                    {t('topic.remove')}
                                    <span className="sr-only"> {photo.caption ?? who(photo)}</span>
                                </button>
                            )}
                        </div>
                    </li>
                ))}
            </ul>
            {reporting && (
                <ReportDialog
                    title={t('photo.report', { name: who(reporting) })}
                    action={route('groups.photos.report', [group, reporting.uuid])}
                    categories={categories}
                    hides
                    onClose={() => setReporting(null)}
                />
            )}
            {showing && <ShowPubliclyDialog group={group} photo={showing} onClose={() => setShowing(null)} />}
            <ConfirmDialog
                open={removing !== null}
                title={t('photo.removeTitle')}
                description={t('photo.removeWarning')}
                confirmLabel={t('topic.remove')}
                destructive
                onCancel={() => setRemoving(null)}
                onConfirm={() => {
                    if (removing) {
                        router.delete(route('groups.photos.destroy', [group, removing.uuid]), { preserveScroll: true });
                    }
                    setRemoving(null);
                }}
            />
        </>
    );
}

/** Confirms putting a photo where anyone can see it, with the words a visitor reads for it. */
function ShowPubliclyDialog({ group, photo, onClose }: { group: string; photo: Photo; onClose: () => void }) {
    const returnFocus = useReturnFocus();
    const form = useForm({ description: '' });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('groups.photos.public', [group, photo.uuid]), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(next) => !next && onClose()}>
            <DialogContent {...returnFocus}>
                <DialogHeader>
                    <DialogTitle>{t('photo.publicTitle')}</DialogTitle>
                    <DialogDescription>{t('photo.publicWarning')}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="flex flex-col gap-3">
                    <img src={photo.small} alt={photo.caption ?? ''} className="bg-muted max-h-48 self-start rounded-md object-contain" />
                    <div className="grid gap-2">
                        <Label htmlFor="photo-public-note">{t('photo.publicNote')}</Label>
                        <Input
                            id="photo-public-note"
                            maxLength={150}
                            value={form.data.description}
                            onChange={(e) => form.setData('description', e.target.value)}
                        />
                        <p className="text-muted-foreground text-xs">{t('photo.publicNoteHelp')}</p>
                        <InputError message={form.errors.description} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            {t('common.cancel')}
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {t('photo.showPublicly')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** A button that opens the form for one photo, for the group or for one event. */
export function AddPhoto({ group, maxBytes, event }: { group: string; maxBytes: number; event?: string }) {
    const [open, setOpen] = useState(false);
    const form = useForm<{ picture: File | null; caption: string; consent: boolean; public: boolean; event: string | null }>({
        picture: null,
        caption: '',
        consent: false,
        public: false,
        event: event ?? null,
    });

    const limit = Math.floor(maxBytes / 1048576);
    // Said before sending, because the server refuses it without saying why.
    const tooLarge = (form.data.picture?.size ?? 0) > maxBytes;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('groups.photos.store', group), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                form.reset();
                setOpen(false);
            },
        });
    };

    if (!open) {
        return (
            <div>
                <Button variant="outline" size="sm" onClick={() => setOpen(true)}>
                    {t('photo.add')}
                </Button>
            </div>
        );
    }

    return (
        <form onSubmit={submit} className="border-sidebar-border/70 flex flex-col gap-3 rounded-lg border p-4">
            <div className="grid gap-2">
                <Label htmlFor="photo-file">{t('photo.file')}</Label>
                <Input
                    id="photo-file"
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    required
                    onChange={(e) => form.setData('picture', e.target.files?.[0] ?? null)}
                />
                <p className="text-muted-foreground text-xs">{t('photo.limit', { size: limit })}</p>
                <InputError message={tooLarge ? t('upload.tooLarge', { size: limit }) : form.errors.picture} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="photo-caption">{t('photo.caption')}</Label>
                <Input id="photo-caption" maxLength={200} value={form.data.caption} onChange={(e) => form.setData('caption', e.target.value)} />
                <InputError message={form.errors.caption} />
            </div>
            <div className="flex items-start gap-2">
                <Checkbox id="photo-consent" checked={form.data.consent} onCheckedChange={(checked) => form.setData('consent', checked === true)} />
                <Label htmlFor="photo-consent" className="leading-snug">
                    {t('photo.consent')}
                </Label>
            </div>
            <InputError message={form.errors.consent} />
            <div className="flex items-start gap-2">
                <Checkbox id="photo-public" checked={form.data.public} onCheckedChange={(checked) => form.setData('public', checked === true)} />
                <Label htmlFor="photo-public" className="leading-snug">
                    {t('photo.publicConsent')}
                </Label>
            </div>
            <p className="text-muted-foreground text-xs">{event ? t('photo.whoSeesEvent') : t('photo.whoSees')}</p>
            <div className="flex gap-2">
                <Button type="submit" size="sm" disabled={form.processing || !form.data.consent || !form.data.picture || tooLarge}>
                    {form.processing ? t('photo.sending') : t('photo.send')}
                </Button>
                <Button type="button" variant="outline" size="sm" onClick={() => setOpen(false)}>
                    {t('common.cancel')}
                </Button>
            </div>
        </form>
    );
}
