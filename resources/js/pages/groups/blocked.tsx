import { Flash } from '@/components/groups/flash';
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
            <div className="flex w-full max-w-2xl flex-col gap-4 p-4">
                <Flash />
                <h1 className="text-xl font-semibold">{t('blocked.title')}</h1>
                {blocked.length === 0 ? (
                    <p className="text-muted-foreground text-sm">{t('blocked.none')}</p>
                ) : (
                    <ul className="border-sidebar-border/70 divide-sidebar-border/50 divide-y rounded-md border text-sm">
                        {blocked.map((person) => (
                            <li key={person.id} className="flex items-center justify-between gap-2 px-3 py-2">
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
        </AppLayout>
    );
}
