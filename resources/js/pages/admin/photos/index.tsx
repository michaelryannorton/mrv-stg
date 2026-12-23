import { ConfirmDialog } from '@/components/confirm-dialog';
import { Flash } from '@/components/groups/flash';
import { PageBody, PageHeader } from '@/components/layout/page';
import { EmptyState } from '@/components/layout/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface Photo {
    uuid: string;
    picture: string;
    group: string | null;
    author: string | null;
    caption: string | null;
    removed: string;
    removedBy: string | null;
    underReview: boolean;
}

interface Props {
    photos: Photo[];
    groups: { id: number; name: string }[];
    filters: { group: number | null; days: number | null };
    total: number;
    paging: { prev: string | null; next: string | null; from: number; to: number };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Removed photos', href: '/admin/photos' }];

const AGES = [
    { value: '', label: 'Any time ago' },
    { value: '30', label: 'More than 30 days ago' },
    { value: '90', label: 'More than 90 days ago' },
    { value: '180', label: 'More than 180 days ago' },
    { value: '365', label: 'More than a year ago' },
];

export default function RemovedPhotos({ photos, groups, filters, total, paging }: Props) {
    const [chosen, setChosen] = useState<string[]>([]);
    const [asking, setAsking] = useState(false);
    const reviewing = photos.filter((photo) => chosen.includes(photo.uuid) && photo.underReview).length;

    const filter = (change: Record<string, string>) => {
        setChosen([]);
        router.get(route('admin.photos.index'), { group: filters.group ?? '', days: filters.days ?? '', ...change }, { preserveState: true });
    };
    const toggle = (uuid: string, on: boolean) => setChosen(on ? [...chosen, uuid] : chosen.filter((id) => id !== uuid));
    const remove = () => {
        router.post(
            route('admin.photos.destroy'),
            { photos: chosen, confirm_open: reviewing > 0 },
            {
                preserveScroll: true,
                onFinish: () => {
                    setAsking(false);
                    setChosen([]);
                },
            },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Removed photos" />
            <PageBody>
                <PageHeader title="Removed photos" />
                <Flash />
                <p className="text-muted-foreground text-sm">
                    Photos that were taken down and whose pictures are still kept. Nothing deletes them on its own. Deleting removes the picture files
                    and the caption; the removal, any report and the log of decisions stay.
                </p>
                <div className="flex flex-wrap items-end gap-3">
                    <label className="grid gap-1 text-sm">
                        Group
                        <select
                            className="border-input bg-background h-9 rounded-md border px-2 text-sm"
                            value={filters.group ?? ''}
                            onChange={(e) => filter({ group: e.target.value })}
                        >
                            <option value="">All groups</option>
                            {groups.map((group) => (
                                <option key={group.id} value={group.id}>
                                    {group.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="grid gap-1 text-sm">
                        Removed
                        <select
                            className="border-input bg-background h-9 rounded-md border px-2 text-sm"
                            value={filters.days ? String(filters.days) : ''}
                            onChange={(e) => filter({ days: e.target.value })}
                        >
                            {AGES.map((age) => (
                                <option key={age.value} value={age.value}>
                                    {age.label}
                                </option>
                            ))}
                        </select>
                    </label>
                    <Button type="button" variant="destructive" size="sm" disabled={chosen.length === 0} onClick={() => setAsking(true)}>
                        {chosen.length === 0 ? 'Delete the pictures' : `Delete ${chosen.length} ${chosen.length === 1 ? 'picture' : 'pictures'}`}
                    </Button>
                    {photos.length > 0 && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => setChosen(chosen.length === photos.length ? [] : photos.map((photo) => photo.uuid))}
                        >
                            {chosen.length === photos.length ? 'Clear the choice' : 'Choose all on this page'}
                        </Button>
                    )}
                </div>
                {photos.length === 0 ? (
                    <EmptyState title="No removed photo is waiting" />
                ) : (
                    <>
                        <p className="text-muted-foreground text-sm">
                            {paging.from} to {paging.to} of {total}
                        </p>
                        <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {photos.map((photo) => (
                                <li key={photo.uuid} className="bg-card flex flex-col gap-2 rounded-xl border p-3 text-sm">
                                    <img
                                        src={photo.picture}
                                        alt={photo.caption ? `Removed photo: ${photo.caption}` : 'Removed photo'}
                                        className="bg-muted h-40 w-full rounded-md object-contain"
                                        loading="lazy"
                                    />
                                    <label className="flex items-start gap-2">
                                        <Checkbox
                                            className="mt-0.5"
                                            checked={chosen.includes(photo.uuid)}
                                            onCheckedChange={(on) => toggle(photo.uuid, on === true)}
                                        />
                                        <span className="grid gap-0.5">
                                            <span className="font-medium">{photo.group ?? 'A group that no longer exists'}</span>
                                            <span className="text-muted-foreground">
                                                By {photo.author ?? 'someone whose account was deleted'}, removed {photo.removed}
                                                {photo.removedBy ? ` by ${photo.removedBy}` : ''}
                                            </span>
                                            {photo.caption && <span>{photo.caption}</span>}
                                            {photo.underReview && <Badge variant="destructive">Report or appeal still open</Badge>}
                                        </span>
                                    </label>
                                </li>
                            ))}
                        </ul>
                        <div className="flex gap-2">
                            {paging.prev && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={paging.prev}>Earlier page</Link>
                                </Button>
                            )}
                            {paging.next && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={paging.next}>Next page</Link>
                                </Button>
                            )}
                        </div>
                    </>
                )}
            </PageBody>
            <ConfirmDialog
                open={asking}
                title={`Delete ${chosen.length} ${chosen.length === 1 ? 'picture' : 'pictures'}?`}
                description={`This deletes the picture files and captions. The record of the removal stays. It cannot be undone.${
                    reviewing > 0
                        ? ` ${reviewing} of them still ${reviewing === 1 ? 'has' : 'have'} a report or an appeal being looked at; the people deciding may still need to see the picture.`
                        : ''
                }`}
                confirmLabel={reviewing > 0 ? 'Delete anyway' : 'Delete'}
                destructive
                onConfirm={remove}
                onCancel={() => setAsking(false)}
            />
        </AppLayout>
    );
}
