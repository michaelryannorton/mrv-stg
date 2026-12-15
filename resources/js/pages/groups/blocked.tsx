import { Flash } from '@/components/groups/flash';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';

export default function Blocked({ blocked }: { blocked: { id: number; name: string }[] }) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: t('blocked.breadcrumb'), href: '/groups/blocked' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('blocked.title')} />
            <PageBody>
                <Flash />
                <PageHeader title={t('blocked.title')} />
                <Panel>
                    <div className="flex flex-col gap-4">
                        {blocked.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{t('blocked.none')}</p>
                        ) : (
                            <ul className="divide-border divide-y text-sm">
                                {blocked.map((person) => (
                                    <li key={person.id} className="flex items-center justify-between gap-2 py-2 first:pt-0 last:pb-0">
                                        <span>{person.name}</span>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => router.delete(route('groups.blocked.destroy', person.id), { preserveScroll: true })}
                                        >
                                            {t('blocked.unblock')}
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </Panel>
            </PageBody>
        </AppLayout>
    );
}
