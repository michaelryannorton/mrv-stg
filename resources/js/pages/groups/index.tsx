import { GroupCard } from '@/components/groups/group-card';
import { type GroupCardData } from '@/components/groups/types';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

function Grid({ groups }: { groups: GroupCardData[] }) {
    return (
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            {groups.map((group) => (
                <GroupCard key={group.slug} group={group} />
            ))}
        </div>
    );
}

export default function GroupsHome({ groups, others, appeals }: { groups: GroupCardData[]; others: GroupCardData[]; appeals: number }) {
    const breadcrumbs: BreadcrumbItem[] = [{ title: t('nav.groups'), href: '/groups' }];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('home.title')} />
            <div className="flex w-full max-w-5xl flex-col gap-6 p-4">
                <h1 className="text-2xl font-semibold">{t('home.title')}</h1>
                {appeals > 0 && (
                    <p className="text-sm">
                        <Link href={route('groups.appeals.index')} className="underline underline-offset-4">
                            {t('appeal.waiting', { count: appeals })}
                        </Link>
                    </p>
                )}

                {groups.length === 0 ? (
                    <p className="text-muted-foreground">{t('home.none')}</p>
                ) : (
                    <section className="flex flex-col gap-3">
                        <h2 className="text-lg font-medium">{t('home.yours')}</h2>
                        <Grid groups={groups} />
                    </section>
                )}

                {others.length > 0 && (
                    <section className="flex flex-col gap-3">
                        <h2 className="text-lg font-medium">{t('home.others')}</h2>
                        <p className="text-muted-foreground text-sm">{t('home.othersNote')}</p>
                        <Grid groups={others} />
                    </section>
                )}

                <footer className="text-muted-foreground flex flex-wrap gap-4 border-t pt-4 text-sm">
                    <Link href={route('groups.calendar.index')} className="underline underline-offset-4">
                        {t('calendar.title')}
                    </Link>
                    <Link href={route('groups.attendance')} className="underline underline-offset-4">
                        {t('attendance.title')}
                    </Link>
                    <Link href={route('groups.decisions.index')} className="underline underline-offset-4">
                        {t('decisions.title')}
                    </Link>
                    <Link href={route('groups.help')} className="underline underline-offset-4">
                        {t('nav.help')}
                    </Link>
                    <a href={route('groups.join.terms')} className="underline underline-offset-4">
                        {t('home.terms')}
                    </a>
                    <a href={route('groups.join.privacy')} className="underline underline-offset-4">
                        {t('home.privacy')}
                    </a>
                </footer>
            </div>
        </AppLayout>
    );
}
