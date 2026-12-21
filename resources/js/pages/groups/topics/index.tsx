import { Flash } from '@/components/groups/flash';
import { GroupFrame } from '@/components/groups/group-frame';
import { NewTopic, TopicList, type PostOptions, type TopicCard } from '@/components/groups/topics';
import { Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import MemberLayout from '@/layouts/member-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

interface TopicsProps {
    group: { name: string; slug: string };
    topics: TopicCard[];
    newer: string | null;
    older: string | null;
    tags: string[];
    tag: string | null;
    options: PostOptions;
    scheduleUrl: string | null;
    canPost: boolean;
    pausedNote: string | null;
}

export default function GroupTopics({ group, topics, newer, older, tags, tag, options, scheduleUrl, canPost, pausedNote }: TopicsProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
        { title: t('topic.conversations'), href: `/groups/${group.slug}/topics` },
    ];

    return (
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={t('topic.pageTitle', { group: group.name })} />
            <GroupFrame current="conversations" above={<Flash />}>
                <Panel title={t('topic.conversations')}>
                    <div className="flex flex-col gap-4">
                        {canPost && <NewTopic group={group.slug} options={options} />}
                        {scheduleUrl && (
                            <p className="text-sm">
                                <Link href={scheduleUrl} className="underline underline-offset-4">
                                    {t('schedule.link')}
                                </Link>
                            </p>
                        )}
                        {tags.length > 0 && (
                            <nav aria-label={t('topic.tags')} className="flex flex-wrap items-center gap-2 text-sm">
                                <span className="text-muted-foreground">{t('topic.tags')}</span>
                                {[null, ...tags].map((choice) => (
                                    <Link
                                        key={choice ?? 'all'}
                                        href={
                                            choice === null
                                                ? route('groups.topics.index', group.slug)
                                                : `${route('groups.topics.index', group.slug)}?tag=${encodeURIComponent(choice)}`
                                        }
                                        className={
                                            choice === tag
                                                ? 'min-w-6 text-center font-medium underline underline-offset-4'
                                                : 'min-w-6 text-center underline underline-offset-4'
                                        }
                                        aria-current={choice === tag ? 'true' : undefined}
                                    >
                                        {choice ?? t('topic.tagAll')}
                                    </Link>
                                ))}
                            </nav>
                        )}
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
        </MemberLayout>
    );
}
