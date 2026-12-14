import { Flash } from '@/components/groups/flash';
import { AddPhoto, Photo, PhotoGrid } from '@/components/groups/photos';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

interface PhotosProps {
    group: { name: string; slug: string };
    photos: Photo[];
    newer: string | null;
    older: string | null;
    canAdd: boolean;
    maxBytes: number;
    pausedNote: string | null;
    reportCategories: Record<string, string>;
}

export default function Photos({ group, photos, newer, older, canAdd, maxBytes, pausedNote, reportCategories }: PhotosProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
        { title: t('photo.title'), href: `/groups/${group.slug}/photos` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('photo.heading', { group: group.name })} />
            <div className="flex w-full max-w-3xl flex-col gap-4 p-4">
                <Flash />
                <h1 className="text-xl font-semibold">{t('photo.heading', { group: group.name })}</h1>
                {canAdd && <AddPhoto group={group.slug} maxBytes={maxBytes} />}
                {pausedNote && <p className="text-muted-foreground text-sm">{pausedNote}</p>}
                {photos.length === 0 ? (
                    <p className="text-sm">{t('photo.none')}</p>
                ) : (
                    <PhotoGrid group={group.slug} photos={photos} categories={reportCategories} />
                )}
                {(newer || older) && (
                    <div className="flex justify-between text-sm">
                        {newer ? (
                            <Link href={newer} className="underline underline-offset-4">
                                {t('photo.newer')}
                            </Link>
                        ) : (
                            <span />
                        )}
                        {older && (
                            <Link href={older} className="underline underline-offset-4">
                                {t('photo.older')}
                            </Link>
                        )}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
