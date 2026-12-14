import { ConfirmDialog } from '@/components/confirm-dialog';
import { Flash } from '@/components/groups/flash';
import { GroupText } from '@/components/groups/group-text';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ComponentProps, useState } from 'react';

interface GuideProps {
    group: { name: string; slug: string };
    guide: { uuid: string; title: string; body: ComponentProps<typeof GroupText>['nodes']; changed: string };
    canWrite: boolean;
}

export default function Guide({ group, guide, canWrite }: GuideProps) {
    const [removing, setRemoving] = useState(false);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
        { title: t('guide.title'), href: `/groups/${group.slug}/guides` },
        { title: guide.title, href: `/groups/${group.slug}/guides/${guide.uuid}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={guide.title} />
            <div className="flex w-full max-w-3xl flex-col gap-4 p-4">
                <Flash />
                <h1 className="text-xl font-semibold break-words">{guide.title}</h1>
                <p className="text-muted-foreground text-xs">{t('guide.changed', { date: guide.changed })}</p>
                <GroupText nodes={guide.body} />
                {canWrite && (
                    <div className="flex gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <Link href={route('groups.guides.edit', [group.slug, guide.uuid])}>{t('guide.edit')}</Link>
                        </Button>
                        <Button variant="ghost" size="sm" onClick={() => setRemoving(true)}>
                            {t('topic.remove')}
                        </Button>
                    </div>
                )}
            </div>
            <ConfirmDialog
                open={removing}
                title={t('guide.removeTitle')}
                description={t('guide.removeWarning')}
                confirmLabel={t('topic.remove')}
                destructive
                onCancel={() => setRemoving(false)}
                onConfirm={() => router.delete(route('groups.guides.destroy', [group.slug, guide.uuid]))}
            />
        </AppLayout>
    );
}
