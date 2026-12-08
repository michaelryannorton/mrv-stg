import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';
import { useRef, useState, type FormEvent } from 'react';

interface Picture {
    id: number;
    name: string;
    thumbnail: string;
    url: string;
    width: number;
    height: number;
    alt: string;
    caption: string;
    credit: string;
    license: string;
    source_url: string | null;
    missing: string[];
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Pictures', href: '/content/media' }];

const megabytes = (bytes: number) => `${Math.floor((bytes / 1024 / 1024) * 10) / 10} MB`;

function UploadForm({ maxBytes }: { maxBytes: number }) {
    const field = useRef<HTMLInputElement>(null);
    const [tooLarge, setTooLarge] = useState(false);
    const { data, setData, post, processing, errors, reset } = useForm<{ picture: File | null }>({ picture: null });

    function choose(file: File | null) {
        setTooLarge(file !== null && file.size > maxBytes);
        setData('picture', file);
    }

    function upload(e: FormEvent) {
        e.preventDefault();
        post(route('content.media.store'), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                if (field.current) field.current.value = '';
            },
        });
    }

    return (
        <form onSubmit={upload} className="flex flex-col gap-1">
            <div className="flex flex-wrap items-center gap-3">
                <input
                    ref={field}
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    aria-label="Picture to upload"
                    onChange={(e) => choose(e.target.files?.[0] ?? null)}
                    className="text-sm"
                />
                <Button type="submit" size="sm" disabled={processing || !data.picture || tooLarge}>
                    {processing ? 'Adding…' : 'Add picture'}
                </Button>
            </div>
            <p className="text-muted-foreground text-xs">
                JPEG, PNG or WebP, up to {megabytes(maxBytes)}. Smaller copies are made for the web; location and camera data are not kept, and the
                original file is not stored.
            </p>
            <InputError message={tooLarge ? `That file is larger than ${megabytes(maxBytes)}.` : errors.picture} />
        </form>
    );
}

function DetailsForm({ picture, licenses, onDone }: { picture: Picture; licenses: Record<string, string>; onDone: () => void }) {
    const [confirming, setConfirming] = useState(false);
    const form = useForm({
        alt: picture.alt,
        caption: picture.caption,
        credit: picture.credit,
        license: picture.license,
        source_url: picture.source_url ?? '',
    });
    const removal = useForm({});

    function save(e: FormEvent) {
        e.preventDefault();
        form.put(route('content.media.update', picture.id), { preserveScroll: true, onSuccess: onDone });
    }

    const text = [
        { key: 'alt', label: 'Description (alt text): what the picture shows' },
        { key: 'caption', label: 'Caption (optional)' },
        { key: 'credit', label: 'Credit: who made it' },
        { key: 'source_url', label: 'Source address (optional)' },
    ] as const;

    return (
        <form onSubmit={save} className="flex flex-col gap-2">
            {text.map((field) => (
                <label key={field.key} className="flex flex-col gap-1 text-sm">
                    {field.label}
                    <Input value={form.data[field.key]} onChange={(e) => form.setData(field.key, e.target.value)} />
                    <InputError message={form.errors[field.key]} />
                </label>
            ))}
            <label className="flex flex-col gap-1 text-sm">
                License
                <select
                    value={form.data.license}
                    onChange={(e) => form.setData('license', e.target.value)}
                    className="border-input bg-background h-9 rounded-md border px-3 text-sm"
                >
                    <option value="">Choose a license</option>
                    {Object.entries(licenses).map(([value, label]) => (
                        <option key={value} value={value}>
                            {label}
                        </option>
                    ))}
                </select>
                <InputError message={form.errors.license} />
            </label>
            <p className="text-muted-foreground text-xs">
                A page that already shows this picture takes up changes when it is next published. It can be deleted once no published page, scheduled
                publish or draft uses it; earlier versions that used it lose it.
            </p>
            <div className="flex flex-wrap items-center gap-2">
                <Button type="submit" size="sm" disabled={form.processing || !form.isDirty}>
                    Save details
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant={confirming ? 'destructive' : 'outline'}
                    className="ml-auto"
                    disabled={removal.processing}
                    onClick={() =>
                        confirming ? removal.delete(route('content.media.destroy', picture.id), { preserveScroll: true }) : setConfirming(true)
                    }
                >
                    {confirming ? 'Delete for good' : 'Delete'}
                </Button>
            </div>
            <InputError message={(removal.errors as Record<string, string>).delete} />
        </form>
    );
}

export default function MediaIndex({
    pictures,
    licenses,
    maxUploadBytes,
}: {
    pictures: Picture[];
    licenses: Record<string, string>;
    maxUploadBytes: number;
}) {
    const { flash } = usePage<SharedData>().props;
    const [editing, setEditing] = useState<number | null>(null);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pictures" />

            <div className="flex flex-col gap-4 p-4">
                <h1 className="text-xl font-semibold">Pictures</h1>
                <p className="text-muted-foreground max-w-prose text-sm">
                    Pictures for pages. Each needs a description, a credit and a license before a page using it can be published. A picture file can
                    be opened by anyone who has its address.
                </p>

                {flash?.success && (
                    <div className="rounded-md border border-green-600/30 bg-green-600/10 px-4 py-2 text-sm text-green-700 dark:text-green-400">
                        {flash.success}
                    </div>
                )}

                <UploadForm maxBytes={maxUploadBytes} />

                {pictures.length === 0 ? (
                    <p className="text-muted-foreground rounded-md border border-dashed p-8 text-center">No pictures yet.</p>
                ) : (
                    <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {pictures.map((picture) => (
                            <li
                                key={picture.id}
                                className="border-sidebar-border/70 dark:border-sidebar-border flex flex-col gap-2 rounded-md border p-3"
                            >
                                <img
                                    src={picture.thumbnail}
                                    alt={picture.alt}
                                    width={picture.width}
                                    height={picture.height}
                                    loading="lazy"
                                    className="bg-muted h-40 w-full rounded object-contain"
                                />
                                <span className="truncate text-sm font-medium" title={picture.name}>
                                    {picture.name}
                                </span>
                                <span className="text-muted-foreground text-xs">
                                    {picture.width} × {picture.height}
                                </span>
                                {picture.missing.length > 0 && (
                                    <Badge variant="outline" className="self-start whitespace-normal">
                                        Needs {picture.missing.join(', ')}
                                    </Badge>
                                )}
                                <Button
                                    size="sm"
                                    variant="outline"
                                    className="self-start"
                                    aria-expanded={editing === picture.id}
                                    onClick={() => setEditing(editing === picture.id ? null : picture.id)}
                                >
                                    {editing === picture.id ? 'Close' : 'Details'}
                                </Button>
                                {editing === picture.id && <DetailsForm picture={picture} licenses={licenses} onDone={() => setEditing(null)} />}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
