import { MyShows, type MyShow } from '@/components/arts/my-shows';
import { ArtsPage, Field, selectClass, Thumbnail, Tick, type PictureRow } from '@/components/arts/shared';
import { ConfirmButton } from '@/components/confirm-button';
import InputError from '@/components/input-error';
import { FormSection, SaveBar } from '@/components/layout/form-section';
import { Panel } from '@/components/layout/panel';
import { NoAiConfirm } from '@/components/pictures/no-ai-confirm';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { router, useForm } from '@inertiajs/react';
import { useRef, type FormEvent } from 'react';

type Values = { name: string; role: string; based_in: string; website: string; links: string; bio: string };

interface Props {
    artist: { code: string; hidden: boolean };
    values: Values;
    waiting: boolean;
    declined: string | null;
    works: { id: number; code: string; title: string; town: string }[];
    pictures: (PictureRow & { of: string })[];
    shows: MyShow[];
}

function AddPhoto({ works }: { works: Props['works'] }) {
    const file = useRef<HTMLInputElement>(null);
    const form = useForm<{ picture: File | null; artwork_id: string; credit: string; mine: boolean; no_ai: boolean }>({
        picture: null,
        artwork_id: '',
        credit: '',
        mine: false,
        no_ai: false,
    });

    const send = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('artist-page.pictures.store'), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                if (file.current) file.current.value = '';
            },
        });
    };

    return (
        <form onSubmit={send} className="bg-muted grid gap-3 rounded-lg p-4">
            <h3 className="text-sm font-medium">Send a photo</h3>
            <input
                ref={file}
                type="file"
                accept="image/jpeg,image/png,image/webp"
                aria-label="Photo"
                className="text-sm"
                onChange={(e) => form.setData('picture', e.target.files?.[0] ?? null)}
            />
            <InputError message={form.errors.picture} />
            <div className="grid gap-3 sm:grid-cols-2">
                <div className="grid content-start gap-2">
                    <Label htmlFor="photo-of">What it shows</Label>
                    <select
                        id="photo-of"
                        className={selectClass}
                        value={form.data.artwork_id}
                        onChange={(e) => form.setData('artwork_id', e.target.value)}
                    >
                        <option value="">Me, or other work of mine</option>
                        {works.map((work) => (
                            <option key={work.id} value={work.id}>
                                {work.title} ({work.town})
                            </option>
                        ))}
                    </select>
                    <InputError message={form.errors.artwork_id} />
                </div>
                <Field
                    id="photo-credit"
                    label="Who took it"
                    value={form.data.credit}
                    onChange={(v) => form.setData('credit', v)}
                    error={form.errors.credit}
                    required
                />
            </div>
            <Tick
                id="photo-mine"
                label="I took this photo or have permission to share it, and Mojave River Valley may publish it"
                checked={form.data.mine}
                onChange={(v) => form.setData('mine', v)}
            />
            <InputError message={form.errors.mine} />
            <NoAiConfirm id="photo-no-ai" checked={form.data.no_ai} onChange={(v) => form.setData('no_ai', v)} error={form.errors.no_ai} />
            <Button type="submit" size="sm" className="w-fit" disabled={form.processing || !form.data.picture}>
                {form.processing ? 'Sending…' : 'Send photo'}
            </Button>
        </form>
    );
}

export default function MyArtistPage({ artist, values, waiting, declined, works, pictures, shows }: Props) {
    const { data, setData, put, processing, errors } = useForm<Values>(values);
    const text = (key: keyof Values) => ({ id: key, value: data[key], onChange: (v: string) => setData(key, v), error: errors[key] });

    const send = (e: FormEvent) => {
        e.preventDefault();
        put(route('artist-page.update'), { preserveScroll: true });
    };

    return (
        <ArtsPage
            title="My artist page"
            crumbs={[{ title: 'My artist page', href: '/my-artist-page' }]}
            tabs={false}
            action={
                artist.hidden ? undefined : (
                    <Button size="sm" variant="outline" asChild>
                        <a href={route('artists.show', artist.code)} target="_blank" rel="noopener">
                            View my public page
                        </a>
                    </Button>
                )
            }
        >
            <p className="text-muted-foreground text-sm">
                What you send here shows on your page once someone on our side has approved it. We email you when we have looked.
            </p>
            {waiting && <Badge className="w-fit">Changes waiting for approval</Badge>}
            {declined !== null && (
                <div role="alert" className="border-warning/40 bg-warning/10 rounded-md border px-4 py-2 text-sm">
                    Your last changes were not published.{declined ? ` Note: ${declined}` : ''}
                </div>
            )}

            <form onSubmit={send} className="flex flex-col gap-6">
                <FormSection title="About you">
                    <Field label="Name" {...text('name')} required />
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Kind of artist" {...text('role')} />
                        <Field label="Based in" {...text('based_in')} />
                    </div>
                    <Field label="About you and your work" rows={8} {...text('bio')} />
                    <Field label="Your website" inputMode="url" {...text('website')} />
                    <Field label="Other links" rows={3} help="One to a line: Instagram | https://…" {...text('links')} />
                </FormSection>
                <SaveBar problem={Object.keys(errors).length > 0 ? 'Not sent. Check the boxes marked above.' : undefined}>
                    <Button type="submit" disabled={processing}>
                        Send for approval
                    </Button>
                </SaveBar>
            </form>

            <Panel title="Photos">
                <div className="flex flex-col gap-4">
                    {pictures.length > 0 && (
                        <ul className="divide-border divide-y">
                            {pictures.map((picture) => (
                                <li key={picture.id} className="flex gap-3 py-3 first:pt-0 last:pb-0">
                                    <Thumbnail url={picture.url} />
                                    <div className="flex min-w-0 flex-col items-start gap-2 text-sm">
                                        <p className="break-words">
                                            {picture.of} · {picture.credit}
                                        </p>
                                        <Badge variant={picture.in_review ? 'default' : 'secondary'}>
                                            {picture.in_review ? 'Waiting for approval' : picture.approved ? 'Published' : 'Not published'}
                                        </Badge>
                                        <ConfirmButton
                                            size="sm"
                                            title="Remove this photo?"
                                            description="It is taken off your page and deleted."
                                            confirmLabel="Remove it"
                                            onConfirm={() =>
                                                router.delete(route('artist-page.pictures.destroy', picture.id), { preserveScroll: true })
                                            }
                                        >
                                            Remove
                                        </ConfirmButton>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                    <AddPhoto works={works} />
                </div>
            </Panel>

            <MyShows shows={shows} />
        </ArtsPage>
    );
}
