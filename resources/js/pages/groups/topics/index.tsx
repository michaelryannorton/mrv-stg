import { Flash } from '@/components/groups/flash';
import { GroupFrame } from '@/components/groups/group-frame';
import { NewTopic, TopicList, type TopicCard } from '@/components/groups/topics';
import { Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

interface TopicsProps {
    group: { name: string; slug: string };
    topics: TopicCard[];
    newer: string | null;
    older: string | null;
    canPost: boolean;
    pausedNote: string | null;
}

export default function GroupTopics({ group, topics, newer, older, canPost, pausedNote }: TopicsProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
        { title: t('topic.conversations'), href: `/groups/${group.slug}/topics` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('topic.pageTitle', { group: group.name })} />
            <GroupFrame current="conversations" above={<Flash />}>
                <Panel title={t('topic.conversations')}>
                    <div className="flex flex-col gap-4">
                        {canPost && <NewTopic group={group.slug} />}
                        {pausedNote && <p className="text-muted-foreground text-sm">{pausedNote}</p>}
                        {topics.length === 0 ? <p className="text-sm">{t('topic.none')}</p> : <TopicList group={group.slug} topics={topics} />}
                        {(newer || older) && (
                            <div className="flex gap-2">
                                {newer && (
                                    <Button variant="outline" size="sm" asChild>
                                        <Link href={newer}>{t('topic.newer')}</Link>
                                    </Button>
                                )}
                                {older && (
                                    <Button variant="outline" size="sm" asChild>
                                        <Link href={older}>{t('topic.older')}</Link>
                                    </Button>
                                )}
                            </div>
                        )}
                    </div>
                </Panel>
            </GroupFrame>
        </AppLayout>
    );
}
