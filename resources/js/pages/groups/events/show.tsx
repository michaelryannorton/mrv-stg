import { ConfirmDialog } from '@/components/confirm-dialog';
import { EventCover, GoodToKnow, PictureManager, type Details, type Picture } from '@/components/groups/event-details';
import { EventFeedback, type FeedbackData } from '@/components/groups/event-feedback';
import { EventInvites, type Invites } from '@/components/groups/event-invites';
import { EventBadges, type EventCard } from '@/components/groups/event-list';
import { SaveTemplate } from '@/components/groups/event-templates';
import { EventWeather, type Weather } from '@/components/groups/event-weather';
import { Flash } from '@/components/groups/flash';
import { HostManager, MyHosting, type MyPart, type Staff } from '@/components/groups/hosting';
import { MessageList, type Message } from '@/components/groups/messages';
import { AddPhoto, Photo, PhotoGrid } from '@/components/groups/photos';
import { ReportDialog } from '@/components/groups/report-dialog';
import { RsvpSection, type Rsvp } from '@/components/groups/rsvp';
import { NewTopic, TopicList, type TopicCard } from '@/components/groups/topics';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { t, type MessageKey } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface ShowEventProps {
    group: { name: string; slug: string };
    event: EventCard & {
        description: string | null;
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
    canManage: boolean;
    canDuplicate: boolean;
    canPostpone: boolean;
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
    conversation: { topics: TopicCard[]; canPost: boolean; pausedNote: string | null } | null;
    album: { photos: Photo[]; maxBytes: number; more: boolean; canAdd: boolean; pausedNote: string | null } | null;
    messageUrl: string | null;
    reportCategories: Record<string, string>;
    weather: Weather | null;
    feedback: FeedbackData | null;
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
        canManage,
        canDuplicate,
        canEndSeries,
        hosts,
        myPart,
        staff,
        attended,
        checkInUrl,
    } = props;
    const { rsvp, inviteOnly, invites, series, messages, conversation, album, messageUrl, reportCategories, canPostpone, canSaveTemplate } = props;
    const { weather, feedback, printUrls } = props;
    const [asking, setAsking] = useState<'cancel' | 'delete' | 'end' | 'postpone' | null>(null);
    const [reporting, setReporting] = useState(false);
    const at = [group.slug, event.uuid];

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
        { title: event.title, href: `/groups/${group.slug}/events/${event.uuid}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={event.title} />
            <article className="flex w-full max-w-3xl flex-col gap-5 p-4">
                <Flash />
                {picture && <EventCover picture={picture} />}
                <header className="flex flex-col gap-2">
                    <div className="flex flex-wrap items-center gap-2">
                        <h1 className="text-2xl font-semibold">{event.title}</h1>
                        <EventBadges event={event} />
                    </div>
                    <p>{event.when}</p>
                    <p className="text-muted-foreground text-sm">{t('event.pacific')}</p>
                    {publicUrl && (
                        <p className="text-sm">
                            <Link href={publicUrl} className="underline underline-offset-4">
                                {t('publicEvent.seePage')}
                            </Link>
                        </p>
                    )}
                    {calendarUrl && (
                        // A file to download, so a plain link rather than a visit within the site.
                        <p className="text-sm">
                            <a href={calendarUrl} className="underline underline-offset-4">
                                {t('calendar.add')}
                            </a>
                        </p>
                    )}
                    {series && (
                        <p className="text-sm">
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
                    {details.inPerson && details.online && <p className="text-sm">{t('event.hybrid')}</p>}
                    {details.topics.length > 0 && <p className="text-muted-foreground text-sm">{details.topics.join(', ')}</p>}
                    {hosts.length > 0 && <p className="text-sm">{t('host.hostedBy', { names: hosts.join(', ') })}</p>}
                </header>

                {event.postponed && canManage && <p className="text-sm">{t('event.postponedHelp')}</p>}
                {myPart && <MyHosting group={group.slug} uuid={event.uuid} part={myPart} />}
                {checkInUrl && (
                    <div>
                        <Button asChild>
                            <Link href={checkInUrl}>{t('checkin.open')}</Link>
                        </Button>
                    </div>
                )}

                {event.locationHidden && !event.locationTold && rsvp.canAnswer && <p className="text-sm">{t('event.addressLater')}</p>}
                {event.locationHidden && canManage && <p className="text-muted-foreground text-sm">{t('event.addressForGoing')}</p>}

                {(event.place || event.address) && (
                    <section className="flex flex-col gap-1">
                        <h2 className="text-lg font-medium">{t('event.where')}</h2>
                        {event.place && <p>{event.place}</p>}
                        {event.address && <p className="text-muted-foreground text-sm">{event.address}</p>}
                    </section>
                )}
                {event.joinUrl && (
                    <section className="flex flex-col gap-1">
                        <h2 className="text-lg font-medium">{t('event.online')}</h2>
                        <a href={event.joinUrl} target="_blank" rel="noopener noreferrer nofollow" className="underline underline-offset-4">
                            {t('event.openLink', { site: event.joinSite ?? '' })}
                        </a>
                        <p className="text-muted-foreground text-sm">{t('event.linkRecorded')}</p>
                    </section>
                )}
                {event.description && (
                    <section className="flex flex-col gap-1">
                        <h2 className="text-lg font-medium">{t('event.about')}</h2>
                        <p className="whitespace-pre-line">{event.description}</p>
                    </section>
                )}

                {event.signupUrl && (
                    <section className="flex flex-col gap-1">
                        <h2 className="text-lg font-medium">{t('event.signupElsewhere')}</h2>
                        <a href={event.signupUrl} target="_blank" rel="noopener noreferrer nofollow" className="underline underline-offset-4">
                            {t('event.signupOpen', { site: event.signupSite ?? '' })}
                        </a>
                        <p className="text-muted-foreground text-sm">{t('event.signupNote')}</p>
                    </section>
                )}

                <GoodToKnow details={details} />
                {weather && <EventWeather weather={weather} />}

                {/* Keyed on the guests so that what was saved is what the boxes show. */}
                <RsvpSection key={rsvp.guests.join('|')} group={group.slug} uuid={event.uuid} rsvp={rsvp} adultsOnly={details.ages === 'adults'} />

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

                {/* Keyed on the event so that one date's words are not shown under another. */}
                {feedback && <EventFeedback key={event.uuid} at={at} feedback={feedback} categories={reportCategories} />}

                {(printUrls.flyer || printUrls.sheet || printUrls.export) && (
                    <section className="flex flex-col gap-2">
                        <h2 className="text-lg font-medium">{t('print.heading')}</h2>
                        <div className="flex flex-wrap gap-2">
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
                    </section>
                )}

                {series && series.others.length > 0 && (
                    <section className="flex flex-col gap-1">
                        <h2 className="text-lg font-medium">{t('series.otherDates')}</h2>
                        <ul className="flex flex-col gap-1 text-sm">
                            {series.others.map((other) => (
                                <li key={other.uuid}>
                                    <Link href={route('groups.events.show', [group.slug, other.uuid])} className="underline underline-offset-4">
                                        {other.when}
                                    </Link>
                                    {other.cancelled && <span className="text-muted-foreground"> · {t('event.cancelled')}</span>}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {messages.length > 0 && (
                    <section className="flex flex-col gap-2">
                        <h2 className="text-lg font-medium">{t('message.fromLeaders')}</h2>
                        <MessageList group={group.slug} messages={messages} categories={reportCategories} />
                    </section>
                )}
                {messageUrl && (
                    <div>
                        <Button variant="outline" size="sm" asChild>
                            <Link href={messageUrl}>{t('message.writeEvent')}</Link>
                        </Button>
                    </div>
                )}

                {album && (album.photos.length > 0 || album.canAdd) && (
                    <section className="flex flex-col gap-2">
                        <h2 className="text-lg font-medium">{t('photo.title')}</h2>
                        {album.photos.length > 0 && <PhotoGrid group={group.slug} photos={album.photos} categories={reportCategories} />}
                        {album.more && (
                            <p className="text-sm">
                                <Link href={route('groups.photos.index', group.slug)} className="underline underline-offset-4">
                                    {t('photo.all')}
                                </Link>
                            </p>
                        )}
                        {album.canAdd && <AddPhoto key={event.uuid} group={group.slug} event={event.uuid} maxBytes={album.maxBytes} />}
                        {album.pausedNote && <p className="text-muted-foreground text-sm">{album.pausedNote}</p>}
                    </section>
                )}
                {conversation && (
                    <section className="flex flex-col gap-2">
                        <h2 className="text-lg font-medium">{t('topic.eventConversation')}</h2>
                        {conversation.topics.length > 0 ? (
                            <TopicList group={group.slug} topics={conversation.topics} />
                        ) : (
                            <p className="text-muted-foreground text-sm">{t('topic.none')}</p>
                        )}
                        {conversation.canPost && <NewTopic key={event.uuid} group={group.slug} event={event.uuid} />}
                        {conversation.pausedNote && <p className="text-muted-foreground text-sm">{conversation.pausedNote}</p>}
                    </section>
                )}

                {invites && <EventInvites group={group.slug} uuid={event.uuid} invites={invites} inviteOnly={inviteOnly} />}
                {canSaveTemplate && <SaveTemplate group={group.slug} uuid={event.uuid} title={event.title} />}
                {canManage && <PictureManager group={group.slug} uuid={event.uuid} has={picture !== null} repeating={series !== null} />}
                {staff && <HostManager group={group.slug} uuid={event.uuid} staff={staff} repeating={series !== null && !series.ended} />}

                {canReport && (
                    <div>
                        <Button variant="ghost" size="sm" onClick={() => setReporting(true)}>
                            {t('event.report')}
                        </Button>
                    </div>
                )}

                <p className="text-muted-foreground border-t pt-3 text-sm">
                    {t(event.public ? 'event.seenPublic' : inviteOnly ? 'event.seenInvited' : 'event.seenGroup')}
                </p>
                {canManage && event.takenDown && event.public && <p className="text-destructive text-sm">{t('event.takenDown')}</p>}

                {(canManage || canDuplicate) && (
                    <div className="flex flex-wrap gap-2">
                        {canManage && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={route('groups.events.edit', at)}>{t('event.edit')}</Link>
                            </Button>
                        )}
                        {canDuplicate && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={route('groups.events.create', { group: group.slug, from: event.uuid })}>{t('series.duplicate')}</Link>
                            </Button>
                        )}
                        {!canManage ? null : event.draft ? (
                            <Button variant="outline" size="sm" onClick={() => setAsking('delete')}>
                                {t('event.delete')}
                            </Button>
                        ) : event.cancelled ? (
                            <Button variant="outline" size="sm" onClick={() => router.delete(route('groups.events.restore', at))}>
                                {t('event.restore')}
                            </Button>
                        ) : (
                            <Button variant="outline" size="sm" onClick={() => setAsking('cancel')}>
                                {t(series ? 'series.cancelDate' : 'event.cancel')}
                            </Button>
                        )}
                        {canPostpone && (
                            <Button variant="outline" size="sm" onClick={() => setAsking('postpone')}>
                                {t('event.postpone')}
                            </Button>
                        )}
                        {series && !series.ended && canEndSeries && (
                            <Button variant="outline" size="sm" onClick={() => setAsking('end')}>
                                {t('series.end')}
                            </Button>
                        )}
                    </div>
                )}
            </article>

            {reporting && (
                <ReportDialog
                    title={t('event.reportTitle', { title: event.title })}
                    action={route('groups.events.report', at)}
                    categories={reportCategories}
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
        </AppLayout>
    );
}
