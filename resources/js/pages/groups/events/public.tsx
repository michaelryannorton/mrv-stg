import EventDescription from '@/components/event-description';
import { accessLabel, WORDS, YES_NO, type Access } from '@/components/groups/event-details-fields';
import { PublicHosts, type PublicHost } from '@/components/groups/public-hosts';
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
        picture: { src: string; srcSet: string; alt: string } | null;
    };
    hosts: PublicHost[];
    /** Set when a member is looking at what a person outside sees. */
    preview: { shown: boolean } | null;
    /** False for a group with no page of its own to link to. */
    groupLinked: boolean;
    calendarUrl: string | null;
}

export default function PublicEventPage({ group, event, hosts, preview, groupLinked, calendarUrl }: PublicEventProps) {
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
                        {event.online && <p>{t('publicEvent.online')}</p>}
                        {event.description && <EventDescription text={event.description} />}
                        {event.topics.length > 0 && <p className="card-note">{event.topics.join(' · ')}</p>}
                        {calendarUrl && (
                            // A file to download, so a plain link rather than a visit within the site.
                            <p>
                                <a href={calendarUrl}>{t('publicEvent.addCalendar')}</a>
                            </p>
                        )}
                    </div>

                    {!event.cancelled && !event.over && (
                        <p style={{ marginTop: '18px' }}>
                            {event.going !== null && event.going > 0 && (
                                <strong>{event.going === 1 ? t('publicEvent.goingOne') : t('publicEvent.going', { count: event.going })} </strong>
                            )}
                            {t('publicEvent.membersAnswer')}
                        </p>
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
                    </p>
                </div>
            </section>
        </PublicLayout>
    );
}
