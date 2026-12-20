import { Flash } from '@/components/groups/flash';
import { GroupFrame, LibraryNav } from '@/components/groups/group-frame';
import { AddPhoto, Photo, PhotoGrid } from '@/components/groups/photos';
import { Panel } from '@/components/layout/panel';
import MemberLayout from '@/layouts/member-layout';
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
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={t('photo.heading', { group: group.name })} />
            <GroupFrame current="library" above={<Flash />}>
                <LibraryNav slug={group.slug} current="photos" />
                <Panel title={t('photo.title')}>
                    <div className="flex flex-col gap-4">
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
                </Panel>
            </GroupFrame>
        </MemberLayout>
    );
}
