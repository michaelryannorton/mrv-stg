import { Field, selectClass, Tick } from '@/components/arts/shared';
import { ConfirmButton } from '@/components/confirm-button';
import InputError from '@/components/input-error';
import { NoAiConfirm } from '@/components/pictures/no-ai-confirm';
import { RightsFields } from '@/components/pictures/rights-fields';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { PICTURE_KINDS, type PictureRow } from '@/lib/museums-admin';
import { BLANK_RIGHTS, rightsValues } from '@/lib/pictures';
import { router, useForm } from '@inertiajs/react';
import { useRef, type FormEvent } from 'react';

/** The routes and wording of one collection's pictures; the museum's own are the default. */
export interface PictureSetup {
    kinds: Record<string, string>;
    defaultKind: string;
    store: (ownerId: number) => string;
    update: (pictureId: number) => string;
    main: (pictureId: number) => string;
    move: (pictureId: number) => string;
    destroy: (pictureId: number) => string;
    /** What the picture is removed from, in the removal question ("this museum's page"). */
    page: string;
    /** The sentence under the heading. */
    intro: string;
}

export const MUSEUM_PICTURES: PictureSetup = {
    kinds: { ...PICTURE_KINDS },
    defaultKind: 'venue',
    store: (id) => route('museums.manage.pictures.store', id),
    update: (id) => route('museums.manage.pictures.update', id),
    main: (id) => route('museums.manage.pictures.main', id),
    move: (id) => route('museums.manage.pictures.move', id),
    destroy: (id) => route('museums.manage.pictures.destroy', id),
    page: "this museum's page",
    intro: 'The museum’s page shows up to six, the card picture first. Only a picture of the museum, a site it shares or its inside can be the card picture; the card shows a blank placeholder when there is none.',
};

function PictureItem({ picture, first, last, setup }: { picture: PictureRow; first: boolean; last: boolean; setup: PictureSetup }) {
    const form = useForm({
        kind: picture.kind,
        caption: picture.caption,
        alt: picture.alt,
        creator: picture.creator,
        provider: picture.provider,
        license: picture.license,
        license_url: picture.license_url,
        source_url: picture.source_url,
        approved: picture.approved,
        ...rightsValues(picture.rights),
    });
    const id = (name: string) => `${name}-${picture.id}`;
    const save = (e: FormEvent) => {
        e.preventDefault();
        form.put(setup.update(picture.id), { preserveScroll: true });
    };

    return (
        <form onSubmit={save} className="bg-card flex flex-col gap-3 rounded-xl border p-4 sm:flex-row">
            <img src={picture.url} alt="" loading="lazy" className="bg-muted h-24 w-32 shrink-0 rounded-md object-cover" />
            <div className="grid min-w-0 flex-1 gap-3">
                <div className="flex flex-wrap gap-2">
                    {picture.is_main && <Badge>Card picture</Badge>}
                    {!picture.rights.shown && (
                        <Badge variant="outline">Not shown to visitors until it is ticked for the page and its rights are cleared</Badge>
                    )}
                </div>
                <div className="grid gap-2">
                    <Label htmlFor={id('kind')}>What it shows</Label>
                    <select
                        id={id('kind')}
                        className={selectClass}
                        value={form.data.kind}
                        onChange={(e) => form.setData('kind', e.target.value as typeof picture.kind)}
                    >
                        {Object.entries(setup.kinds).map(([key, label]) => (
                            <option key={key} value={key}>
                                {label}
                            </option>
                        ))}
                    </select>
                    <InputError message={form.errors.kind} />
                </div>
                <Field
                    id={id('caption')}
                    label="Caption"
                    value={form.data.caption}
                    onChange={(v) => form.setData('caption', v)}
                    error={form.errors.caption}
                />
                <Field
                    id={id('alt')}
                    label="Description for people who cannot see it (alt text)"
                    value={form.data.alt}
                    onChange={(v) => form.setData('alt', v)}
                    error={form.errors.alt}
                    required
                />
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field
                        id={id('creator')}
                        label="Made by"
                        value={form.data.creator}
                        onChange={(v) => form.setData('creator', v)}
                        error={form.errors.creator}
                        required
                    />
                    <Field
                        id={id('provider')}
                        label="Where it is from"
                        value={form.data.provider}
                        onChange={(v) => form.setData('provider', v)}
                        error={form.errors.provider}
                    />
                    <Field
                        id={id('license')}
                        label="License"
                        value={form.data.license}
                        onChange={(v) => form.setData('license', v)}
                        error={form.errors.license}
                        required
                    />
                    <Field
                        id={id('license_url')}
                        label="License web address"
                        value={form.data.license_url}
                        onChange={(v) => form.setData('license_url', v)}
                        error={form.errors.license_url}
                    />
                </div>
                <Field
                    id={id('source_url')}
                    label="Web page the picture came from"
                    value={form.data.source_url}
                    onChange={(v) => form.setData('source_url', v)}
                    error={form.errors.source_url}
                />
                <RightsFields
                    id={id('rights')}
                    values={form.data}
                    errors={form.errors}
                    info={picture.rights}
                    onChange={(key, value) => form.setData(key, value as never)}
                />
                <Tick
                    id={id('approved')}
                    label="Use it on the page (visitors see it only when its rights are cleared)"
                    checked={form.data.approved}
                    onChange={(v) => form.setData('approved', v)}
                />
                <div className="flex flex-wrap gap-2">
                    <Button type="submit" size="sm" variant="outline" disabled={form.processing}>
                        Save picture
                    </Button>
                    {!picture.is_main && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => router.post(setup.main(picture.id), {}, { preserveScroll: true })}
                        >
                            Use as the card picture
                        </Button>
                    )}
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        disabled={first}
                        onClick={() => router.post(setup.move(picture.id), { direction: 'up' }, { preserveScroll: true })}
                    >
                        Move earlier
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        disabled={last}
                        onClick={() => router.post(setup.move(picture.id), { direction: 'down' }, { preserveScroll: true })}
                    >
                        Move later
                    </Button>
                    <ConfirmButton
                        size="sm"
                        title="Remove this picture?"
                        description={`It is taken off ${setup.page} and its file is deleted.`}
                        confirmLabel="Remove it"
                        onConfirm={() => router.delete(setup.destroy(picture.id), { preserveScroll: true })}
                    >
                        Remove
                    </ConfirmButton>
                </div>
            </div>
        </form>
    );
}

function AddPicture({ ownerId, setup }: { ownerId: number; setup: PictureSetup }) {
    const file = useRef<HTMLInputElement>(null);
    const form = useForm<{
        picture: File | null;
        kind: string;
        caption: string;
        alt: string;
        creator: string;
        provider: string;
        license: string;
        license_url: string;
        source_url: string;
        approved: boolean;
        rights_status: string;
        rights_basis: string;
        rights_evidence: string;
        rights_expires_on: string;
        rights_confirm: boolean;
        no_ai: boolean;
    }>({
        picture: null,
        kind: setup.defaultKind,
        caption: '',
        alt: '',
        creator: '',
        provider: '',
        license: '',
        license_url: '',
        source_url: '',
        approved: false,
        no_ai: false,
        ...BLANK_RIGHTS,
    });

    const add = (e: FormEvent) => {
        e.preventDefault();
        form.post(setup.store(ownerId), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                form.reset();
                if (file.current) file.current.value = '';
            },
        });
    };

    return (
        <form onSubmit={add} className="bg-muted grid gap-3 rounded-xl border border-dashed p-4">
            <h3 className="text-sm font-medium">Add a picture</h3>
            <p className="text-muted-foreground text-xs">
                Upload a JPEG, PNG or WebP. It is redrawn at set sizes and its camera details are dropped. Say who made it and under what license: a
                picture is published with that credit. Anyone who has an uploaded file&rsquo;s address can open it, even while the site is private.
            </p>
            <div className="grid content-start gap-2">
                <Label htmlFor="new-picture">File</Label>
                <input
                    id="new-picture"
                    ref={file}
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    className="min-h-8 text-sm"
                    onChange={(e) => form.setData('picture', e.target.files?.[0] ?? null)}
                />
                <InputError message={form.errors.picture} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="new-kind">What it shows</Label>
                <select id="new-kind" className={selectClass} value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value)}>
                    {Object.entries(setup.kinds).map(([key, label]) => (
                        <option key={key} value={key}>
                            {label}
                        </option>
                    ))}
                </select>
            </div>
            <Field
                id="new-caption"
                label="Caption"
                value={form.data.caption}
                onChange={(v) => form.setData('caption', v)}
                error={form.errors.caption}
            />
            <Field
                id="new-alt"
                label="Description for people who cannot see it (alt text)"
                value={form.data.alt}
                onChange={(v) => form.setData('alt', v)}
                error={form.errors.alt}
                required
            />
            <div className="grid gap-3 sm:grid-cols-2">
                <Field
                    id="new-creator"
                    label="Made by"
                    value={form.data.creator}
                    onChange={(v) => form.setData('creator', v)}
                    error={form.errors.creator}
                    required
                />
                <Field
                    id="new-provider"
                    label="Where it is from"
                    value={form.data.provider}
                    onChange={(v) => form.setData('provider', v)}
                    error={form.errors.provider}
                />
                <Field
                    id="new-license"
                    label="License"
                    value={form.data.license}
                    onChange={(v) => form.setData('license', v)}
                    error={form.errors.license}
                    required
                />
                <Field
                    id="new-license_url"
                    label="License web address"
                    value={form.data.license_url}
                    onChange={(v) => form.setData('license_url', v)}
                    error={form.errors.license_url}
                />
            </div>
            <Field
                id="new-source_url"
                label="Web page the picture came from"
                value={form.data.source_url}
                onChange={(v) => form.setData('source_url', v)}
                error={form.errors.source_url}
            />
            <RightsFields id="new-rights" values={form.data} errors={form.errors} onChange={(key, value) => form.setData(key, value as never)} />
            <NoAiConfirm id="new-no-ai" checked={form.data.no_ai} onChange={(v) => form.setData('no_ai', v)} error={form.errors.no_ai} />
            <Tick
                id="new-approved"
                label="Use it on the page (visitors see it only when its rights are cleared)"
                checked={form.data.approved}
                onChange={(v) => form.setData('approved', v)}
            />
            <Button type="submit" size="sm" className="w-fit" disabled={form.processing || !form.data.picture}>
                Add picture
            </Button>
        </form>
    );
}

export default function PictureEditor({
    pictures,
    museumId,
    ownerId = museumId,
    setup = MUSEUM_PICTURES,
}: {
    pictures: PictureRow[];
    museumId?: number;
    ownerId?: number;
    setup?: PictureSetup;
}) {
    return (
        <section className="flex flex-col gap-3">
            <h2 className="text-lg font-semibold">Pictures</h2>
            <p className="text-muted-foreground text-sm">{setup.intro}</p>
            {pictures.map((picture, i) => (
                <PictureItem
                    key={`${picture.id}-${picture.approved}-${picture.is_main}-${picture.kind}`}
                    picture={picture}
                    first={i === 0}
                    last={i === pictures.length - 1}
                    setup={setup}
                />
            ))}
            <AddPicture ownerId={ownerId ?? 0} setup={setup} />
        </section>
    );
}
