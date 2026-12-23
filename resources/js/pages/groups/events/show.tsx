import { type TextNode } from '@/blocks/rich-text';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { AttendanceNote, type AttendanceNoteData } from '@/components/groups/attendance-note';
import { EventCover, GoodToKnow, PictureManager, type Details, type Picture } from '@/components/groups/event-details';
import { EventFeedback, type FeedbackData } from '@/components/groups/event-feedback';
import { EventInvites, type Invites } from '@/components/groups/event-invites';
import { EventBadges, type EventCard } from '@/components/groups/event-list';
import { SaveTemplate } from '@/components/groups/event-templates';
import { EventWeather, type Weather } from '@/components/groups/event-weather';
import { Flash } from '@/components/groups/flash';
import { useTab } from '@/components/groups/group-frame';
import { GroupText } from '@/components/groups/group-text';
import { HostManager, MyHosting, type MyPart, type Staff } from '@/components/groups/hosting';
import { MessageList, type Message } from '@/components/groups/messages';
import { AddPhoto, Photo, PhotoGrid } from '@/components/groups/photos';
import { ReportDialog } from '@/components/groups/report-dialog';
import { RsvpSection, type Rsvp } from '@/components/groups/rsvp';
import { NewTopic, TopicList, type PostOptions, type TopicCard } from '@/components/groups/topics';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Panel } from '@/components/layout/panel';
import { TabNav } from '@/components/layout/tab-nav';
import { Button } from '@/components/ui/button';
import MemberLayout from '@/layouts/member-layout';
import { t, type MessageKey } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface ShowEventProps {
    group: { name: string; slug: string };
    event: EventCard & {
        description: string | null;
        descriptionNodes: TextNode[] | null;
        address: string | null;
        joinUrl: string | null;
        joinSite: string | null;
        signupUrl: string | null;
        signupSite: string | null;
        locationHidden: boolean;
        locationTold: boolean;
        public: boolean;
        takenDown: boolean;
    };
    calendarUrl: string | null;
    /** The page people outside the group see, for a public event. */
    publicUrl: string | null;
    picture: Picture | null;
    details: Details;
    canReport: boolean;
    saved: boolean | null;
    canManage: boolean;
    canDuplicate: boolean;
    canPostpone: boolean;
    pin: { pinned: boolean; can: boolean };
    canSaveTemplate: boolean;
    canEndSeries: boolean;
    hosts: string[];
    myPart: MyPart | null;
    staff: Staff | null;
    attended: string[] | null;
    checkInUrl: string | null;
    rsvp: Rsvp;
    inviteOnly: boolean;
    invites: Invites | null;
    series: {
        frequency: 'weekly' | 'fortnightly' | 'monthly_date' | 'monthly_weekday';
        until: string | null;
        ended: boolean;
        others: { uuid: string; when: string; cancelled: boolean }[];
    } | null;
    messages: Message[];
    conversation: { topics: TopicCard[]; canPost: boolean; pausedNote: string | null; options: PostOptions } | null;
    album: { photos: Photo[]; maxBytes: number; more: boolean; canAdd: boolean; pausedNote: string | null } | null;
    messageUrl: string | null;
    followUpUrl: string | null;
    reportCategories: Record<string, string>;
    weather: Weather | null;
    feedback: FeedbackData | null;
    attendanceNote: AttendanceNoteData | null;
    printUrls: { flyer: string | null; sheet: string | null; export: string | null };
}

export default function ShowEvent(props: ShowEventProps) {
    const {
        group,
        event,
        calendarUrl,
        publicUrl,
        picture,
        details,
        canReport,
        saved,
        canManage,
        canDuplicate,
        canEndSeries,
        hosts,
        myPart,
        staff,
        attended,
        checkInUrl,
    } = props;
    const {
        rsvp,
        inviteOnly,
        invites,
        series,
        messages,
        conversation,
        album,
        messageUrl,
        followUpUrl,
        reportCategories,
        canPostpone,
        canSaveTemplate,
        pin,
    } = props;
    const { weather, feedback, attendanceNote, printUrls } = props;
    const [asking, setAsking] = useState<'cancel' | 'delete' | 'end' | 'postpone' | null>(null);
    const [reporting, setReporting] = useState(false);
    const at = [group.slug, event.uuid];

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
        { title: event.title, href: `/groups/${group.slug}/events/${event.uuid}` },
    ];

    const roster = rsvp.roster;
    const has = {
        going: rsvp.goingCount !== null || rsvp.capacity !== null || rsvp.names !== null || roster !== null || attended !== null,
        talk: conversation !== null,
        photos: album !== null && (album.photos.length > 0 || album.canAdd || album.pausedNote !== null),
        run:
            canManage ||
            canDuplicate ||
            canSaveTemplate ||
            staff !== null ||
            invites !== null ||
            checkInUrl !== null ||
            messageUrl !== null ||
            followUpUrl !== null ||
            printUrls.flyer !== null ||
            printUrls.sheet !== null ||
            printUrls.export !== null,
    };
    const parts = (['details', 'going', 'talk', 'photos', 'run'] as const).filter((part) => part === 'details' || has[part]);
    const tab = useTab(parts);
    const partLabel = {
        details: t('tabs.details'),
        going: t('tabs.going'),
        talk: t('tabs.talk'),
        photos: t('photo.title'),
        run: t('tabs.run'),
    };
    const linked = 'underline underline-offset-4';

    return (
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={event.title} />
            <PageBody className="gap-4 md:gap-5">
                <Flash />
                {picture && <EventCover picture={picture} className="max-h-28 w-full rounded-xl object-cover md:max-h-52" />}
                <div className="flex flex-col gap-1.5">
                    <PageHeader title={event.title} badge={<EventBadges event={event} />}>
                        {checkInUrl && (
                            <Button asChild>
                                <Link href={checkInUrl}>{t('checkin.open')}</Link>
                            </Button>
                        )}
                    </PageHeader>
                    <p>
                        {event.when} <span className="text-muted-foreground text-sm">({t('event.pacific')})</span>
                    </p>
                    {event.place && (
                        <p className="text-sm">
                            {event.place}
                            {event.address && <span className="text-muted-foreground"> · {event.address}</span>}
                        </p>
                    )}
                    {details.point && (
                        <p className="text-sm">
                            <a
                                href={`https://www.openstreetmap.org/?mlat=${details.point[0]}&mlon=${details.point[1]}#map=17/${details.point[0]}/${details.point[1]}`}
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                {t('event.mapLink')}
                            </a>
                        </p>
                    )}
                    {details.inPerson && details.online && <p className="text-sm">{t('event.hybrid')}</p>}
                    {hosts.length > 0 && <p className="text-sm">{t('host.hostedBy', { names: hosts.join(', ') })}</p>}
                    {(calendarUrl || publicUrl || saved !== null || pin.can) && (
                        <p className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                            {calendarUrl && (
                                // A file to download, so a plain link rather than a visit within the site.
                                <a href={calendarUrl} className={linked}>
                                    {t('calendar.add')}
                                </a>
                            )}
                            {saved !== null && (
                                <button
                                    type="button"
                                    className={linked}
                                    onClick={() =>
                                        saved
                                            ? router.delete(route('groups.events.unsave', [group.slug, event.uuid]), { preserveScroll: true })
                                            : router.post(route('groups.events.save', [group.slug, event.uuid]), {}, { preserveScroll: true })
                                    }
                                >
                                    {saved ? t('saved.remove') : t('saved.save')}
                                </button>
                            )}
                            {pin.can && (
                                <button
                                    type="button"
                                    className={linked}
                                    onClick={() =>
                                        router.put(
                                            route('groups.events.pin', [group.slug, event.uuid]),
                                            { pinned: !pin.pinned },
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    {pin.pinned ? t('event.unpin') : t('event.pin')}
                                </button>
                            )}
                            {publicUrl && (
                                <Link href={publicUrl} className={linked}>
                                    {t('publicEvent.seePage')}
                                </Link>
                            )}
                        </p>
                    )}
                    {series && (
                        <p className="text-muted-foreground text-sm">
                            {t(
                                {
                                    weekly: 'series.saysWeekly',
                                    fortnightly: 'series.saysFortnightly',
                                    monthly_date: 'series.saysMonthlyDate',
                                    monthly_weekday: 'series.saysMonthlyWeekday',
                                }[series.frequency] as MessageKey,
                            )}{' '}
                            {series.ended ? t('series.ended') : series.until !== null && t('series.lastBy', { date: series.until })}
                        </p>
                    )}
                </div>

                {canManage && event.takenDown && event.public && <p className="text-destructive text-sm">{t('event.takenDown')}</p>}
                {event.postponed && canManage && <p className="text-sm">{t('event.postponedHelp')}</p>}
                {myPart && <MyHosting group={group.slug} uuid={event.uuid} part={myPart} />}
                {event.locationHidden && !event.locationTold && rsvp.canAnswer && <p className="text-sm">{t('event.addressLater')}</p>}
                {event.locationHidden && canManage && <p className="text-muted-foreground text-sm">{t('event.addressForGoing')}</p>}

                {/* Keyed on the guests so that what was saved is what the boxes show. */}
                <RsvpSection
                    key={rsvp.guests.join('|')}
                    part="answer"
                    group={group.slug}
                    uuid={event.uuid}
                    rsvp={rsvp}
                    adultsOnly={details.ages === 'adults'}
                />

                {parts.length > 1 && (
                    <TabNav
                        inPlace
                        label={t('tabs.event')}
                        tabs={parts.map((part) => ({
                            label: partLabel[part],
                            href: String(
                                route(
                                    'groups.events.show',
                                    part === 'details' ? { group: group.slug, uuid: event.uuid } : { group: group.slug, uuid: event.uuid, tab: part },
                                ),
                            ),
                            current: part === tab,
                            count: part === 'going' ? (roster?.requested.length ?? 0) : 0,
                        }))}
                    />
                )}

                {tab === 'details' && (
                    <>
                        {(event.address || event.joinUrl || event.description || event.signupUrl || details.topics.length > 0) && (
                            <Panel>
                                <div className="flex flex-col gap-4">
                                    {event.description && (
                                        <section className="flex flex-col gap-1">
                                            <h2 className="text-base font-semibold">{t('event.about')}</h2>
                                            {event.descriptionNodes ? (
                                                <GroupText nodes={event.descriptionNodes} />
                                            ) : (
                                                <p className="break-words whitespace-pre-line">{event.description}</p>
                                            )}
                                        </section>
                                    )}
                                    {(event.place || event.address) && (
                                        <section className="flex flex-col gap-1">
                                            <h2 className="text-base font-semibold">{t('event.where')}</h2>
                                            {event.place && <p>{event.place}</p>}
                                            {event.address && <p className="text-muted-foreground text-sm">{event.address}</p>}
                                        </section>
                                    )}
                                    {event.joinUrl && (
                                        <section className="flex flex-col gap-1">
                                            <h2 className="text-base font-semibold">{t('event.online')}</h2>
                                            <a href={event.joinUrl} target="_blank" rel="noopener noreferrer nofollow" className={linked}>
                                                {t('event.openLink', { site: event.joinSite ?? '' })}
                                            </a>
                                            <p className="text-muted-foreground text-sm">{t('event.linkRecorded')}</p>
                                        </section>
                                    )}
                                    {event.signupUrl && (
                                        <section className="flex flex-col gap-1">
                                            <h2 className="text-base font-semibold">{t('event.signupElsewhere')}</h2>
                                            <a href={event.signupUrl} target="_blank" rel="noopener noreferrer nofollow" className={linked}>
                                                {t('event.signupOpen', { site: event.signupSite ?? '' })}
                                            </a>
                                            <p className="text-muted-foreground text-sm">{t('event.signupNote')}</p>
                                        </section>
                                    )}
                                    {details.topics.length > 0 && <p className="text-muted-foreground text-sm">{details.topics.join(', ')}</p>}
                                </div>
                            </Panel>
                        )}
                        {attendanceNote && <AttendanceNote key={`note-${event.uuid}`} at={at} note={attendanceNote} />}
                        {/* Keyed on the event so that one date's words are not shown under another. */}
                        {feedback && <EventFeedback key={event.uuid} at={at} feedback={feedback} categories={reportCategories} />}
                        {messages.length > 0 && (
                            <Panel title={t('message.fromLeaders')}>
                                <MessageList group={group.slug} messages={messages} categories={reportCategories} />
                            </Panel>
                        )}
                        <GoodToKnow details={details} />
                        {weather && <EventWeather weather={weather} />}
                        {series && series.others.length > 0 && (
                            <Panel title={t('series.otherDates')}>
                                <ul className="flex flex-col gap-1 text-sm">
                                    {series.others.map((other) => (
                                        <li key={other.uuid}>
                                            <Link href={route('groups.events.show', [group.slug, other.uuid])} className={linked}>
                                                {other.when}
                                            </Link>
                                            {other.cancelled && <span className="text-muted-foreground"> · {t('event.cancelled')}</span>}
                                        </li>
                                    ))}
                                </ul>
                            </Panel>
                        )}
                    </>
                )}

                {tab === 'going' && (
                    <Panel>
                        <div className="flex flex-col gap-4">
                            <RsvpSection part="people" group={group.slug} uuid={event.uuid} rsvp={rsvp} adultsOnly={details.ages === 'adults'} />
                            {attended !== null && (
                                <section className="flex flex-col gap-1">
                                    <h2 className="text-lg font-medium">{t('checkin.cameTitle')}</h2>
                                    <p className="text-sm">{t('checkin.count', { count: attended.length })}</p>
                                    {attended.length > 0 && (
                                        <ul className="flex flex-col gap-1 text-sm">
                                            {attended.map((name, index) => (
                                                <li key={`${name}-${index}`}>{name}</li>
                                            ))}
                                        </ul>
                                    )}
                                </section>
                            )}
                        </div>
                    </Panel>
                )}

                {tab === 'talk' && conversation && (
                    <Panel title={t('topic.eventConversation')}>
                        <div className="flex flex-col gap-3">
                            {conversation.topics.length > 0 ? (
                                <TopicList group={group.slug} topics={conversation.topics} />
                            ) : (
                                <p className="text-muted-foreground text-sm">{t('topic.none')}</p>
                            )}
                            {conversation.canPost && (
                                <NewTopic key={event.uuid} group={group.slug} event={event.uuid} options={conversation.options} />
                            )}
                            {conversation.pausedNote && <p className="text-muted-foreground text-sm">{conversation.pausedNote}</p>}
                        </div>
                    </Panel>
                )}

                {tab === 'photos' && album && (
                    <Panel title={t('photo.title')}>
                        <div className="flex flex-col gap-3">
                            {album.photos.length > 0 && <PhotoGrid group={group.slug} photos={album.photos} categories={reportCategories} />}
                            {album.more && (
                                <p className="text-sm">
                                    <Link href={route('groups.photos.index', group.slug)} className={linked}>
                                        {t('photo.all')}
                                    </Link>
                                </p>
                            )}
                            {album.canAdd && <AddPhoto key={event.uuid} group={group.slug} event={event.uuid} maxBytes={album.maxBytes} />}
                            {album.pausedNote && <p className="text-muted-foreground text-sm">{album.pausedNote}</p>}
                        </div>
                    </Panel>
                )}

                {tab === 'run' && (
                    <>
                        <Panel tone="tools" title={t('tabs.run')}>
                            <div className="flex flex-col gap-3">
                                <div className="flex flex-wrap gap-2">
                                    {canManage && (
                                        <Button variant="outline" size="sm" asChild>
                                            <Link href={route('groups.events.edit', at)}>{t('event.edit')}</Link>
                                        </Button>
                                    )}
                                    {canDuplicate && (
                                        <Button variant="outline" size="sm" asChild>
                                            <Link href={route('groups.events.create', { group: group.slug, from: event.uuid })}>
                                                {t('series.duplicate')}
                                            </Link>
                                        </Button>
                                    )}
                                    {messageUrl && (
                                        <Button variant="outline" size="sm" asChild>
                                            <Link href={messageUrl}>{t('message.writeEvent')}</Link>
                                        </Button>
                                    )}
                                    {followUpUrl && (
                                        <Button variant="outline" size="sm" asChild>
                                            <Link href={followUpUrl}>{t('message.followUp')}</Link>
                                        </Button>
                                    )}
                                    {printUrls.flyer && (
                                        <Button variant="outline" size="sm" asChild>
                                            <Link href={printUrls.flyer}>{t('print.flyer')}</Link>
                                        </Button>
                                    )}
                                    {printUrls.sheet && (
                                        <Button variant="outline" size="sm" asChild>
                                            <Link href={printUrls.sheet}>{t('print.sheet')}</Link>
                                        </Button>
                                    )}
                                    {printUrls.export && (
                                        // A file to download, so a plain link rather than a visit within the site.
                                        <Button variant="outline" size="sm" asChild>
                                            <a href={printUrls.export}>{t('export.event')}</a>
                                        </Button>
                                    )}
                                </div>
                                {printUrls.export && <p className="text-muted-foreground text-xs">{t('export.care')}</p>}
                                {invites && <EventInvites group={group.slug} uuid={event.uuid} invites={invites} inviteOnly={inviteOnly} />}
                                {canSaveTemplate && <SaveTemplate group={group.slug} uuid={event.uuid} title={event.title} />}
                                {canManage && (
                                    <PictureManager group={group.slug} uuid={event.uuid} has={picture !== null} repeating={series !== null} />
                                )}
                            </div>
                        </Panel>
                        {staff && (
                            <Panel>
                                <HostManager group={group.slug} uuid={event.uuid} staff={staff} repeating={series !== null && !series.ended} />
                            </Panel>
                        )}
                        {canManage && (
                            <Panel tone="danger" title={t('tabs.takeBack')}>
                                <div className="flex flex-wrap gap-2">
                                    {canPostpone && (
                                        <Button variant="outline" size="sm" onClick={() => setAsking('postpone')}>
                                            {t('event.postpone')}
                                        </Button>
                                    )}
                                    {event.draft ? (
                                        <Button variant="destructiveOutline" size="sm" onClick={() => setAsking('delete')}>
                                            {t('event.delete')}
                                        </Button>
                                    ) : event.cancelled ? (
                                        <Button variant="outline" size="sm" onClick={() => router.delete(route('groups.events.restore', at))}>
                                            {t('event.restore')}
                                        </Button>
                                    ) : (
                                        <Button variant="destructiveOutline" size="sm" onClick={() => setAsking('cancel')}>
                                            {t(series ? 'series.cancelDate' : 'event.cancel')}
                                        </Button>
                                    )}
                                    {series && !series.ended && canEndSeries && (
                                        <Button variant="destructiveOutline" size="sm" onClick={() => setAsking('end')}>
                                            {t('series.end')}
                                        </Button>
                                    )}
                                </div>
                            </Panel>
                        )}
                    </>
                )}

                <p className="text-muted-foreground border-t pt-3 text-sm">
                    {t(event.public ? 'event.seenPublic' : inviteOnly ? 'event.seenInvited' : 'event.seenGroup')}
                </p>
                {canReport && (
                    <div>
                        <Button variant="ghost" size="sm" onClick={() => setReporting(true)}>
                            {t('event.report')}
                        </Button>
                    </div>
                )}
            </PageBody>

            {reporting && (
                <ReportDialog
                    title={t('event.reportTitle', { title: event.title })}
                    action={route('groups.events.report', at)}
                    categories={reportCategories}
                    hides={!canManage}
                    onClose={() => setReporting(false)}
                />
            )}

            <ConfirmDialog
                open={asking === 'cancel'}
                title={t('event.cancelTitle')}
                description={t('event.cancelWarning', { title: event.title })}
                confirmLabel={t('event.cancel')}
                destructive
                onCancel={() => setAsking(null)}
                onConfirm={() => {
                    setAsking(null);
                    router.post(route('groups.events.cancel', at));
                }}
            />
            <ConfirmDialog
                open={asking === 'postpone'}
                title={t('event.postponeTitle')}
                description={t('event.postponeWarning', { title: event.title })}
                confirmLabel={t('event.postpone')}
                onCancel={() => setAsking(null)}
                onConfirm={() => {
                    setAsking(null);
                    router.post(route('groups.events.postpone', at));
                }}
            />
            <ConfirmDialog
                open={asking === 'end'}
                title={t('series.endTitle')}
                description={t('series.endWarning', { title: event.title })}
                confirmLabel={t('series.end')}
                destructive
                onCancel={() => setAsking(null)}
                onConfirm={() => {
                    setAsking(null);
                    router.post(route('groups.events.end-series', at));
                }}
            />
            <ConfirmDialog
                open={asking === 'delete'}
                title={t('event.deleteTitle')}
                description={t('event.deleteWarning', { title: event.title })}
                confirmLabel={t('event.delete')}
                destructive
                onCancel={() => setAsking(null)}
                onConfirm={() => {
                    setAsking(null);
                    router.delete(route('groups.events.destroy', at));
                }}
            />
        </MemberLayout>
    );
}
