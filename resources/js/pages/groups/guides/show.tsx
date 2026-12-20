import { ConfirmDialog } from '@/components/confirm-dialog';
import { Flash } from '@/components/groups/flash';
import { GroupText } from '@/components/groups/group-text';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import MemberLayout from '@/layouts/member-layout';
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
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={guide.title} />
            <PageBody>
                <Flash />
                <PageHeader title={guide.title} facts={t('guide.changed', { date: guide.changed })} />
                <Panel>
                    <GroupText nodes={guide.body} />
                </Panel>
                {canWrite && (
                    <div className="flex gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <Link href={route('groups.guides.edit', [group.slug, guide.uuid])}>{t('guide.edit')}</Link>
                        </Button>
                        <Button variant="destructiveOutline" size="sm" onClick={() => setRemoving(true)}>
                            {t('topic.remove')}
                        </Button>
                    </div>
                )}
            </PageBody>
            <ConfirmDialog
                open={removing}
                title={t('guide.removeTitle')}
                description={t('guide.removeWarning')}
                confirmLabel={t('topic.remove')}
                destructive
                onCancel={() => setRemoving(false)}
                onConfirm={() => router.delete(route('groups.guides.destroy', [group.slug, guide.uuid]))}
            />
        </MemberLayout>
    );
}
