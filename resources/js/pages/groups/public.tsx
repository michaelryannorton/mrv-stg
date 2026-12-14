import { type TextNode } from '@/blocks/rich-text';
import { GroupText } from '@/components/groups/group-text';
import { type Picture } from '@/components/groups/types';
import { DirectoryHero } from '@/components/mrv/directory-hero';
import PublicLayout from '@/layouts/public-layout';
import { formatWhen } from '@/lib/event-formatting';
import { t } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';

interface PublicEvent {
    id: number;
    title: string;
    start_at: string;
    end_at: string | null;
    timezone: string;
    all_day: boolean;
    place: string | null;
    excerpt: string | null;
}

interface PublicGroupProps {
    group: {
        slug: string;
        name: string;
        summary: string | null;
        description: TextNode[];
        city: string | null;
        categories: string[];
        picture: Picture | null;
        links: { label: string; url: string }[];
        /** Null for a group that shows only its name, description and city. */
        events: PublicEvent[] | null;
    };
    /** Set when a member is looking at what a person outside sees. */
    preview: { visibility: string; status: string } | null;
}

export default function PublicGroupPage({ group, preview }: PublicGroupProps) {
    const hidden = preview !== null && (preview.visibility === 'hidden' || preview.status !== 'active');

    return (
        <PublicLayout activeId="groups">
            <Head title={group.name} />

            <DirectoryHero eyebrow={t('directory.eyebrow')} title={group.name}>
                {[group.city, ...group.categories].filter(Boolean).join(' · ')}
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

                    {group.events && (
                        <>
                            <div className="section-heading" style={{ marginTop: '28px' }}>
                                <h2>{t('public.events')}</h2>
                            </div>
                            {group.events.length === 0 ? (
                                <p>{t('public.noEvents')}</p>
                            ) : (
                                <div className="grid-markets grid">
                                    {group.events.map((event) => (
                                        <div key={event.id} className="card">
                                            <h3>{event.title}</h3>
                                            <p className="card-note">{[formatWhen(event), event.place].filter(Boolean).join(' · ')}</p>
                                            {event.excerpt && <p>{event.excerpt}</p>}
                                        </div>
                                    ))}
                                </div>
                            )}
                        </>
                    )}

                    <p style={{ marginTop: '28px' }}>
                        {t('public.byInvitation')} <Link href={route('groups.join.code')}>{t('public.haveCode')}</Link>
                    </p>
                    <p className="card-note">
                        <Link href={preview ? `${route('groups.index')}?view=public` : route('groups.index')}>{t('public.allGroups')}</Link>
                    </p>
                </div>
            </section>
        </PublicLayout>
    );
}
