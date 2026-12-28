import { type TextNode } from '@/blocks/rich-text';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmailChoice } from '@/components/groups/email-choice';
import { EventList, type EventCard } from '@/components/groups/event-list';
import { Flash } from '@/components/groups/flash';
import { GroupFrame, useTab, type GroupTab } from '@/components/groups/group-frame';
import { GroupPicture } from '@/components/groups/group-picture';
import { GroupText } from '@/components/groups/group-text';
import { MessageList, ScheduledList, type CancelledMessage, type Message, type ScheduledMessage } from '@/components/groups/messages';
import { ReportDialog } from '@/components/groups/report-dialog';
import { NewTopic, TopicList, type PostOptions, type TopicCard } from '@/components/groups/topics';
import { memberCount, type Picture } from '@/components/groups/types';
import { Panel } from '@/components/layout/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import MemberLayout from '@/layouts/member-layout';
import { plural, t, type MessageKey } from '@/lib/i18n';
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
    title: string | null;
    nickname: string | null;
    introduction: string | null;
    tag: string | null;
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
    manage: {
        joinRequests: number | null;
        members: boolean;
        settings: boolean;
        reports: boolean;
        openReports: number;
        moderation: boolean;
        held: number;
    };
    canLeave: boolean;
    leaveWay: 'rejoin' | 'ask' | 'invite';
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
    emailsOff: string[];
    /** For the owner and co-organizers of a group that takes requests: what they chose to be emailed about them. */
    joinRequestMail: 'every' | 'first' | 'none' | null;
    messages: Message[];
    scheduledMessages: ScheduledMessage[];
    cancelledMessages: CancelledMessage[];
    putOff: { from: string; to: string };
    topics: TopicCard[];
    topicOptions: PostOptions;
    pinnedEvents: { uuid: string; title: string; when: string }[];
    canStartTopic: boolean;
    topicPausedNote: string | null;
    announceUrl: string | null;
}

/** A leader or host says whether public pages may name them; until they answer, it is a question. */
function Naming({ slug, answer }: { slug: string; answer: boolean | null }) {
    const choose = (named: boolean) => router.put(route('groups.naming', slug), { named }, { preserveScroll: true });
    const said = t(answer === null ? 'overview.namingUnset' : answer ? 'overview.namingYes' : 'overview.namingNo');

    return (
        // Open until it has been answered.
        <details open={answer === null}>
            <summary className="cursor-pointer py-1 text-sm font-medium">{t('overview.naming', { answer: said })}</summary>
            <div className="mt-2 flex flex-col gap-2">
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
            </div>
        </details>
    );
}

/** One thing on the Manage tab: where it leads, what it is for, and how much waits there. */
function ManageLink({ href, label, about, count = 0 }: { href: string; label: string; about: string; count?: number }) {
    return (
        <li className="py-2.5 first:pt-0 last:pb-0">
            <Link href={href} className="inline-flex min-h-6 items-center gap-2 text-sm font-medium underline underline-offset-4">
                {label}
            </Link>
            {count > 0 && <span className="bg-brand text-brand-foreground ml-2 rounded-full px-1.5 text-xs">{count}</span>}
            <p className="text-muted-foreground text-sm">{about}</p>
        </li>
    );
}

function ManagePanel({ title, children }: { title: string; children: React.ReactNode }) {
    return (
        <Panel title={title} tone="tools">
            <ul className="divide-border divide-y">{children}</ul>
        </Panel>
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
    leaveWay,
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
    emailsOff,
    joinRequestMail,
    messages,
    scheduledMessages,
    cancelledMessages,
    putOff,
    topics,
    topicOptions,
    pinnedEvents,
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
    const asked = useTab(['overview', 'events', 'members', 'manage'] as const);
    const manages = manage.members || manage.settings || manage.reports || manage.joinRequests !== null || announceUrl !== null || editUrl !== null;
    // A part the person has nothing in falls back to the first.
    const tab: GroupTab = asked === 'manage' && !manages ? 'overview' : asked;
    const questions = questionsWaiting ?? 0;
    const joins = manage.joinRequests ?? 0;
    const waiting = [
        {
            key: 'joins',
            count: joins,
            text: plural('overview.joins', joins),
            action: t('overview.read'),
            href: 'groups.applications.index',
        },
        {
            key: 'held',
            count: manage.held,
            text: plural('overview.held', manage.held),
            action: t('overview.review'),
            href: 'groups.moderation.index',
        },
        {
            key: 'reports',
            count: manage.openReports,
            text: plural('overview.reports', manage.openReports),
            action: t('overview.read'),
            href: 'groups.reports.index',
        },
        {
            key: 'questions',
            count: questions,
            text: plural('overview.questions', questions),
            action: t('overview.answer'),
            href: 'groups.questions.index',
        },
    ].filter((row) => row.count > 0);
    const email = (change: Record<string, string | boolean>) => router.put(route('groups.email.update', group.slug), change, options);
    const emailSaid = emailLevel === 'all' ? t('email.all') : emailLevel === 'changes' ? t('email.changes') : t('email.none');
    const linked = 'text-sm underline underline-offset-4';

    return (
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={group.name} />
            <GroupFrame
                current={tab}
                above={
                    <>
                        <Flash />
                        {tab === 'overview' && group.picture && (
                            <GroupPicture
                                picture={group.picture}
                                sizes="(min-width: 1024px) 1100px, 95vw"
                                className="max-h-28 rounded-xl md:max-h-52"
                            />
                        )}
                    </>
                }
            >
                {offeredToYou && (
                    <Panel tone="attention">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <p className="text-sm">{t('group.offer')}</p>
                            <div className="flex gap-2">
                                <Button
                                    size="sm"
                                    onClick={() => router.post(route('groups.ownership.respond', group.slug), { accept: true }, options)}
                                >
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
                    </Panel>
                )}

                {tab === 'overview' && (
                    <>
                        <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_19rem]">
                            <div className="flex min-w-0 flex-col gap-5">
                                {waiting.length > 0 && (
                                    <Panel tone="attention" title={t('overview.waiting')}>
                                        <ul className="divide-attention-border divide-y">
                                            {waiting.map((row) => (
                                                <li key={row.key} className="flex items-center justify-between gap-3 py-2 first:pt-0 last:pb-0">
                                                    <span className="min-w-0 text-sm">{row.text}</span>
                                                    <Button variant="outline" size="sm" asChild>
                                                        <Link href={route(row.href, group.slug)}>
                                                            {row.action}
                                                            <span className="sr-only">: {row.text}</span>
                                                        </Link>
                                                    </Button>
                                                </li>
                                            ))}
                                        </ul>
                                    </Panel>
                                )}
                                {pinnedEvents.length > 0 && (
                                    <Panel title={t('event.pinnedTitle')}>
                                        <ul className="flex flex-col gap-2 text-sm">
                                            {pinnedEvents.map((pinned) => (
                                                <li key={pinned.uuid}>
                                                    <Link href={route('groups.events.show', [group.slug, pinned.uuid])} className={linked}>
                                                        {pinned.title}
                                                    </Link>
                                                    <span className="text-muted-foreground"> · {pinned.when}</span>
                                                </li>
                                            ))}
                                        </ul>
                                    </Panel>
                                )}
                                <Panel title={t('event.upcoming')}>
                                    {events.upcoming.length > 0 ? (
                                        <EventList group={group.slug} events={events.upcoming.slice(0, 3)} />
                                    ) : (
                                        <p className="text-muted-foreground text-sm">{t('event.noneUpcoming')}</p>
                                    )}
                                    <p className="mt-3">
                                        <Link href={route('groups.show', { group: group.slug, tab: 'events' })} className={linked}>
                                            {t('overview.allEvents')}
                                        </Link>
                                        {' · '}
                                        <Link href={route('groups.activity', group.slug)} className={linked}>
                                            {t('activity.title')}
                                        </Link>
                                    </p>
                                </Panel>
                                <Panel title={t('topic.conversations')}>
                                    <div className="flex flex-col gap-3">
                                        {topicPausedNote && <p className="text-sm">{topicPausedNote}</p>}
                                        {topics.length > 0 ? (
                                            <TopicList group={group.slug} topics={topics} />
                                        ) : (
                                            <p className="text-muted-foreground text-sm">{t('topic.none')}</p>
                                        )}
                                        {canStartTopic && <NewTopic group={group.slug} options={topicOptions} />}
                                        <p>
                                            <Link href={route('groups.topics.index', group.slug)} className={linked}>
                                                {t('topic.all')}
                                            </Link>
                                        </p>
                                    </div>
                                </Panel>
                                <Panel title={t('group.about')}>
                                    <div className="flex flex-col gap-3">
                                        {group.summary && <p className="text-sm">{group.summary}</p>}
                                        {group.description.length > 0 && <GroupText nodes={group.description} />}
                                        <p className="text-muted-foreground text-sm">
                                            {t('form.visibility')}: {t(`form.visibility.${visibility}` as MessageKey)}.{' '}
                                            <Link href={publicUrl} className="underline underline-offset-4">
                                                {t('public.seePage')}
                                            </Link>
                                        </p>
                                    </div>
                                </Panel>
                                {group.rules.length > 0 && (
                                    <Panel title={t('group.rules')}>
                                        <GroupText nodes={group.rules} />
                                    </Panel>
                                )}
                            </div>

                            <aside className="flex min-w-0 flex-col gap-5">
                                {(scheduledMessages.length > 0 || cancelledMessages.length > 0) && (
                                    <Panel title={t('message.scheduled')}>
                                        <ScheduledList
                                            group={group.slug}
                                            messages={scheduledMessages}
                                            cancelled={cancelledMessages}
                                            putOff={putOff}
                                        />
                                    </Panel>
                                )}
                                {messages.length > 0 && (
                                    <Panel title={t('message.announcements')}>
                                        <MessageList group={group.slug} messages={messages.slice(0, 1)} categories={reportCategories} />
                                        {messages.length > 1 && (
                                            <details className="mt-3 text-sm">
                                                <summary className="cursor-pointer">{t('overview.earlier', { count: messages.length - 1 })}</summary>
                                                <div className="mt-3">
                                                    <MessageList group={group.slug} messages={messages.slice(1)} categories={reportCategories} />
                                                </div>
                                            </details>
                                        )}
                                    </Panel>
                                )}
                                {group.welcome.length > 0 && (
                                    <Panel title={t('overview.welcome')}>
                                        <GroupText nodes={group.welcome} />
                                    </Panel>
                                )}
                                {(emailLevel !== null || naming) && (
                                    <Panel title={t('overview.settings')}>
                                        <div className="flex flex-col gap-2">
                                            {emailLevel !== null && (
                                                <details>
                                                    <summary className="cursor-pointer py-1 text-sm font-medium">
                                                        {t('overview.email', { level: emailSaid })}
                                                    </summary>
                                                    <div className="mt-3">
                                                        <EmailChoice
                                                            value={emailLevel}
                                                            announcements={announcementEmail}
                                                            onChange={(level) => email({ level })}
                                                            onAnnouncements={(on) => email({ announcements: on })}
                                                            newEvents={newEventEmail}
                                                            replies={replyEmail}
                                                            off={emailsOff}
                                                            onNewEvents={(on) => email({ new_events: on })}
                                                            onReplies={(on) => email({ replies: on })}
                                                        />
                                                        {joinRequestMail !== null && (
                                                            <fieldset className="mt-3 grid gap-2">
                                                                <legend className="mb-1 text-sm font-medium">{t('joinMail.title')}</legend>
                                                                {(['every', 'first', 'none'] as const).map((choice) => (
                                                                    <label key={choice} className="flex items-center gap-2 text-sm">
                                                                        <input
                                                                            type="radio"
                                                                            name="join-request-mail"
                                                                            checked={joinRequestMail === choice}
                                                                            onChange={() => email({ join_requests: choice })}
                                                                        />
                                                                        {t(`joinMail.${choice}`)}
                                                                    </label>
                                                                ))}
                                                                <p className="text-muted-foreground text-sm">{t('joinMail.help')}</p>
                                                            </fieldset>
                                                        )}
                                                    </div>
                                                </details>
                                            )}
                                            {naming && <Naming slug={group.slug} answer={naming.answer} />}
                                            {emailLevel !== null && (
                                                <Link className={linked} href={route('groups.profile.edit', group.slug)}>
                                                    {t('profile.link')}
                                                </Link>
                                            )}
                                        </div>
                                    </Panel>
                                )}
                                {group.links.length > 0 && (
                                    <Panel title={t('group.links')}>
                                        <ul className="flex flex-col gap-1 text-sm">
                                            {group.links.map((link) => (
                                                <li key={link.url}>
                                                    <a
                                                        href={link.url}
                                                        target="_blank"
                                                        rel="noopener noreferrer nofollow"
                                                        className="inline-block min-w-6 break-words underline underline-offset-4"
                                                    >
                                                        {link.label}
                                                    </a>
                                                </li>
                                            ))}
                                        </ul>
                                    </Panel>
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
                                <button
                                    type="button"
                                    className="underline underline-offset-4"
                                    onClick={() => (leaveWay === 'rejoin' ? router.post(route('groups.leave', group.slug)) : setLeaving(true))}
                                >
                                    {t('group.leave')}
                                </button>
                            )}
                        </footer>
                    </>
                )}

                {tab === 'events' && (
                    <>
                        <Panel
                            title={t('event.upcoming')}
                            actions={
                                role && (
                                    <Link href={route('groups.calendar.index')} className={linked}>
                                        {t('calendar.title')}
                                    </Link>
                                )
                            }
                        >
                            {events.upcoming.length > 0 ? (
                                <EventList group={group.slug} events={events.upcoming} />
                            ) : (
                                <p className="text-muted-foreground text-sm">{t('event.noneUpcoming')}</p>
                            )}
                        </Panel>
                        {events.past.length > 0 && (
                            <Panel title={t('event.past')}>
                                <EventList group={group.slug} events={events.past} />
                            </Panel>
                        )}
                    </>
                )}

                {tab === 'members' && (
                    <Panel
                        title={t('group.members')}
                        actions={
                            manage.members && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={route('groups.members.index', group.slug)}>{t('manage.memberAdmin')}</Link>
                                </Button>
                            )
                        }
                    >
                        {members === null ? (
                            <p className="text-muted-foreground text-sm">{t('group.listHidden', { count: memberCount(count) })}</p>
                        ) : members.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{t('group.noMembers')}</p>
                        ) : (
                            <ul className="divide-border divide-y text-sm">
                                {members.map((member) => (
                                    <li key={member.id} className="flex flex-col gap-1 py-3 first:pt-0 last:pb-0">
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="flex min-w-0 items-center gap-2">
                                                {member.picture && (
                                                    <img src={member.picture} alt="" className="size-8 shrink-0 rounded-full object-cover" />
                                                )}
                                                <span className="font-medium break-words">
                                                    {member.name}
                                                    {member.nickname && (
                                                        <span className="text-muted-foreground font-normal">
                                                            {' '}
                                                            {t('profile.knownAs', { nickname: member.nickname })}
                                                        </span>
                                                    )}
                                                </span>
                                            </span>
                                            {(member.title || member.role) && (
                                                <span className="text-muted-foreground text-xs">
                                                    {[member.title, member.role].filter(Boolean).join(' · ')}
                                                </span>
                                            )}
                                        </div>
                                        {member.tag && (
                                            <p>
                                                <Badge variant="outline">{member.tag}</Badge>
                                            </p>
                                        )}
                                        {member.introduction && <p className="text-xs break-words whitespace-pre-line">{member.introduction}</p>}
                                        {(member.city || member.bio) && (
                                            <p className="text-muted-foreground text-xs break-words">
                                                {[member.city, member.bio].filter(Boolean).join(' · ')}
                                            </p>
                                        )}
                                        {!member.you && (
                                            <div className="text-muted-foreground flex gap-3 text-xs">
                                                <button type="button" className="underline underline-offset-4" onClick={() => setReporting(member)}>
                                                    {t('group.report')}
                                                    <span className="sr-only"> {member.name}</span>
                                                </button>
                                                <button type="button" className="underline underline-offset-4" onClick={() => setBlocking(member)}>
                                                    {t('group.block')}
                                                    <span className="sr-only"> {member.name}</span>
                                                </button>
                                            </div>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                )}

                {tab === 'manage' && (
                    <div className="grid items-start gap-5 md:grid-cols-2">
                        <ManagePanel title={t('manage.people')}>
                            {inviteUrl && <ManageLink href={inviteUrl} label={t('group.invite')} about={t('manage.peopleInvite')} />}
                            {manage.members && (
                                <ManageLink
                                    href={route('groups.members.index', group.slug)}
                                    label={t('group.members')}
                                    about={t('manage.peopleMembers')}
                                />
                            )}
                            {manage.joinRequests !== null && (
                                <ManageLink
                                    href={route('groups.applications.index', group.slug)}
                                    label={t('applications.link')}
                                    about={t('applications.about')}
                                    count={manage.joinRequests}
                                />
                            )}
                            {questionsWaiting !== null && (
                                <ManageLink
                                    href={route('groups.questions.index', group.slug)}
                                    label={t('questions.breadcrumb')}
                                    about={t('manage.peopleQuestions')}
                                    count={questionsWaiting}
                                />
                            )}
                        </ManagePanel>
                        {announceUrl && (
                            <ManagePanel title={t('manage.communication')}>
                                <ManageLink href={announceUrl} label={t('message.write')} about={t('manage.communicationAnnounce')} />
                            </ManagePanel>
                        )}
                        {scheduleUrl && (
                            <ManagePanel title={t('manage.events')}>
                                <ManageLink href={scheduleUrl} label={t('event.schedule')} about={t('manage.eventsSchedule')} />
                            </ManagePanel>
                        )}
                        {(manage.reports || manage.moderation) && (
                            <ManagePanel title={t('manage.safety')}>
                                {manage.reports && (
                                    <ManageLink
                                        href={route('groups.reports.index', group.slug)}
                                        label={t('group.reports')}
                                        about={t('manage.safetyReports')}
                                        count={manage.openReports}
                                    />
                                )}
                                {manage.moderation && (
                                    <ManageLink
                                        href={route('groups.moderation.index', group.slug)}
                                        label={t('mod.button')}
                                        about={t('manage.safetyModeration')}
                                        count={manage.held}
                                    />
                                )}
                            </ManagePanel>
                        )}
                        <ManagePanel title={t('manage.learn')}>
                            <ManageLink href={route('lead.index')} label={t('manage.learnGuides')} about={t('manage.learnAbout')} />
                        </ManagePanel>
                        <ManagePanel title={t('manage.page')}>
                            {manage.settings && (
                                <ManageLink href={route('groups.settings.edit', group.slug)} label={t('group.edit')} about={t('manage.pageEdit')} />
                            )}
                            <ManageLink href={publicUrl} label={t('public.seePage')} about={t('manage.pagePublic')} />
                            {editUrl && <ManageLink href={editUrl} label={t('group.administer')} about={t('manage.pageAdminister')} />}
                        </ManagePanel>
                    </div>
                )}
            </GroupFrame>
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
                description={leaveWay === 'ask' ? t('group.leaveWarningAsk') : t('group.leaveWarning')}
                confirmLabel={t('group.leaveConfirm')}
                destructive
                onCancel={() => setLeaving(false)}
                onConfirm={() => {
                    setLeaving(false);
                    router.post(route('groups.leave', group.slug));
                }}
            />
        </MemberLayout>
    );
}
