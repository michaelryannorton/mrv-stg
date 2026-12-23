import { type TextNode } from '@/blocks/rich-text';
import EventDescription from '@/components/event-description';
import { AskOrganizers, type Contact } from '@/components/groups/ask-organizers';
import { accessLabel, WORDS, YES_NO, type Access } from '@/components/groups/event-details-fields';
import { Flash } from '@/components/groups/flash';
import { GroupText } from '@/components/groups/group-text';
import { PublicHosts, type PublicHost } from '@/components/groups/public-hosts';
import { RsvpSection, type Rsvp } from '@/components/groups/rsvp';
import { ShareLinks } from '@/components/groups/share-links';
import { DirectoryHero } from '@/components/mrv/directory-hero';
import PublicLayout from '@/layouts/public-layout';
import { formatWhen } from '@/lib/event-formatting';
import { t } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';

interface PublicEventProps {
    group: { slug: string; name: string };
    event: {
        uuid: string;
        title: string;
        start_at: string;
        end_at: string | null;
        timezone: string;
        all_day: boolean;
        place: string | null;
        description: string | null;
        descriptionNodes: TextNode[] | null;
        cancelled: boolean;
        postponed: boolean;
        over: boolean;
        online: boolean;
        venue: { address: string; website: string | null; phone: string | null } | null;
        topics: string[];
        access: Partial<Access>;
        ages: 'adults' | 'family' | null;
        photos: boolean;
        going: number | null;
        goingOnline: number | null;
        picture: { src: string; srcSet: string; alt: string } | null;
    };
    hosts: PublicHost[];
    /** Whether this group takes answers to this event from people outside it. */
    takesAnswers: boolean;
    signedIn: boolean;
    /** Null unless the person looking is signed in and not in the group. */
    answering: { rsvp: Rsvp | null; needsTerms: boolean; join: 'ask' | 'asked' | null } | null;
    /** What only a person who answered going is given. */
    forThoseGoing: { address: string | null; venueAddress: string | null; joinUrl: string | null } | null;
    contact: Contact | null;
    /** Set when a member is looking at what a person outside sees. */
    preview: { shown: boolean } | null;
    /** False for a group with no page of its own to link to. */
    groupLinked: boolean;
    calendarUrl: string | null;
    shareUrl: string;
}

export default function PublicEventPage({
    group,
    event,
    hosts,
    takesAnswers,
    signedIn,
    answering,
    forThoseGoing,
    contact,
    preview,
    groupLinked,
    calendarUrl,
    shareUrl,
}: PublicEventProps) {
    const said = [...YES_NO, ...WORDS].filter((key) => event.access[key]);
    const answer = (value: string) => (value === 'yes' ? t('access.yes') : value === 'no' ? t('access.no') : value);
    const status = event.cancelled ? 'publicEvent.cancelled' : event.postponed ? 'publicEvent.postponed' : event.over ? 'publicEvent.over' : null;

    return (
        <PublicLayout activeId="groups">
            <Head title={event.title} />

            <DirectoryHero eyebrow={t('publicEvent.group') + ' ' + group.name} title={event.title}>
                {[formatWhen(event), event.place].filter(Boolean).join(' · ')}
            </DirectoryHero>

            <section className="alt">
                <div className="mrv-container">
                    {preview && (
                        <p className="draft-note">
                            {t(preview.shown ? 'publicEvent.preview' : 'publicEvent.previewHidden')}{' '}
                            <Link href={route('groups.events.show', [group.slug, event.uuid])}>{t('public.previewBack')}</Link>
                        </p>
                    )}
                    {status && <p className="draft-note">{t(status)}</p>}
                    <Flash />
                    {event.picture && (
                        <img
                            src={event.picture.src}
                            srcSet={event.picture.srcSet}
                            sizes="(min-width: 900px) 720px, 95vw"
                            alt={event.picture.alt}
                            style={{ width: '100%', maxWidth: '720px', borderRadius: 'var(--radius)', marginBottom: '18px' }}
                        />
                    )}

                    <div className="card event-description" style={{ maxWidth: '720px' }}>
                        {event.venue && (
                            <p className="card-note">
                                {[event.venue.address, event.venue.phone].filter(Boolean).join(' · ')}
                                {event.venue.website && (
                                    <>
                                        {' · '}
                                        <a href={event.venue.website} target="_blank" rel="noopener noreferrer nofollow">
                                            {t('know.venueSite')}
                                        </a>
                                    </>
                                )}
                            </p>
                        )}
                        {forThoseGoing ? (
                            <>
                                {forThoseGoing.venueAddress && <p>{forThoseGoing.venueAddress}</p>}
                                {forThoseGoing.address && <p>{forThoseGoing.address}</p>}
                                {forThoseGoing.joinUrl && (
                                    <p>
                                        <a href={forThoseGoing.joinUrl} target="_blank" rel="noopener noreferrer nofollow">
                                            {t('publicEvent.join')}
                                        </a>
                                    </p>
                                )}
                            </>
                        ) : (
                            event.online && <p>{t('publicEvent.online')}</p>
                        )}
                        {event.descriptionNodes ? (
                            <GroupText nodes={event.descriptionNodes} />
                        ) : (
                            event.description && <EventDescription text={event.description} />
                        )}
                        {event.topics.length > 0 && <p className="card-note">{event.topics.join(' · ')}</p>}
                        {calendarUrl && (
                            // A file to download, so a plain link rather than a visit within the site.
                            <p>
                                <a href={calendarUrl}>{t('publicEvent.addCalendar')}</a>
                            </p>
                        )}
                    </div>

                    {!event.cancelled && !event.over && (
                        <div style={{ marginTop: '18px', maxWidth: '720px' }}>
                            {event.going !== null && event.going > 0 && (
                                <p>
                                    <strong>{event.going === 1 ? t('publicEvent.goingOne') : t('publicEvent.going', { count: event.going })}</strong>
                                </p>
                            )}
                            {event.goingOnline !== null && event.goingOnline > 0 && (
                                <p>
                                    <strong>
                                        {event.goingOnline === 1
                                            ? t('publicEvent.goingOnlineOne')
                                            : t('publicEvent.goingOnline', { count: event.goingOnline })}
                                    </strong>
                                </p>
                            )}
                            {answering?.rsvp ? null : answering?.needsTerms ? (
                                <p>
                                    <Link href={route('groups.accept')}>{t('publicEvent.terms')}</Link>
                                </p>
                            ) : !takesAnswers ? (
                                <p>{t('publicEvent.membersAnswer')}</p>
                            ) : preview ? (
                                <p>{t('publicEvent.previewAnswer')}</p>
                            ) : (
                                !signedIn && (
                                    <p>
                                        {t('publicEvent.signInToAnswer')} <Link href={route('login')}>{t('publicEvent.signIn')}</Link>
                                    </p>
                                )
                            )}
                        </div>
                    )}
                    {answering?.rsvp?.noPlaceForYou && <p style={{ marginTop: '18px' }}>{t('publicEvent.placesForMembers')}</p>}
                    {answering?.join && (
                        <div className="card" style={{ marginTop: '18px', maxWidth: '720px' }}>
                            <p>{t(answering.join === 'asked' ? 'publicEvent.askedToJoin' : 'publicEvent.askToJoin', { group: group.name })}</p>
                            <p>
                                <Link href={route('groups.apply.show', group.slug)} className="btn-primary">
                                    {t(answering.join === 'asked' ? 'public.askedButton' : 'public.askButton')}
                                </Link>
                            </p>
                        </div>
                    )}
                    {answering?.rsvp && (
                        <div className="flex flex-col gap-4" style={{ marginTop: '18px', maxWidth: '720px' }}>
                            <RsvpSection group={group.slug} uuid={event.uuid} rsvp={answering.rsvp} adultsOnly={event.ages === 'adults'} outsider />
                        </div>
                    )}

                    {(event.ages || event.photos || said.length > 0) && (
                        <>
                            <div className="section-heading" style={{ marginTop: '28px' }}>
                                <h2>{t('know.title')}</h2>
                            </div>
                            <div className="card" style={{ maxWidth: '720px' }}>
                                {event.ages === 'adults' && <p>{t('know.adults')}</p>}
                                {event.ages === 'family' && <p>{t('know.family')}</p>}
                                {event.photos && <p>{t('know.photos')}</p>}
                                {said.map((key) => (
                                    <p key={key}>
                                        <span className="card-note">{accessLabel(key)}:</span> {answer(event.access[key] as string)}
                                    </p>
                                ))}
                            </div>
                        </>
                    )}

                    <PublicHosts title={t('publicEvent.hosts')} hosts={hosts} />

                    {!preview && <ShareLinks url={shareUrl} title={event.title} />}
                    {contact && <AskOrganizers group={group.slug} event={event.uuid} contact={contact} />}

                    <p className="card-note" style={{ marginTop: '28px' }}>
                        {groupLinked && (
                            <>
                                <Link href={preview ? `${route('groups.show', group.slug)}?view=public` : route('groups.show', group.slug)}>
                                    {t('publicEvent.moreFromGroup')}
                                </Link>
                                {' · '}
                            </>
                        )}
                        <Link href={route('groups.index')}>{t('publicEvent.allGroups')}</Link>
                        {!preview && (
                            <>
                                {' · '}
                                <Link href={`${route('groups.concern.create', group.slug)}?event=${event.uuid}`}>{t('concern.eventLink')}</Link>
                            </>
                        )}
                    </p>
                </div>
            </section>
        </PublicLayout>
    );
}
