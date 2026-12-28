import { DirectoryHero } from '@/components/mrv/directory-hero';
import { resolveNav } from '@/components/mrv/navigation';
import CardPicture from '@/components/museums/card-picture';
import PublicLayout from '@/layouts/public-layout';
import {
    browseGalleries,
    GALLERY_KINDS,
    galleryAreas,
    galleryPool,
    galleryQuery,
    INLAND_AREA,
    isNarrowed,
    NO_GALLERY_CHOICES,
    parseGalleryChoices,
    VISIT_CHOICES,
    type GalleryCard,
    type GalleryChoices,
} from '@/lib/galleries';
import { replaceSearch } from '@/lib/mrv/address';
import { Head, Link } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

const DESCRIPTION = 'Art galleries, studios and art groups in the Mojave River Valley and the high-desert towns around it.';

function CardBody({ gallery }: { gallery: GalleryCard }) {
    return (
        <>
            <CardPicture picture={gallery.picture} name={gallery.name} placeholder={false} />
            <div className="activity-eyebrow">{gallery.venue_type || 'Art'}</div>
            <h3>{gallery.name}</h3>
            {gallery.summary || gallery.focus ? <p>{gallery.summary ?? gallery.focus}</p> : null}
            {gallery.visit !== 'posted' ? <span className="activity-soon-badge">{gallery.visit_label}</span> : null}
            <dl className="activity-facts">
                <div>
                    <dt>Where</dt>
                    <dd>{gallery.city}</dd>
                </div>
                {gallery.hours ? (
                    <div>
                        <dt>Posted hours</dt>
                        <dd>{gallery.hours}</dd>
                    </div>
                ) : null}
            </dl>
        </>
    );
}

export default function GalleriesIndex({ galleries, preview = false }: { galleries: GalleryCard[]; preview?: boolean }) {
    const { pages, account } = resolveNav(preview);
    const [choices, setChoices] = useState<GalleryChoices>(() => parseGalleryChoices(typeof window === 'undefined' ? '' : window.location.search));

    useEffect(() => replaceSearch(galleryQuery(choices)), [choices]);

    const change = (next: Partial<GalleryChoices>) => setChoices((current) => ({ ...current, ...next }));
    const shown = useMemo(() => browseGalleries(galleries, choices), [galleries, choices]);
    const pool = useMemo(() => galleryPool(galleries, choices), [galleries, choices]);
    const areas = useMemo(() => galleryAreas(pool), [pool]);
    const hasInland = useMemo(() => galleries.some((g) => g.area === INLAND_AREA), [galleries]);

    return (
        <PublicLayout activeId="galleries" pages={pages} account={account}>
            <Head title="Art Galleries — Mojave River Valley">
                <meta head-key="description" name="description" content={DESCRIPTION} />
            </Head>

            <DirectoryHero eyebrow="Local Arts" title="Art galleries of the high desert">
                Galleries, studios and art groups in the valley and the high-desert towns around it. Art museums and college galleries are on the{' '}
                <Link href={route('museums.index')}>Museums</Link> page, and murals and sculpture are under{' '}
                <Link href={route('art.index')}>Public Art</Link>.
            </DirectoryHero>

            <section className="alt">
                <div className="mrv-container">
                    <div className="control-row event-filters">
                        <label className="event-filter event-search">
                            <span className="control-row-label">Search</span>
                            <input
                                className="select"
                                type="search"
                                placeholder="Name, town or kind of art"
                                value={choices.q}
                                onChange={(e) => change({ q: e.target.value })}
                            />
                        </label>
                        <label className="event-filter">
                            <span className="control-row-label">Area</span>
                            <select className="select" value={choices.area} onChange={(e) => change({ area: e.target.value })}>
                                <option value="">All areas</option>
                                {areas.map((o) => (
                                    <option key={o.value} value={o.value}>
                                        {o.value} ({o.count})
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="event-filter">
                            <span className="control-row-label">Kind</span>
                            <select className="select" value={choices.kind} onChange={(e) => change({ kind: e.target.value })}>
                                <option value="">All kinds</option>
                                {GALLERY_KINDS.map((o) => (
                                    <option key={o.value} value={o.value}>
                                        {o.label}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="event-filter">
                            <span className="control-row-label">Visiting</span>
                            <select className="select" value={choices.visit} onChange={(e) => change({ visit: e.target.value })}>
                                <option value="">Any</option>
                                {VISIT_CHOICES.map((o) => (
                                    <option key={o.value} value={o.value}>
                                        {o.label}
                                    </option>
                                ))}
                            </select>
                        </label>
                        {hasInland ? (
                            <label className="event-filter inland-filter">
                                <span className="control-row-label">Farther away</span>
                                <span className="inland-check">
                                    <input
                                        type="checkbox"
                                        checked={Boolean(choices.inland)}
                                        onChange={(e) =>
                                            change({
                                                inland: e.target.checked ? '1' : '',
                                                area: e.target.checked ? choices.area : choices.area === INLAND_AREA ? '' : choices.area,
                                            })
                                        }
                                    />{' '}
                                    Include the Inland Empire (Riverside, Pomona, Claremont, Redlands)
                                </span>
                            </label>
                        ) : null}
                        {isNarrowed(choices) ? (
                            <div className="event-filter">
                                <button type="button" className="btn-toggle" onClick={() => setChoices(NO_GALLERY_CHOICES)}>
                                    Clear filters
                                </button>
                            </div>
                        ) : null}
                    </div>

                    <p className="card-note" role="status">
                        {shown.length === pool.length ? `${pool.length} places and groups.` : `${shown.length} of ${pool.length} match.`}
                    </p>

                    {shown.length === 0 ? (
                        <p>{galleries.length === 0 ? 'Nothing is listed yet.' : 'Nothing matches those choices. Clear a filter to see more.'}</p>
                    ) : null}

                    {GALLERY_KINDS.map((group) => {
                        const items = shown.filter((g) => g.kind === group.value);

                        return items.length ? (
                            <div key={group.value} className="directory-group">
                                <h2>{group.label}</h2>
                                {group.note ? <p className="card-note">{group.note}</p> : null}
                                <div className="activity-grid grid">
                                    {items.map((gallery) => (
                                        <Link key={gallery.slug} href={route('galleries.show', gallery.slug)} className="card activity-card">
                                            <CardBody gallery={gallery} />
                                        </Link>
                                    ))}
                                </div>
                            </div>
                        ) : null;
                    })}

                    <p className="card-note">
                        These details come from the places&rsquo; own pages and directories. Nobody has phoned or visited, so hours, exhibitions and
                        even whether a place is still open may have changed. Check with the gallery before you go.
                    </p>
                </div>
            </section>
        </PublicLayout>
    );
}
