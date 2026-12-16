import { type PublicEventLine } from '@/components/groups/public-event-list';
import { DirectoryHero } from '@/components/mrv/directory-hero';
import PublicLayout from '@/layouts/public-layout';
import { formatWhen } from '@/lib/event-formatting';
import { t } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';

interface HostProps {
    host: {
        name: string;
        picture: string | null;
        groups: { slug: string; name: string; role: string | null }[];
        events: (PublicEventLine & { group: string; slug: string })[];
    };
}

/** A person who agreed to be named: their groups and what they host that is still to come. Nothing else of them. */
export default function Host({ host }: HostProps) {
    return (
        <PublicLayout activeId="groups">
            <Head title={t('host.pageTitle', { name: host.name })}>
                <meta name="robots" content="noindex" />
            </Head>

            <DirectoryHero eyebrow={t('host.eyebrow')} title={host.name}>
                {host.groups.map((group) => group.name).join(' · ')}
            </DirectoryHero>

            <section className="alt">
                <div className="mrv-container">
                    {host.picture && <img src={host.picture} alt="" width={96} height={96} style={{ borderRadius: '50%' }} />}

                    <div className="section-heading" style={{ marginTop: '28px' }}>
                        <h2>{t('host.groups')}</h2>
                    </div>
                    <ul style={{ listStyle: 'none', padding: 0 }}>
                        {host.groups.map((group) => (
                            <li key={group.slug}>
                                <Link href={route('groups.show', group.slug)}>{group.name}</Link>
                                {group.role && <span className="card-note"> · {group.role}</span>}
                            </li>
                        ))}
                    </ul>

                    {host.events.length > 0 && (
                        <>
                            <div className="section-heading" style={{ marginTop: '28px' }}>
                                <h2>{t('host.hosting')}</h2>
                            </div>
                            <ul className="card" style={{ maxWidth: '720px' }}>
                                {host.events.map((event) => (
                                    <li key={event.uuid}>
                                        <Link href={route('groups.events.show', [event.slug, event.uuid])}>{event.title}</Link>
                                        <span className="card-note">
                                            {' · '}
                                            {[formatWhen(event), event.place, event.group].filter(Boolean).join(' · ')}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}
                </div>
            </section>
        </PublicLayout>
    );
}
