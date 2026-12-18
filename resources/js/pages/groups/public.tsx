import { type TextNode } from '@/blocks/rich-text';
import { GroupText } from '@/components/groups/group-text';
import { PublicEventList, type PublicEventLine } from '@/components/groups/public-event-list';
import { PublicHosts, type PublicHost } from '@/components/groups/public-hosts';
import { ShareLinks } from '@/components/groups/share-links';
import { type Picture } from '@/components/groups/types';
import { DirectoryHero } from '@/components/mrv/directory-hero';
import PublicLayout from '@/layouts/public-layout';
import { t } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';

interface PublicGroupProps {
    group: {
        slug: string;
        shareUrl: string;
        name: string;
        summary: string | null;
        description: TextNode[];
        city: string | null;
        categories: string[];
        picture: Picture | null;
        links: { label: string; url: string }[];
        /** Null for a group that shows only its name, description and city. */
        events: PublicEventLine[] | null;
        pastEvents: PublicEventLine[] | null;
        hosts: PublicHost[];
        photos: { src: string; large: string; width: number; height: number; description: string | null }[];
        members: number | null;
        about: Partial<Record<'who_for' | 'cost' | 'experience' | 'access' | 'languages', string>>;
    };
    calendarUrl: string | null;
    /** What is offered about joining on one's own; null while membership is by invitation. */
    joining: 'join' | 'sign-in' | 'ask' | 'ask-sign-in' | 'asked' | 'closed' | 'preview' | null;
    /** Set when a member is looking at what a person outside sees. */
    preview: { visibility: string; status: string } | null;
}

const ABOUT = [
    ['who_for', 'public.whoFor'],
    ['cost', 'public.cost'],
    ['experience', 'public.experience'],
    ['access', 'public.accessibility'],
    ['languages', 'public.languages'],
] as const;

export default function PublicGroupPage({ group, preview, calendarUrl, joining }: PublicGroupProps) {
    const hidden = preview !== null && (preview.visibility === 'hidden' || preview.status !== 'active');

    return (
        <PublicLayout activeId="groups">
            <Head title={group.name} />

            <DirectoryHero eyebrow={t('directory.eyebrow')} title={group.name}>
                {[
                    group.city,
                    ...group.categories,
                    group.members === null ? null : group.members === 1 ? t('public.memberOne') : t('public.members', { count: group.members }),
                ]
                    .filter(Boolean)
                    .join(' · ')}
            </DirectoryHero>

            <section className="alt">
                <div className="mrv-container">
                    {preview && (
                        <p className="draft-note">
                            {t(hidden ? 'public.previewHidden' : 'public.preview')}{' '}
                            <Link href={route('groups.show', group.slug)}>{t('public.previewBack')}</Link>
                        </p>
                    )}
                    {group.picture && (
                        <img
                            src={group.picture.src}
                            srcSet={group.picture.srcSet}
                            sizes="(min-width: 900px) 720px, 95vw"
                            alt=""
                            style={{ width: '100%', maxWidth: '720px', borderRadius: 'var(--radius)', marginBottom: '18px' }}
                        />
                    )}

                    <div className="card" style={{ maxWidth: '720px' }}>
                        {group.summary && <p>{group.summary}</p>}
                        <GroupText nodes={group.description} />
                        {group.links.length > 0 && (
                            <p>
                                {group.links.map((link, i) => (
                                    <span key={link.url}>
                                        {i > 0 && ' · '}
                                        <a href={link.url} rel="noopener noreferrer nofollow" target="_blank">
                                            {link.label}
                                        </a>
                                    </span>
                                ))}
                            </p>
                        )}
                    </div>

                    {Object.keys(group.about).length > 0 && (
                        <>
                            <div className="section-heading" style={{ marginTop: '28px' }}>
                                <h2>{t('public.aboutTitle')}</h2>
                            </div>
                            <dl className="card" style={{ maxWidth: '720px' }}>
                                {ABOUT.filter(([key]) => group.about[key]).map(([key, label]) => (
                                    <div key={key} style={{ marginBottom: '10px' }}>
                                        <dt className="card-note">{t(label)}</dt>
                                        <dd style={{ margin: 0 }}>{group.about[key]}</dd>
                                    </div>
                                ))}
                            </dl>
                        </>
                    )}

                    {group.photos.length > 0 && (
                        <>
                            <div className="section-heading" style={{ marginTop: '28px' }}>
                                <h2>{t('public.photos')}</h2>
                            </div>
                            <ul
                                style={{
                                    display: 'grid',
                                    gridTemplateColumns: 'repeat(auto-fill, minmax(200px, 1fr))',
                                    gap: '12px',
                                    maxWidth: '720px',
                                    listStyle: 'none',
                                    padding: 0,
                                }}
                            >
                                {group.photos.map((photo, i) => (
                                    <li key={photo.src}>
                                        <a href={photo.large} target="_blank" rel="noreferrer">
                                            <img
                                                src={photo.src}
                                                alt={photo.description ?? t('public.photoAlt', { number: i + 1, group: group.name })}
                                                width={photo.width}
                                                height={photo.height}
                                                loading="lazy"
                                                style={{
                                                    width: '100%',
                                                    height: 'auto',
                                                    aspectRatio: '1',
                                                    objectFit: 'cover',
                                                    borderRadius: 'var(--radius)',
                                                }}
                                            />
                                        </a>
                                        {/* The picture already carries these words. */}
                                        {photo.description && (
                                            <p className="card-note" aria-hidden="true">
                                                {photo.description}
                                            </p>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}

                    <PublicHosts title={t('public.hosts')} hosts={group.hosts} />

                    {!preview && <ShareLinks url={group.shareUrl} title={group.name} />}

                    {group.events && (
                        <>
                            <div className="section-heading" style={{ marginTop: '28px' }}>
                                <h2>{t('public.events')}</h2>
                            </div>
                            {group.events.length === 0 ? (
                                <p>{t('public.noEvents')}</p>
                            ) : (
                                <PublicEventList group={group.slug} events={group.events} preview={preview !== null} />
                            )}
                            {calendarUrl && (
                                <p>
                                    <a href={calendarUrl.replace(/^https?:/, 'webcal:')}>{t('public.subscribe')}</a>
                                </p>
                            )}
                        </>
                    )}

                    {group.pastEvents && group.pastEvents.length > 0 && (
                        <>
                            <div className="section-heading" style={{ marginTop: '28px' }}>
                                <h2>{t('public.pastEvents')}</h2>
                            </div>
                            <PublicEventList group={group.slug} events={group.pastEvents} preview={preview !== null} />
                        </>
                    )}

                    {joining === null ? (
                        <p style={{ marginTop: '28px' }}>
                            {t('public.byInvitation')} <Link href={route('groups.join.code')}>{t('public.haveCode')}</Link>
                        </p>
                    ) : (
                        <div className="card" style={{ maxWidth: '720px', marginTop: '28px' }}>
                            {joining === 'closed' && <p>{t('public.joinClosed')}</p>}
                            {joining === 'preview' && <p>{t('public.openPreview')}</p>}
                            {(joining === 'join' || joining === 'sign-in') && (
                                <>
                                    <p>{t('public.openJoin')}</p>
                                    <p>
                                        <Link href={route('groups.open-join.show', group.slug)} className="btn-primary">
                                            {t(joining === 'join' ? 'public.openJoinButton' : 'public.openJoinSignIn')}
                                        </Link>
                                    </p>
                                </>
                            )}
                            {(joining === 'ask' || joining === 'ask-sign-in' || joining === 'asked') && (
                                <>
                                    <p>{t(joining === 'asked' ? 'public.askedNote' : 'public.askNote')}</p>
                                    <p>
                                        <Link href={route('groups.apply.show', group.slug)} className="btn-primary">
                                            {t(
                                                joining === 'ask'
                                                    ? 'public.askButton'
                                                    : joining === 'asked'
                                                      ? 'public.askedButton'
                                                      : 'public.askSignIn',
                                            )}
                                        </Link>
                                    </p>
                                </>
                            )}
                            <p className="card-note">
                                <Link href={route('groups.join.code')}>{t('public.haveCode')}</Link>
                            </p>
                        </div>
                    )}
                    <p className="card-note">
                        <Link href={preview ? `${route('groups.index')}?view=public` : route('groups.index')}>{t('public.allGroups')}</Link>
                        {!preview && (
                            <>
                                {' · '}
                                <Link href={route('groups.concern.create', group.slug)}>{t('concern.groupLink')}</Link>
                            </>
                        )}
                    </p>
                </div>
            </section>
        </PublicLayout>
    );
}
