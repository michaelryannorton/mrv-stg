import { type TextNode } from '@/blocks/rich-text';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmailChoice } from '@/components/groups/email-choice';
import { EventList, type EventCard } from '@/components/groups/event-list';
import { Flash } from '@/components/groups/flash';
import { GroupPicture } from '@/components/groups/group-picture';
import { GroupText } from '@/components/groups/group-text';
import { MessageList, type Message } from '@/components/groups/messages';
import { ReportDialog } from '@/components/groups/report-dialog';
import { NewTopic, TopicList, type TopicCard } from '@/components/groups/topics';
import { memberCount, type Picture } from '@/components/groups/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { t, type MessageKey } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface Group {
    name: string;
    slug: string;
    summary: string | null;
    description: TextNode[];
    welcome: TextNode[];
    rules: TextNode[];
    city: string | null;
    status: string;
    categories: string[];
    links: { label: string; url: string }[];
    picture: Picture | null;
}

interface Member {
    id: number;
    name: string;
    role: string | null;
    you: boolean;
    picture: string | null;
    bio: string | null;
    city: string | null;
}

interface ShowProps {
    group: Group;
    role: string | null;
    memberCount: number;
    members: Member[] | null;
    editUrl: string | null;
    publicUrl: string;
    visibility: string;
    inviteUrl: string | null;
    manage: { members: boolean; settings: boolean; reports: boolean; openReports: number; moderation: boolean; held: number };
    canLeave: boolean;
    offeredToYou: boolean;
    /** Set for a leader or a host: what they chose about being named on public pages. */
    naming: { answer: boolean | null } | null;
    /** For the owner and co-organizers: questions from outside the group not yet answered. */
    questionsWaiting: number | null;
    reportCategories: Record<string, string>;
    events: { upcoming: EventCard[]; past: EventCard[] };
    scheduleUrl: string | null;
    emailLevel: string | null;
    announcementEmail: boolean;
    newEventEmail: boolean;
    replyEmail: boolean;
    messages: Message[];
    topics: TopicCard[];
    canStartTopic: boolean;
    topicPausedNote: string | null;
    announceUrl: string | null;
}

function Section({ title, children }: { title: string; children: React.ReactNode }) {
    return (
        <section className="flex flex-col gap-2">
            <h2 className="text-lg font-medium">{title}</h2>
            {children}
        </section>
    );
}

/** A leader or host says whether public pages may name them; until they answer, it is a question. */
function Naming({ slug, answer }: { slug: string; answer: boolean | null }) {
    const choose = (named: boolean) => router.put(route('groups.naming', slug), { named }, { preserveScroll: true });

    return (
        <section className="border-sidebar-border/70 flex flex-col gap-2 rounded-lg border p-4">
            <h2 className="font-medium">{t('naming.title')}</h2>
            <p className="text-muted-foreground text-sm">{t('naming.ask')}</p>
            <div className="flex flex-wrap items-center gap-2">
                {answer !== null && <span className="text-sm">{t(answer ? 'naming.on' : 'naming.off')}</span>}
                {answer !== true && (
                    <Button size="sm" variant="outline" onClick={() => choose(true)}>
                        {t('naming.show')}
                    </Button>
                )}
                {answer !== false && (
                    <Button size="sm" variant="outline" onClick={() => choose(false)}>
                        {t('naming.hide')}
                    </Button>
                )}
            </div>
        </section>
    );
}

export default function ShowGroup({
    group,
    role,
    memberCount: count,
    members,
    editUrl,
    publicUrl,
    visibility,
    inviteUrl,
    manage,
    canLeave,
    offeredToYou,
    naming,
    questionsWaiting,
    reportCategories,
    events,
    scheduleUrl,
    emailLevel,
    announcementEmail,
    newEventEmail,
    replyEmail,
    messages,
    topics,
    canStartTopic,
    topicPausedNote,
    announceUrl,
}: ShowProps) {
    const [reporting, setReporting] = useState<Member | 'group' | null>(null);
    const [blocking, setBlocking] = useState<Member | null>(null);
    const [leaving, setLeaving] = useState(false);
    const options = { preserveScroll: true };

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={group.name} />
            <article className="flex w-full max-w-5xl flex-col gap-6 p-4">
                <Flash />
                {offeredToYou && (
                    <div className="border-sidebar-border/70 flex flex-wrap items-center justify-between gap-3 rounded-lg border p-4">
                        <p className="text-sm">{t('group.offer')}</p>
                        <div className="flex gap-2">
                            <Button size="sm" onClick={() => router.post(route('groups.ownership.respond', group.slug), { accept: true }, options)}>
                                {t('group.accept')}
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => router.post(route('groups.ownership.respond', group.slug), { accept: false }, options)}
                            >
                                {t('group.decline')}
                            </Button>
                        </div>
                    </div>
                )}
                {naming && <Naming slug={group.slug} answer={naming.answer} />}
                <GroupPicture picture={group.picture} sizes="(min-width: 1024px) 990px, 95vw" className="max-h-80 rounded-lg" />

                <header className="flex flex-wrap items-start justify-between gap-3">
                    <div className="flex flex-col gap-1">
                        <h1 className="text-2xl font-semibold">{group.name}</h1>
                        <p className="text-muted-foreground text-sm">
                            {[group.city, ...group.categories, memberCount(count)].filter(Boolean).join(' · ')}
                        </p>
                        {group.summary && <p className="text-sm">{group.summary}</p>}
                        <p className="text-muted-foreground text-xs">
                            {t('form.visibility')}: {t(`form.visibility.${visibility}` as MessageKey)}.{' '}
                            <Link href={publicUrl} className="underline underline-offset-4">
                                {t('public.seePage')}
                            </Link>
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {group.status !== 'active' && (
                            <Badge variant="outline">{t(group.status === 'draft' ? 'status.draft' : 'status.archived')}</Badge>
                        )}
                        {role && <Badge variant="secondary">{role}</Badge>}
                        {inviteUrl && (
                            <Button size="sm" asChild>
                                <Link href={inviteUrl}>{t('group.invite')}</Link>
                            </Button>
                        )}
                        {announceUrl && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={announceUrl}>{t('message.write')}</Link>
                            </Button>
                        )}
                        {scheduleUrl && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={scheduleUrl}>{t('event.schedule')}</Link>
                            </Button>
                        )}
                        {manage.members && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={route('groups.members.index', group.slug)}>{t('group.members')}</Link>
                            </Button>
                        )}
                        {questionsWaiting !== null && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={route('groups.questions.index', group.slug)}>
                                    {questionsWaiting > 0 ? t('questions.waiting', { count: questionsWaiting }) : t('questions.breadcrumb')}
                                </Link>
                            </Button>
                        )}
                        {manage.settings && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={route('groups.settings.edit', group.slug)}>{t('group.edit')}</Link>
                            </Button>
                        )}
                        {manage.reports && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={route('groups.reports.index', group.slug)}>
                                    {manage.openReports > 0 ? t('group.reportsWaiting', { count: manage.openReports }) : t('group.reports')}
                                </Link>
                            </Button>
                        )}
                        {manage.moderation && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={route('groups.moderation.index', group.slug)}>
                                    {manage.held > 0 ? t('mod.buttonWaiting', { count: manage.held }) : t('mod.button')}
                                </Link>
                            </Button>
                        )}
                        {editUrl && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={editUrl}>{t('group.administer')}</Link>
                            </Button>
                        )}
                    </div>
                </header>

                <div className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_16rem]">
                    <div className="flex flex-col gap-6">
                        {group.welcome.length > 0 && (
                            <div className="bg-muted/50 border-sidebar-border/70 rounded-lg border p-4">
                                <GroupText nodes={group.welcome} />
                            </div>
                        )}
                        {messages.length > 0 && (
                            <Section title={t('message.announcements')}>
                                <MessageList group={group.slug} messages={messages} categories={reportCategories} />
                            </Section>
                        )}
                        <Section title={t('event.upcoming')}>
                            {role && (
                                <p className="text-sm">
                                    <Link href={route('groups.calendar.index')} className="underline underline-offset-4">
                                        {t('calendar.title')}
                                    </Link>
                                </p>
                            )}
                            {events.upcoming.length > 0 ? (
                                <EventList group={group.slug} events={events.upcoming} />
                            ) : (
                                <p className="text-muted-foreground text-sm">{t('event.noneUpcoming')}</p>
                            )}
                        </Section>
                        <Section title={t('topic.conversations')}>
                            {topicPausedNote && <p className="text-sm">{topicPausedNote}</p>}
                            {canStartTopic && <NewTopic group={group.slug} />}
                            {topics.length > 0 ? (
                                <TopicList group={group.slug} topics={topics} />
                            ) : (
                                <p className="text-muted-foreground text-sm">{t('topic.none')}</p>
                            )}
                            <p className="text-sm">
                                <Link href={route('groups.topics.index', group.slug)} className="underline underline-offset-4">
                                    {t('topic.all')}
                                </Link>
                            </p>
                        </Section>
                        <Section title={t('library.title')}>
                            <p className="flex flex-wrap gap-4 text-sm">
                                <Link href={route('groups.photos.index', group.slug)} className="underline underline-offset-4">
                                    {t('photo.title')}
                                </Link>
                                <Link href={route('groups.files.index', group.slug)} className="underline underline-offset-4">
                                    {t('file.title')}
                                </Link>
                                <Link href={route('groups.guides.index', group.slug)} className="underline underline-offset-4">
                                    {t('guide.title')}
                                </Link>
                            </p>
                        </Section>
                        {events.past.length > 0 && (
                            <Section title={t('event.past')}>
                                <EventList group={group.slug} events={events.past} />
                            </Section>
                        )}
                        {group.description.length > 0 && (
                            <Section title={t('group.about')}>
                                <GroupText nodes={group.description} />
                            </Section>
                        )}
                        {group.rules.length > 0 && (
                            <Section title={t('group.rules')}>
                                <GroupText nodes={group.rules} />
                            </Section>
                        )}
                    </div>

                    <aside className="flex flex-col gap-6">
                        {group.links.length > 0 && (
                            <Section title={t('group.links')}>
                                <ul className="flex flex-col gap-1 text-sm">
                                    {group.links.map((link) => (
                                        <li key={link.url}>
                                            <a
                                                href={link.url}
                                                target="_blank"
                                                rel="noopener noreferrer nofollow"
                                                className="underline underline-offset-4"
                                            >
                                                {link.label}
                                            </a>
                                        </li>
                                    ))}
                                </ul>
                            </Section>
                        )}
                        <Section title={t('group.members')}>
                            {members === null ? (
                                <p className="text-muted-foreground text-sm">{t('group.listHidden', { count: memberCount(count) })}</p>
                            ) : members.length === 0 ? (
                                <p className="text-muted-foreground text-sm">{t('group.noMembers')}</p>
                            ) : (
                                <ul className="flex flex-col gap-2 text-sm">
                                    {members.map((member) => (
                                        <li key={member.id} className="flex flex-col gap-1">
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="flex min-w-0 items-center gap-2">
                                                    {member.picture && (
                                                        <img src={member.picture} alt="" className="size-8 shrink-0 rounded-full object-cover" />
                                                    )}
                                                    <span>{member.name}</span>
                                                </span>
                                                {member.role && <span className="text-muted-foreground text-xs">{member.role}</span>}
                                            </div>
                                            {(member.city || member.bio) && (
                                                <p className="text-muted-foreground text-xs break-words">
                                                    {[member.city, member.bio].filter(Boolean).join(' · ')}
                                                </p>
                                            )}
                                            {!member.you && (
                                                <div className="text-muted-foreground flex gap-3 text-xs">
                                                    <button
                                                        type="button"
                                                        className="underline underline-offset-4"
                                                        onClick={() => setReporting(member)}
                                                    >
                                                        {t('group.report')}
                                                        <span className="sr-only"> {member.name}</span>
                                                    </button>
                                                    <button
                                                        type="button"
                                                        className="underline underline-offset-4"
                                                        onClick={() => setBlocking(member)}
                                                    >
                                                        {t('group.block')}
                                                        <span className="sr-only"> {member.name}</span>
                                                    </button>
                                                </div>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Section>
                        {emailLevel !== null && (
                            <Section title={t('email.title')}>
                                <EmailChoice
                                    value={emailLevel}
                                    announcements={announcementEmail}
                                    onChange={(level) => router.put(route('groups.email.update', group.slug), { level }, options)}
                                    onAnnouncements={(on) => router.put(route('groups.email.update', group.slug), { announcements: on }, options)}
                                    newEvents={newEventEmail}
                                    replies={replyEmail}
                                    onNewEvents={(on) => router.put(route('groups.email.update', group.slug), { new_events: on }, options)}
                                    onReplies={(on) => router.put(route('groups.email.update', group.slug), { replies: on }, options)}
                                />
                            </Section>
                        )}
                    </aside>
                </div>

                <footer className="text-muted-foreground flex flex-wrap gap-4 border-t pt-4 text-sm">
                    <button type="button" className="underline underline-offset-4" onClick={() => setReporting('group')}>
                        {t('group.reportThis')}
                    </button>
                    <Link href={route('groups.blocked.index')} className="underline underline-offset-4">
                        {t('group.blockedLink')}
                    </Link>
                    {canLeave && (
                        <button type="button" className="underline underline-offset-4" onClick={() => setLeaving(true)}>
                            {t('group.leave')}
                        </button>
                    )}
                </footer>
            </article>

            {reporting !== null && (
                <ReportDialog
                    title={t('group.reportPerson', { name: reporting === 'group' ? group.name : reporting.name })}
                    action={reporting === 'group' ? route('groups.report', group.slug) : route('groups.members.report', [group.slug, reporting.id])}
                    categories={reportCategories}
                    offerBlock={reporting !== 'group'}
                    onClose={() => setReporting(null)}
                />
            )}
            <ConfirmDialog
                open={blocking !== null}
                title={t('group.blockTitle')}
                description={blocking ? t('group.blockWarning', { name: blocking.name }) : ''}
                confirmLabel={t('group.block')}
                onCancel={() => setBlocking(null)}
                onConfirm={() => {
                    if (blocking) {
                        router.post(route('groups.members.block', [group.slug, blocking.id]), {}, options);
                    }
                    setBlocking(null);
                }}
            />
            <ConfirmDialog
                open={leaving}
                title={t('group.leaveTitle')}
                description={t('group.leaveWarning')}
                confirmLabel={t('group.leaveConfirm')}
                destructive
                onCancel={() => setLeaving(false)}
                onConfirm={() => {
                    setLeaving(false);
                    router.post(route('groups.leave', group.slug));
                }}
            />
        </AppLayout>
    );
}
