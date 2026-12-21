import { ConfirmButton } from '@/components/confirm-button';
import { Flash } from '@/components/groups/flash';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/layout/page';
import { TabNav } from '@/components/layout/tab-nav';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AccountLayout from '@/layouts/account-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { useRef, type FormEvent, type ReactNode } from 'react';

export interface PictureRow {
    id: number;
    url: string;
    uploaded: boolean;
    link: string;
    credit: string;
    license: string;
    approved: boolean;
    in_review: boolean;
}

export const selectClass = 'border-input bg-card h-9 w-full min-w-0 rounded-md border px-3 text-sm';

const TABS = [
    ['Artworks', 'arts.artworks.index'],
    ['Artists', 'arts.artists.index'],
    ['Shows', 'arts.shows.index'],
    ['Waiting for review', 'arts.changes.index'],
    ['Permissions', 'arts.permissions'],
] as const;

/** The frame of an art dashboard page; `tabs` is left off the artist's own page. */
export function ArtsPage({
    title,
    crumbs,
    tabs = true,
    action,
    children,
}: {
    title: string;
    crumbs: BreadcrumbItem[];
    tabs?: boolean;
    action?: ReactNode;
    children: ReactNode;
}) {
    return (
        <AccountLayout breadcrumbs={crumbs}>
            <Head title={title} />
            <PageBody>
                <PageHeader title={title}>{action}</PageHeader>
                {tabs && (
                    <TabNav
                        label="Art sections"
                        tabs={TABS.map(([label, name]) => ({ label, href: route(name), current: route().current(name.replace(/\.index$/, '.*')) }))}
                    />
                )}
                <Flash />
                {children}
            </PageBody>
        </AccountLayout>
    );
}

export function Field({
    id,
    label,
    value,
    onChange,
    error,
    help,
    rows,
    ...input
}: {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    help?: string;
    rows?: number;
    required?: boolean;
    list?: string;
    type?: string;
    inputMode?: 'decimal' | 'numeric' | 'url';
}) {
    return (
        <div className="grid content-start gap-2">
            <Label htmlFor={id}>{label}</Label>
            {rows ? (
                <Textarea id={id} rows={rows} value={value} onChange={(e) => onChange(e.target.value)} />
            ) : (
                <Input id={id} value={value} onChange={(e) => onChange(e.target.value)} {...input} />
            )}
            {help && <p className="text-muted-foreground text-xs">{help}</p>}
            <InputError message={error} />
        </div>
    );
}

export function Tick({ id, label, checked, onChange }: { id: string; label: string; checked: boolean; onChange: (checked: boolean) => void }) {
    return (
        <div className="flex items-start gap-2">
            <Checkbox id={id} checked={checked} onCheckedChange={(value) => onChange(value === true)} />
            <Label htmlFor={id} className="leading-snug font-normal">
                {label}
            </Label>
        </div>
    );
}

export function Flags({ hidden, withheld }: { hidden: boolean; withheld: boolean }) {
    return (
        <>
            {hidden && <Badge variant="destructive">Hidden</Badge>}
            {withheld && <Badge variant="secondary">Withheld</Badge>}
        </>
    );
}

export function Thumbnail({ url }: { url: string }) {
    return <img src={url} alt="" loading="lazy" referrerPolicy="no-referrer" className="bg-muted h-24 w-32 shrink-0 rounded-md object-cover" />;
}

function PictureItem({ picture, main }: { picture: PictureRow; main: boolean }) {
    const form = useForm({ credit: picture.credit, link: picture.link, license: picture.license, approved: picture.approved });

    const save = (e: FormEvent) => {
        e.preventDefault();
        form.put(route('arts.pictures.update', picture.id), { preserveScroll: true });
    };

    return (
        <form onSubmit={save} className="bg-card flex flex-col gap-3 rounded-xl border p-4 sm:flex-row">
            <Thumbnail url={picture.url} />
            <div className="grid flex-1 gap-3">
                <p className="text-muted-foreground text-xs break-all">{picture.uploaded ? 'Uploaded here' : picture.url}</p>
                {picture.in_review && <Badge className="w-fit">Sent by the artist, not yet looked at</Badge>}
                {main && <Badge className="w-fit">Main picture</Badge>}
                <div className="grid gap-3 sm:grid-cols-3">
                    <Field
                        id={`credit-${picture.id}`}
                        label="Credit"
                        value={form.data.credit}
                        onChange={(v) => form.setData('credit', v)}
                        error={form.errors.credit}
                        required
                    />
                    <Field
                        id={`license-${picture.id}`}
                        label="License or permission"
                        value={form.data.license}
                        onChange={(v) => form.setData('license', v)}
                        error={form.errors.license}
                    />
                    <Field
                        id={`link-${picture.id}`}
                        label="Source page"
                        value={form.data.link}
                        onChange={(v) => form.setData('link', v)}
                        error={form.errors.link}
                    />
                </div>
                <Tick
                    id={`approved-${picture.id}`}
                    label="We have permission to publish this picture"
                    checked={form.data.approved}
                    onChange={(v) => form.setData('approved', v)}
                />
                <div className="flex flex-wrap gap-2">
                    <Button type="submit" size="sm" variant="outline" disabled={form.processing}>
                        Save picture
                    </Button>
                    {!main && !picture.in_review && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => router.post(route('arts.pictures.main', picture.id), {}, { preserveScroll: true })}
                        >
                            Use as main picture
                        </Button>
                    )}
                    <ConfirmButton
                        size="sm"
                        title="Remove this picture?"
                        description="It is taken off this page. A file uploaded here is deleted."
                        confirmLabel="Remove it"
                        onConfirm={() => router.delete(route('arts.pictures.destroy', picture.id), { preserveScroll: true })}
                    >
                        Remove
                    </ConfirmButton>
                </div>
            </div>
        </form>
    );
}

function AddPicture({ owner }: { owner: { artwork_id: number } | { artist_id: number } }) {
    const file = useRef<HTMLInputElement>(null);
    const form = useForm<{ picture: File | null; url: string; credit: string; link: string; license: string; approved: boolean }>({
        picture: null,
        url: '',
        credit: '',
        link: '',
        license: '',
        approved: false,
    });

    const add = (e: FormEvent) => {
        e.preventDefault();
        form.transform((data) => ({ ...data, ...owner }));
        form.post(route('arts.pictures.store'), {
            preserveScroll: true,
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
                Give the address of a picture on another site, or upload a file. An uploaded file can be opened by anyone who has its address, even
                while the site is private, so link rather than upload a picture you do not yet have permission for.
            </p>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field id="new-url" label="Picture address" value={form.data.url} onChange={(v) => form.setData('url', v)} error={form.errors.url} />
                <div className="grid content-start gap-2">
                    <Label htmlFor="new-file">or a file (JPEG, PNG or WebP)</Label>
                    <input
                        id="new-file"
                        ref={file}
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        className="text-sm"
                        onChange={(e) => form.setData('picture', e.target.files?.[0] ?? null)}
                    />
                    <InputError message={form.errors.picture} />
                </div>
                <Field
                    id="new-credit"
                    label="Credit"
                    value={form.data.credit}
                    onChange={(v) => form.setData('credit', v)}
                    error={form.errors.credit}
                    required
                />
                <Field
                    id="new-license"
                    label="License or permission"
                    value={form.data.license}
                    onChange={(v) => form.setData('license', v)}
                    error={form.errors.license}
                />
            </div>
            <Tick
                id="new-approved"
                label="We have permission to publish this picture"
                checked={form.data.approved}
                onChange={(v) => form.setData('approved', v)}
            />
            <Button type="submit" size="sm" className="w-fit" disabled={form.processing || (!form.data.url && !form.data.picture)}>
                Add picture
            </Button>
        </form>
    );
}

export function Pictures({ pictures, owner }: { pictures: PictureRow[]; owner: { artwork_id: number } | { artist_id: number } }) {
    // The pages use the first picture they are allowed to show.
    const main = pictures.find((picture) => !picture.in_review)?.id;

    return (
        <section className="flex flex-col gap-3">
            <h2 className="text-lg font-semibold">Pictures</h2>
            {pictures.map((picture) => (
                <PictureItem key={`${picture.id}-${picture.approved}-${picture.in_review}`} picture={picture} main={picture.id === main} />
            ))}
            <AddPicture owner={owner} />
        </section>
    );
}
