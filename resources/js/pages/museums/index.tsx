import { DirectoryHero } from '@/components/mrv/directory-hero';
import { resolveNav } from '@/components/mrv/navigation';
import CardPicture from '@/components/museums/card-picture';
import MuseumMap from '@/components/museums/museum-map';
import PublicLayout from '@/layouts/public-layout';
import { replaceSearch } from '@/lib/mrv/address';
import { classes } from '@/lib/mrv/classes';
import {
    ACCESS_OPTIONS,
    browseMuseums,
    isNarrowed,
    museumOptions,
    museumQuery,
    NO_MUSEUM_CHOICES,
    parseMuseumChoices,
    type MuseumCard,
    type MuseumChoices,
} from '@/lib/museums';
import { Head, Link } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

const DESCRIPTION = 'Museums, visitor centers and heritage sites in the Mojave River Valley and the High Desert around it.';

function CardBody({ museum }: { museum: MuseumCard }) {
    return (
        <>
            <CardPicture picture={museum.picture} name={museum.name} />
            <div className="activity-eyebrow">{museum.topic_label || museum.category}</div>
            <h3>{museum.name}</h3>
            <p>{museum.summary}</p>
            {museum.notice ? <span className="activity-soon-badge">{museum.notice}</span> : null}
            <dl className="activity-facts">
                <div>
                    <dt>Where</dt>
                    <dd>{museum.community}</dd>
                </div>
                {museum.notice === museum.visit_label ? null : (
                    <div>
                        <dt>Visit</dt>
                        <dd>{museum.visit_label}</dd>
                    </div>
                )}
                <div>
                    <dt>Cost</dt>
                    <dd>{museum.cost}</dd>
                </div>
            </dl>
        </>
    );
}

export default function MuseumsIndex({ museums, preview = false }: { museums: MuseumCard[]; preview?: boolean }) {
    const { pages, account } = resolveNav(preview);
    const [choices, setChoices] = useState<MuseumChoices>(() => parseMuseumChoices(typeof window === 'undefined' ? '' : window.location.search));

    useEffect(() => replaceSearch(museumQuery(choices)), [choices]);

    const change = (next: Partial<MuseumChoices>) => setChoices((current) => ({ ...current, ...next }));
    const shown = useMemo(() => browseMuseums(museums, choices), [museums, choices]);
    const communities = useMemo(() => museumOptions(museums, 'community'), [museums]);
    const topics = useMemo(() => museumOptions(museums, 'topic'), [museums]);
    const narrowed = isNarrowed(choices);

    return (
        <PublicLayout activeId="museums" pages={pages} account={account}>
            <Head title="Museums — Mojave River Valley">
                <meta head-key="description" name="description" content={DESCRIPTION} />
            </Head>

            <DirectoryHero eyebrow="Recreation" title="Museums of the high desert">
                Local history, railroads and Route 66, aviation, desert nature and art, in the valley and the towns around it. Each page says when and
                how you can visit, and where we could not confirm it.
            </DirectoryHero>

            <section className="alt">
                <div className="mrv-container">
                    <div className="control-row event-filters">
                        <label className="event-filter event-search">
                            <span className="control-row-label">Search</span>
                            <input
                                className="select"
                                type="search"
                                placeholder="Name, town or subject"
                                value={choices.q}
                                onChange={(e) => change({ q: e.target.value })}
                            />
                        </label>
                        <label className="event-filter">
                            <span className="control-row-label">Town</span>
                            <select className="select" value={choices.community} onChange={(e) => change({ community: e.target.value })}>
                                <option value="">All towns</option>
                                {communities.map((c) => (
                                    <option key={c.value} value={c.value}>
                                        {c.label} ({c.count})
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="event-filter">
                            <span className="control-row-label">Subject</span>
                            <select className="select" value={choices.topic} onChange={(e) => change({ topic: e.target.value })}>
                                <option value="">All subjects</option>
                                {topics.map((t) => (
                                    <option key={t.value} value={t.value}>
                                        {t.label} ({t.count})
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="event-filter">
                            <span className="control-row-label">Visiting</span>
                            <select className="select" value={choices.access} onChange={(e) => change({ access: e.target.value })}>
                                <option value="">Any</option>
                                {ACCESS_OPTIONS.map((o) => (
                                    <option key={o.value} value={o.value}>
                                        {o.label}
                                    </option>
                                ))}
                            </select>
                        </label>
                        {narrowed ? (
                            <div className="event-filter">
                                <button type="button" className="btn-toggle" onClick={() => setChoices({ ...NO_MUSEUM_CHOICES, view: choices.view })}>
                                    Clear filters
                                </button>
                            </div>
                        ) : null}
                    </div>

                    <div className="control-row view-switch" role="group" aria-label="How to show the museums">
                        <span className="control-row-label">View</span>
                        {(
                            [
                                ['cards', 'Cards'],
                                ['map', 'Map'],
                            ] as const
                        ).map(([value, label]) => (
                            <button
                                key={value}
                                type="button"
                                aria-pressed={choices.view === value}
                                className={classes('btn-toggle', choices.view === value && 'active')}
                                onClick={() => change({ view: value })}
                            >
                                {label}
                            </button>
                        ))}
                    </div>

                    <p className="card-note" role="status">
                        {shown.length === museums.length
                            ? `${museums.length} ${museums.length === 1 ? 'place' : 'places'}.`
                            : `${shown.length} of ${museums.length} places match.`}
                    </p>

                    {shown.length === 0 ? (
                        <p>{museums.length === 0 ? 'No places are listed yet.' : 'No place matches those choices. Clear a filter to see more.'}</p>
                    ) : choices.view === 'map' ? (
                        <MuseumMap museums={shown} />
                    ) : (
                        <div className="activity-grid grid">
                            {shown.map((museum) => (
                                <Link key={museum.slug} href={route('museums.show', museum.slug)} className="card activity-card">
                                    <CardBody museum={museum} />
                                </Link>
                            ))}
                        </div>
                    )}

                    <p className="card-note">
                        These details come from published sources and have not all been confirmed with the museums. Hours, fees and access change, so
                        call ahead before a special trip. Pictures are credited on each museum&rsquo;s page.
                    </p>
                    {choices.view === 'map' ? (
                        <>
                            <p className="census-notice">
                                Map points: This product uses the Census Bureau Data API but is not endorsed or certified by the Census Bureau.
                            </p>
                            <p className="census-notice">
                                Geocoding by <a href="https://www.geocod.io/">Geocodio</a>. Address data from public sources including the U.S. Census
                                Bureau, state and local governments, OpenAddresses, © OpenStreetMap contributors, and GeoNames (CC BY 4.0).{' '}
                                <a href="https://www.geocod.io/data-sources/">Source details</a>.
                            </p>
                        </>
                    ) : null}
                </div>
            </section>
        </PublicLayout>
    );
}
