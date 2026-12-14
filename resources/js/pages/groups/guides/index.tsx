import { Flash } from '@/components/groups/flash';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

interface GuidesProps {
    group: { name: string; slug: string };
    guides: { uuid: string; title: string; changed: string }[];
    canWrite: boolean;
}

export default function Guides({ group, guides, canWrite }: GuidesProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
        { title: t('guide.title'), href: `/groups/${group.slug}/guides` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('guide.heading', { group: group.name })} />
            <div className="flex w-full max-w-3xl flex-col gap-4 p-4">
                <Flash />
                <h1 className="text-xl font-semibold">{t('guide.heading', { group: group.name })}</h1>
                {canWrite && (
                    <div>
                        <Button variant="outline" size="sm" asChild>
                            <Link href={route('groups.guides.create', group.slug)}>{t('guide.write')}</Link>
                        </Button>
                    </div>
                )}
                {guides.length === 0 ? (
                    <p className="text-sm">{t('guide.none')}</p>
                ) : (
                    <ul className="flex flex-col gap-2">
                        {guides.map((guide) => (
                            <li key={guide.uuid} className="border-sidebar-border/70 flex flex-col gap-1 rounded-lg border p-3">
                                <Link
                                    href={route('groups.guides.show', [group.slug, guide.uuid])}
                                    className="font-medium break-words underline underline-offset-4"
                                >
                                    {guide.title}
                                </Link>
                                <p className="text-muted-foreground text-xs">{t('guide.changed', { date: guide.changed })}</p>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
