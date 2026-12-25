import { resolveNav } from '@/components/mrv/navigation';
import MuseumGallery from '@/components/museums/gallery';
import PublicLayout from '@/layouts/public-layout';
import { type GalleryDetail } from '@/lib/galleries';
import { Head, Link } from '@inertiajs/react';

function Facts({ rows }: { rows: [string, string | null][] }) {
    const filled = rows.filter(([, value]) => value);

    return filled.length ? (
        <dl className="arts-facts">
            {filled.map(([label, value]) => (
                <div key={label}>
                    <dt>{label}</dt>
                    <dd>{value}</dd>
                </div>
            ))}
        </dl>
    ) : null;
}

export default function GalleriesShow({ gallery, preview = false }: { gallery: GalleryDetail; preview?: boolean }) {
    const { pages, account } = resolveNav(preview);
    const eyebrow = [gallery.venue_type, gallery.city].filter(Boolean).join(' · ');

    return (
        <PublicLayout activeId="galleries" pages={pages} account={account}>
            <Head title={`${gallery.name} — Art Galleries — Mojave River Valley`}>
                {gallery.summary ? <meta head-key="description" name="description" content={gallery.summary} /> : null}
            </Head>

            <div className="arts-backbar museum-backbar">
                <div className="mrv-container">
                    {gallery.parent ? (
                        <Link href={route('galleries.show', gallery.parent.slug)}>&larr; {gallery.parent.name}</Link>
                    ) : (
                        <Link href={route('galleries.index')}>&larr; All art galleries</Link>
                    )}
                </div>
            </div>

            <div className="mrv-container arts-detail museum-detail">
                <header className="arts-title">
                    <div className="activity-eyebrow">{eyebrow}</div>
                    <h1>{gallery.name}</h1>
                    {gallery.visit !== 'posted' ? <p className="arts-notice">{gallery.visit_label}.</p> : null}
                </header>

                <MuseumGallery pictures={gallery.pictures} name={gallery.name} />

                <div className="arts-columns">
                    <div>
                        <section className="arts-section">
                            <h2>About</h2>
                            {gallery.summary ? <p>{gallery.summary}</p> : null}
                            {gallery.focus ? (
                                <p>
                                    <strong>What it shows or offers:</strong> {gallery.focus}
                                </p>
                            ) : null}
                            {gallery.elsewhere ? (
                                <p>
                                    <Link href={route(gallery.elsewhere.route, gallery.elsewhere.slug ?? undefined)}>
                                        {gallery.elsewhere.label} &rarr;
                                    </Link>
                                </p>
                            ) : null}
                        </section>

                        {gallery.parts.length ? (
                            <section className="arts-section">
                                <h2>Inside this place</h2>
                                <ul className="arts-sources">
                                    {gallery.parts.map((part) => (
                                        <li key={part.slug}>
                                            <Link href={route('galleries.show', part.slug)}>{part.name}</Link>
                                            {part.venue_type ? ` · ${part.venue_type}` : ''}
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        ) : null}

                        <section className="arts-section">
                            <h2>Where this comes from</h2>
                            {gallery.needs_check ? (
                                <p className="arts-notice">We could not confirm all of these details. Check with the gallery before you go.</p>
                            ) : null}
                            <p>
                                {gallery.checked_label ? `${gallery.checked_label}, from the pages below. ` : ''}
                                Nobody has phoned or visited, so check hours, exhibitions and access with the place itself.
                            </p>
                            {gallery.sources.length ? (
                                <ul className="arts-sources">
                                    {gallery.sources.map((source) => (
                                        <li key={source.url}>
                                            <a href={source.url} target="_blank" rel="noopener noreferrer">
                                                {source.label}
                                            </a>
                                        </li>
                                    ))}
                                </ul>
                            ) : null}
                        </section>
                    </div>

                    <aside className="arts-aside">
                        <div className="card">
                            <h2>Visit</h2>
                            <Facts
                                rows={[
                                    ['Visiting', gallery.visit_label],
                                    ['Posted hours', gallery.hours],
                                    ['Address', gallery.address],
                                    ['Area', gallery.area],
                                    ['Phone', gallery.phone],
                                    ['Email', gallery.email],
                                ]}
                            />
                            {gallery.phone_link ? (
                                <p>
                                    <a href={gallery.phone_link}>Call {gallery.phone}</a>
                                </p>
                            ) : null}
                            {gallery.maps_url ? (
                                <p>
                                    <a href={gallery.maps_url} target="_blank" rel="noopener noreferrer">
                                        Find on a map &rarr;
                                    </a>
                                </p>
                            ) : null}
                        </div>
                    </aside>
                </div>
            </div>
        </PublicLayout>
    );
}
