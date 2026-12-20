import { Flash } from '@/components/groups/flash';
import { GroupFrame, LibraryNav } from '@/components/groups/group-frame';
import { Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import MemberLayout from '@/layouts/member-layout';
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
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={t('guide.heading', { group: group.name })} />
            <GroupFrame current="library" above={<Flash />}>
                <LibraryNav slug={group.slug} current="guides" />
                <Panel title={t('guide.title')}>
                    <div className="flex flex-col gap-4">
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
                            <ul className="divide-border divide-y">
                                {guides.map((guide) => (
                                    <li key={guide.uuid} className="flex flex-col gap-1 py-2.5 first:pt-0 last:pb-0">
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
                </Panel>
            </GroupFrame>
        </MemberLayout>
    );
}
