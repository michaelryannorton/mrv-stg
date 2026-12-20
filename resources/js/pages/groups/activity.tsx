import { Flash } from '@/components/groups/flash';
import { GroupFrame } from '@/components/groups/group-frame';
import { Panel } from '@/components/layout/panel';
import { Badge } from '@/components/ui/badge';
import MemberLayout from '@/layouts/member-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

interface Item {
    kind: 'topic' | 'event' | 'announcement' | 'joined';
    who: string | null;
    text: string;
    url: string | null;
    when: string;
}

export default function Activity({ group, items, days }: { group: { name: string; slug: string }; items: Item[]; days: number }) {
    const kinds = {
        topic: t('activity.kind.topic'),
        event: t('activity.kind.event'),
        announcement: t('activity.kind.announcement'),
        joined: t('activity.kind.joined'),
    };
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
        { title: t('activity.title'), href: `/groups/${group.slug}/activity` },
    ];

    return (
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={t('activity.pageTitle', { group: group.name })} />
            <GroupFrame current="overview" above={<Flash />}>
                <Panel title={t('activity.title')}>
                    <p className="text-muted-foreground mb-3 text-sm">{t('activity.about', { days })}</p>
                    {items.length === 0 ? (
                        <p className="text-sm">{t('activity.none')}</p>
                    ) : (
                        <ul className="divide-border divide-y">
                            {items.map((item, index) => (
                                <li key={index} className="flex flex-col gap-1 py-2.5 text-sm first:pt-0 last:pb-0">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Badge variant="secondary">{kinds[item.kind]}</Badge>
                                        {item.kind === 'joined' ? (
                                            <span>{t('activity.joined', { name: item.who ?? '' })}</span>
                                        ) : item.url ? (
                                            <Link href={item.url} className="font-medium break-words underline underline-offset-4">
                                                {item.text}
                                            </Link>
                                        ) : (
                                            <span className="font-medium break-words">{item.text}</span>
                                        )}
                                    </div>
                                    <p className="text-muted-foreground text-xs">
                                        {[item.kind === 'joined' ? null : item.who, item.when].filter(Boolean).join(' · ')}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
            </GroupFrame>
        </MemberLayout>
    );
}
