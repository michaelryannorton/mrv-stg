import { PageBody, PageHeader } from '@/components/layout/page';
import { Panel } from '@/components/layout/panel';
import { Badge } from '@/components/ui/badge';
import MemberLayout from '@/layouts/member-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

interface Saved {
    uuid: string;
    title: string;
    when: string;
    group: string;
    slug: string;
    over: boolean;
    cancelled: boolean;
}

export default function SavedEvents({ events }: { events: Saved[] }) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: t('saved.title'), href: '/groups/saved' },
    ];

    return (
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={t('saved.title')} />
            <PageBody>
                <PageHeader title={t('saved.title')} facts={t('saved.about')} />
                <Panel>
                    <div className="flex flex-col gap-4">
                        {events.length === 0 && <p className="text-sm">{t('saved.none')}</p>}
                        <ul className="flex flex-col gap-3">
                            {events.map((event) => (
                                <li key={event.uuid} className="flex flex-col">
                                    <span className="flex flex-wrap items-center gap-2">
                                        <Link href={route('groups.events.show', [event.slug, event.uuid])} className="underline underline-offset-4">
                                            {event.title}
                                        </Link>
                                        {event.cancelled && <Badge variant="secondary">{t('saved.cancelled')}</Badge>}
                                        {event.over && !event.cancelled && <Badge variant="secondary">{t('saved.over')}</Badge>}
                                    </span>
                                    <span className="text-muted-foreground text-sm">{[event.when, event.group].join(' · ')}</span>
                                </li>
                            ))}
                        </ul>
                    </div>
                </Panel>
            </PageBody>
        </MemberLayout>
    );
}
