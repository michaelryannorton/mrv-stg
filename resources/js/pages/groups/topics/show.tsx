import { ConfirmDialog } from '@/components/confirm-dialog';
import { Flash } from '@/components/groups/flash';
import { Poll, PollData } from '@/components/groups/poll';
import { Reaction, Reactions } from '@/components/groups/reactions';
import { ReportDialog } from '@/components/groups/report-dialog';
import { AnonymousTick, type PostOptions } from '@/components/groups/topics';
import InputError from '@/components/input-error';
import { PageBody } from '@/components/layout/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import MemberLayout from '@/layouts/member-layout';
import { plural, t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

interface Post {
    author: string | null;
    made: string;
    canRemove: boolean;
    canReport: boolean;
    waiting: boolean;
    reactions: Reaction[];
}

interface Topic extends Post {
    uuid: string;
    title: string;
    body: string | null;
    pinned: boolean;
    closed: boolean;
    tag: string | null;
}

interface Reply extends Post {
    id: number;
    body: string;
}

interface TopicProps {
    group: { name: string; slug: string };
    event: { uuid: string; title: string } | null;
    topic: Topic;
    replies: Reply[];
    poll: PollData | null;
    canReact: boolean;
    canReply: boolean;
    options: PostOptions;
    pausedNote: string | null;
    moderates: boolean;
    reportCategories: Record<string, string>;
}

/** The post a dialog is about: the topic itself, or one reply. */
type Target = 'topic' | Reply;

export default function ShowTopic({
    group,
    event,
    topic,
    replies,
    poll,
    canReact,
    canReply,
    options: postOptions,
    pausedNote,
    moderates,
    reportCategories,
}: TopicProps) {
    const [reporting, setReporting] = useState<Target | null>(null);
    const [removing, setRemoving] = useState<Target | null>(null);
    const form = useForm({ body: '', anonymous: false as boolean });
    const options = { preserveScroll: true };
    const here = [group.slug, topic.uuid];
    const name = (target: Target) => (target === 'topic' ? topic.author : target.author) ?? t('topic.someone');

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
        event
            ? { title: event.title, href: `/groups/${group.slug}/events/${event.uuid}` }
            : { title: t('topic.conversations'), href: `/groups/${group.slug}/topics` },
        { title: topic.title, href: `/groups/${group.slug}/topics/${topic.uuid}` },
    ];

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('groups.topics.replies.store', here), { ...options, onSuccess: () => form.reset('body') });
    };

    const settle = (target: Target, approve: boolean) =>
        router.put(
            target === 'topic'
                ? route('groups.moderation.topics', [group.slug, topic.uuid])
                : route('groups.moderation.replies', [group.slug, target.id]),
            { approve },
            options,
        );

    const approval = (target: Target, post: Post) =>
        post.waiting && (
            <div className="flex flex-wrap items-center gap-2">
                <Badge variant="outline">{t('topic.waiting')}</Badge>
                {moderates && (
                    <>
                        <Button size="sm" onClick={() => settle(target, true)}>
                            {t('mod.approve')}
                            <span className="sr-only"> {name(target)}</span>
                        </Button>
                        <Button variant="outline" size="sm" onClick={() => settle(target, false)}>
                            {t('mod.refuse')}
                            <span className="sr-only"> {name(target)}</span>
                        </Button>
                    </>
                )}
            </div>
        );

    const actions = (target: Target, post: Post) =>
        (post.canReport || post.canRemove) && (
            <div className="text-muted-foreground flex gap-3 text-xs">
                {post.canReport && (
                    <button type="button" className="underline underline-offset-4" onClick={() => setReporting(target)}>
                        {t('group.report')}
                        <span className="sr-only"> {name(target)}</span>
                    </button>
                )}
                {post.canRemove && (
                    <button type="button" className="underline underline-offset-4" onClick={() => setRemoving(target)}>
                        {t('topic.remove')}
                        <span className="sr-only"> {name(target)}</span>
                    </button>
                )}
            </div>
        );

    return (
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={topic.title} />
            <PageBody className="gap-4">
                <Flash />
                {event && (
                    <p className="text-sm">
                        <Link href={route('groups.events.show', [group.slug, event.uuid])} className="underline underline-offset-4">
                            {t('topic.about', { title: event.title })}
                        </Link>
                    </p>
                )}
                <article className="bg-card border-border flex flex-col gap-2 rounded-xl border p-4">
                    <div className="flex flex-wrap items-center gap-2">
                        <h1 className="text-xl font-semibold break-words">{topic.title}</h1>
                        {topic.pinned && <Badge variant="secondary">{t('topic.pinned')}</Badge>}
                        {topic.tag && <Badge variant="outline">{topic.tag}</Badge>}
                        {topic.closed && <Badge variant="outline">{t('topic.closed')}</Badge>}
                    </div>
                    <p className="text-muted-foreground text-xs">{[topic.author, topic.made].filter(Boolean).join(' · ')}</p>
                    {topic.body === null ? (
                        <p className="text-muted-foreground text-sm">{t('topic.textGone')}</p>
                    ) : (
                        topic.body !== '' && <p className="text-sm break-words whitespace-pre-line">{topic.body}</p>
                    )}
                    {poll && <Poll key={`${topic.uuid}:${poll.mine.join(',')}`} poll={poll} group={group.slug} topic={topic.uuid} />}
                    {approval('topic', topic)}
                    <Reactions reactions={topic.reactions} canReact={canReact} url={route('groups.topics.react', here)} name={name('topic')} />
                    {actions('topic', topic)}
                </article>

                {moderates && (
                    <div className="flex flex-wrap gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => router.put(route('groups.topics.update', here), { pinned: !topic.pinned }, options)}
                        >
                            {t(topic.pinned ? 'topic.unpin' : 'topic.pin')}
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => router.put(route('groups.topics.update', here), { closed: !topic.closed }, options)}
                        >
                            {t(topic.closed ? 'topic.reopen' : 'topic.close')}
                        </Button>
                    </div>
                )}

                <section className="flex flex-col gap-3">
                    <h2 className="text-lg font-medium">{plural('topic.replies', replies.length)}</h2>
                    <ul className="flex flex-col gap-3">
                        {replies.map((reply) => (
                            <li key={reply.id} className="bg-card border-border flex flex-col gap-1 rounded-xl border p-3">
                                <p className="text-muted-foreground text-xs">{[reply.author, reply.made].filter(Boolean).join(' · ')}</p>
                                <p className="text-sm break-words whitespace-pre-line">{reply.body}</p>
                                {approval(reply, reply)}
                                <Reactions
                                    reactions={reply.reactions}
                                    canReact={canReact && !reply.waiting}
                                    url={route('groups.topics.replies.react', [...here, reply.id])}
                                    name={name(reply)}
                                />
                                {actions(reply, reply)}
                            </li>
                        ))}
                    </ul>
                </section>

                {canReply ? (
                    <form onSubmit={submit} className="flex flex-col gap-2">
                        <Label htmlFor="reply-body">{t('topic.yourReply')}</Label>
                        <Textarea
                            id="reply-body"
                            rows={4}
                            maxLength={4000}
                            required
                            value={form.data.body}
                            onChange={(e) => form.setData('body', e.target.value)}
                        />
                        <InputError message={form.errors.body} />
                        {postOptions.anonymous && <AnonymousTick checked={form.data.anonymous} onChange={(on) => form.setData('anonymous', on)} />}
                        {postOptions.everyone && !event && <p className="text-muted-foreground text-xs">{t('topic.everyoneHint')}</p>}
                        <div>
                            <Button type="submit" size="sm" disabled={form.processing}>
                                {t('topic.reply')}
                            </Button>
                        </div>
                    </form>
                ) : (
                    (topic.closed || pausedNote) && (
                        <p className="text-muted-foreground text-sm">{topic.closed ? t('topic.noMoreReplies') : pausedNote}</p>
                    )
                )}
            </PageBody>

            {reporting !== null && (
                <ReportDialog
                    title={t('group.reportPerson', { name: name(reporting) })}
                    action={
                        reporting === 'topic' ? route('groups.topics.report', here) : route('groups.topics.replies.report', [...here, reporting.id])
                    }
                    categories={reportCategories}
                    hides
                    onClose={() => setReporting(null)}
                />
            )}
            <ConfirmDialog
                open={removing !== null}
                title={t(removing === 'topic' ? 'topic.removeTopicTitle' : 'topic.removeReplyTitle')}
                description={t(removing === 'topic' ? 'topic.removeTopicWarning' : 'topic.removeReplyWarning')}
                confirmLabel={t('topic.remove')}
                destructive
                onCancel={() => setRemoving(null)}
                onConfirm={() => {
                    if (removing === 'topic') {
                        router.delete(route('groups.topics.destroy', here));
                    } else if (removing) {
                        router.delete(route('groups.topics.replies.destroy', [...here, removing.id]), options);
                    }
                    setRemoving(null);
                }}
            />
        </MemberLayout>
    );
}
