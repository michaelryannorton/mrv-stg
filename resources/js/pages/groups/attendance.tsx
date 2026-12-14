import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

interface Attended {
    uuid: string;
    title: string;
    when: string;
    group: string | null;
    slug: string | null;
}

export default function Attendance({ events }: { events: Attended[] }) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: t('attendance.title'), href: '/groups/attendance' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('attendance.title')} />
            <div className="flex w-full max-w-3xl flex-col gap-4 p-4">
                <h1 className="text-2xl font-semibold">{t('attendance.title')}</h1>
                <p className="text-muted-foreground text-sm">{t('attendance.about')}</p>
                {events.length === 0 && <p className="text-sm">{t('attendance.none')}</p>}
                <ul className="flex flex-col gap-3">
                    {events.map((event) => (
                        <li key={event.uuid} className="flex flex-col">
                            {event.slug ? (
                                <Link href={route('groups.events.show', [event.slug, event.uuid])} className="underline underline-offset-4">
                                    {event.title}
                                </Link>
                            ) : (
                                <span>{event.title}</span>
                            )}
                            <span className="text-muted-foreground text-sm">{[event.when, event.group].filter(Boolean).join(' · ')}</span>
                        </li>
                    ))}
                </ul>
            </div>
        </AppLayout>
    );
}
