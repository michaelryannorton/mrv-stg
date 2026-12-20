import { PageBody, PageHeader } from '@/components/layout/page';
import { Panel } from '@/components/layout/panel';
import MemberLayout from '@/layouts/member-layout';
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
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={t('attendance.title')} />
            <PageBody>
                <PageHeader title={t('attendance.title')} facts={t('attendance.about')} />
                <Panel>
                    <div className="flex flex-col gap-4">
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
                </Panel>
            </PageBody>
        </MemberLayout>
    );
}
