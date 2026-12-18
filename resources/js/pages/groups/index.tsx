import { marksFor, PublicGroupCard, type PublicCardData } from '@/components/groups/public-card';
import { memberCount, type GroupCardData, type NextEvent } from '@/components/groups/types';
import { DirectoryHero } from '@/components/mrv/directory-hero';
import PublicLayout from '@/layouts/public-layout';
import { plural, t } from '@/lib/i18n';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

interface GroupsProps {
    /** The viewer's own groups; empty for a visitor. */
    groups: GroupCardData[];
    directory: PublicCardData[];
    /** For an administrator: the groups the directory leaves out. */
    others: GroupCardData[];
    appeals: number;
    /** A signed-in person's own view of the page. */
    member: boolean;
    preview: boolean;
    /** Coming events answered in groups the person is not in. */
    answered: { uuid: string; title: string; when: string; group: string; slug: string }[];
    /** Coming events in the person's own groups that they answered or are hosting. */
    next: NextEvent[];
    search: { q: string; topic: string };
    topics: string[];
}

function Heading({ title, note }: { title: string; note?: string }) {
    return (
        <div className="section-heading">
            <h2>{title}</h2>
            {note && <p className="card-note">{note}</p>}
        </div>
    );
}

function Own({ groups }: { groups: GroupCardData[] }) {
    return (
        <div className="grid-markets grid">
            {groups.map((group) => (
                <PublicGroupCard
                    key={group.slug}
                    group={group}
                    note={memberCount(group.members)}
                    marks={[...marksFor(group.role, group.status), ...(group.unread ? [plural('topic.unreadCount', group.unread)] : [])]}
                />
            ))}
        </div>
    );
}

export default function GroupsDirectory({ groups, directory, others, appeals, member, preview, answered, next, search, topics }: GroupsProps) {
    const { flash } = usePage<SharedData>().props;
    const [words, setWords] = useState(search.q);
    const [topic, setTopic] = useState(search.topic);
    const searching = search.q !== '' || search.topic !== '';
    const find = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            route('groups.index'),
            { q: words || undefined, topic: topic || undefined, view: preview ? 'public' : undefined },
            { preserveScroll: true },
        );
    };

    return (
        <PublicLayout activeId="groups">
            <Head title={t('home.title')}>
                <meta head-key="description" name="description" content={t('directory.intro')} />
            </Head>

            <DirectoryHero eyebrow={t('directory.eyebrow')} title={t('directory.title')}>
                {t('directory.intro')}
            </DirectoryHero>

            <section className="alt">
                <div className="mrv-container">
                    {preview && (
                        <p className="draft-note">
                            {t('public.previewDirectory')} <Link href={route('groups.index')}>{t('public.previewBack')}</Link>
                        </p>
                    )}
                    {flash?.success && <p role="status">{flash.success}</p>}
                    {flash?.error && <p role="alert">{flash.error}</p>}
                    {appeals > 0 && (
                        <p>
                            <Link href={route('groups.appeals.index')}>{t('appeal.waiting', { count: appeals })}</Link>
                        </p>
                    )}

                    {next.length > 0 && (
                        <>
                            <Heading title={t('home.next')} />
                            <ul className="card" style={{ maxWidth: '720px' }}>
                                {next.map((event) => (
                                    <li key={event.uuid}>
                                        <Link href={route('groups.events.show', [event.slug, event.uuid])}>{event.title}</Link>
                                        <span className="card-note">
                                            {' · '}
                                            {event.when}
                                            {' · '}
                                            {event.group}
                                            {' · '}
                                            {t(`home.mark.${event.mark}`)}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}

                    {member && (
                        <>
                            <Heading title={t('home.yours')} />
                            {groups.length === 0 ? <p>{t('home.none')}</p> : <Own groups={groups} />}
                        </>
                    )}

                    {answered.length > 0 && (
                        <>
                            <Heading title={t('home.answered')} />
                            <ul className="card" style={{ maxWidth: '720px' }}>
                                {answered.map((event) => (
                                    <li key={event.uuid}>
                                        <Link href={route('groups.events.show', [event.slug, event.uuid])}>{event.title}</Link>
                                        <span className="card-note">
                                            {' · '}
                                            {event.when}
                                            {' · '}
                                            {event.group}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}

                    {(!member || directory.length > 0 || searching) && (
                        <>
                            <Heading title={member ? t('directory.more') : t('directory.all')} />
                            <form
                                onSubmit={find}
                                role="search"
                                style={{ display: 'flex', flexWrap: 'wrap', gap: '10px', alignItems: 'end', marginBottom: '18px' }}
                            >
                                <label>
                                    <span className="card-note" style={{ display: 'block' }}>
                                        {t('directory.search')}
                                    </span>
                                    <input
                                        type="search"
                                        className="select"
                                        value={words}
                                        maxLength={100}
                                        onChange={(change) => setWords(change.target.value)}
                                    />
                                </label>
                                {topics.length > 0 && (
                                    <label>
                                        <span className="card-note" style={{ display: 'block' }}>
                                            {t('directory.topic')}
                                        </span>
                                        <select className="select" value={topic} onChange={(change) => setTopic(change.target.value)}>
                                            <option value="">{t('directory.anyTopic')}</option>
                                            {topics.map((name) => (
                                                <option key={name} value={name}>
                                                    {name}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                )}
                                <button type="submit" className="btn-toggle">
                                    {t('directory.find')}
                                </button>
                                {searching && (
                                    <Link href={preview ? `${route('groups.index')}?view=public` : route('groups.index')}>
                                        {t('directory.clear')}
                                    </Link>
                                )}
                            </form>
                            {directory.length === 0 ? (
                                <div className="card empty-card">
                                    <p className="card-note">{t(searching ? 'directory.noMatch' : 'directory.none')}</p>
                                </div>
                            ) : (
                                <div className="grid-markets grid">
                                    {directory.map((group) => (
                                        <PublicGroupCard key={group.slug} group={group} preview={preview} />
                                    ))}
                                </div>
                            )}
                        </>
                    )}

                    {others.length > 0 && (
                        <>
                            <Heading title={t('home.others')} note={t('home.othersNote')} />
                            <Own groups={others} />
                        </>
                    )}

                    <p style={{ marginTop: '28px' }}>
                        {t('public.directoryJoining')} <Link href={route('groups.join.code')}>{t('public.haveCode')}</Link>
                    </p>
                    {member && (
                        <p className="card-note">
                            <Link href={route('groups.calendar.index')}>{t('calendar.title')}</Link>
                            {' · '}
                            <Link href={route('groups.attendance')}>{t('attendance.title')}</Link>
                            {' · '}
                            <Link href={route('groups.saved')}>{t('saved.link')}</Link>
                            {' · '}
                            <Link href={route('groups.decisions.index')}>{t('decisions.title')}</Link>
                            {' · '}
                            <Link href={route('groups.help')}>{t('nav.help')}</Link>
                            {' · '}
                            <Link href={`${route('groups.index')}?view=public`}>{t('public.seeDirectory')}</Link>
                        </p>
                    )}
                    <p className="card-note">
                        <a href={route('groups.join.terms')}>{t('home.terms')}</a>
                        {' · '}
                        <a href={route('groups.join.privacy')}>{t('home.privacy')}</a>
                    </p>
                </div>
            </section>
        </PublicLayout>
    );
}
