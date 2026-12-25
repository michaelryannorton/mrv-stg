import { Field, selectClass, Tick } from '@/components/arts/shared';
import InputError from '@/components/input-error';
import { NoAiConfirm } from '@/components/pictures/no-ai-confirm';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useForm } from '@inertiajs/react';
import { useRef, type FormEvent } from 'react';

export interface ManagerPicture {
    id: number;
    url: string;
    kind: string;
    caption: string;
    alt: string;
    status: string;
}

const KINDS: Record<string, string> = { market: 'The market', stalls: 'Stalls or produce', setting: 'The setting' };

/**
 * A market's manager sends photos of their market. A photo starts out waiting: an administrator checks it before it is shown, and sending
 * one never changes whether the market itself is on the page.
 */
export function ManagerPictures({ pictures, url, wording }: { pictures: ManagerPicture[]; url: string; wording: string }) {
    const file = useRef<HTMLInputElement>(null);
    const form = useForm<{ picture: File | null; kind: string; caption: string; alt: string; creator: string; confirm: boolean; no_ai: boolean }>({
        picture: null,
        kind: 'market',
        caption: '',
        alt: '',
        creator: '',
        confirm: false,
        no_ai: false,
    });

    const send = (e: FormEvent) => {
        e.preventDefault();
        form.post(url, {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                form.reset();
                if (file.current) file.current.value = '';
            },
        });
    };

    return (
        <section className="flex flex-col gap-3">
            <h2 className="text-lg font-semibold">Photos of the market</h2>
            <p className="text-muted-foreground text-sm">
                Send a photo of your market. An administrator checks each one before it is shown, and a market is shown to visitors only when it has a
                photo that has been checked.
            </p>
            {pictures.length > 0 && (
                <ul className="grid gap-3 sm:grid-cols-2">
                    {pictures.map((picture) => (
                        <li key={picture.id} className="bg-card flex gap-3 rounded-xl border p-3">
                            <img src={picture.url} alt={picture.alt} loading="lazy" className="bg-muted h-20 w-28 shrink-0 rounded-md object-cover" />
                            <div className="min-w-0 text-sm">
                                <p className="font-medium">{KINDS[picture.kind] ?? picture.kind}</p>
                                {picture.caption && <p className="text-muted-foreground">{picture.caption}</p>}
                                <p className="text-muted-foreground text-xs">{picture.status}</p>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            <form onSubmit={send} className="bg-muted grid gap-3 rounded-xl border border-dashed p-4">
                <h3 className="text-sm font-medium">Send a photo</h3>
                <div className="grid content-start gap-2">
                    <Label htmlFor="market-photo">Photo (JPEG, PNG or WebP)</Label>
                    <input
                        id="market-photo"
                        ref={file}
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        className="text-sm"
                        onChange={(e) => form.setData('picture', e.target.files?.[0] ?? null)}
                    />
                    <InputError message={form.errors.picture} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="market-photo-kind">What it shows</Label>
                    <select
                        id="market-photo-kind"
                        className={selectClass}
                        value={form.data.kind}
                        onChange={(e) => form.setData('kind', e.target.value)}
                    >
                        {Object.entries(KINDS).map(([key, label]) => (
                            <option key={key} value={key}>
                                {label}
                            </option>
                        ))}
                    </select>
                </div>
                <Field
                    id="market-photo-alt"
                    label="Describe the photo for people who cannot see it"
                    value={form.data.alt}
                    onChange={(v) => form.setData('alt', v)}
                    error={form.errors.alt}
                    required
                />
                <Field
                    id="market-photo-caption"
                    label="Caption (optional)"
                    value={form.data.caption}
                    onChange={(v) => form.setData('caption', v)}
                    error={form.errors.caption}
                />
                <Field
                    id="market-photo-creator"
                    label="Who took it"
                    value={form.data.creator}
                    onChange={(v) => form.setData('creator', v)}
                    error={form.errors.creator}
                    required
                />
                <Tick id="market-photo-confirm" label={wording} checked={form.data.confirm} onChange={(v) => form.setData('confirm', v)} />
                <InputError message={form.errors.confirm} />
                <NoAiConfirm id="market-photo-no-ai" checked={form.data.no_ai} onChange={(v) => form.setData('no_ai', v)} error={form.errors.no_ai} />
                <Button type="submit" size="sm" className="w-fit" disabled={form.processing || !form.data.picture}>
                    {form.processing ? 'Sending…' : 'Send photo'}
                </Button>
            </form>
        </section>
    );
}
