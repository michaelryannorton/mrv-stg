import { DirectoryHero } from '@/components/mrv/directory-hero';
import { resolveNav } from '@/components/mrv/navigation';
import CardPicture from '@/components/museums/card-picture';
import PublicLayout from '@/layouts/public-layout';
import { replaceSearch } from '@/lib/mrv/address';
import {
    ACCESS_CHOICES,
    browseOutings,
    isNarrowed,
    NO_OUTING_CHOICES,
    outingOptions,
    outingQuery,
    parseOutingChoices,
    type OutingCard,
    type OutingChoices,
} from '@/lib/outdoors';
import { Head, Link } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

const DESCRIPTION = 'Parks, trails, lakes, campgrounds and outdoor programs in the Mojave River Valley and the mountains and desert around it.';

function CardBody({ outing }: { outing: OutingCard }) {
    return (
        <>
            <CardPicture picture={outing.picture} name={outing.name} placeholder={false} />
            <div className="activity-eyebrow">{outing.kind}</div>
            <h3>{outing.name}</h3>
            {outing.summary ? <p>{outing.summary}</p> : <p>{outing.activities.join(' · ')}</p>}
            {outing.access === 'check' ? <span className="activity-soon-badge">{outing.access_label}</span> : null}
            <dl className="activity-facts">
                <div>
                    <dt>Where</dt>
                    <dd>{outing.locality}</dd>
                </div>
                {outing.access !== 'check' ? (
                    <div>
                        <dt>Visiting</dt>
                        <dd>{outing.access_label}</dd>
                    </div>
                ) : null}
                {outing.length ? (
                    <div>
                        <dt>Length</dt>
                        <dd>{outing.length}</dd>
                    </div>
                ) : null}
                {outing.parts > 0 ? (
                    <div>
                        <dt>Inside</dt>
                        <dd>{outing.parts === 1 ? '1 more place' : `${outing.parts} more places`}</dd>
                    </div>
                ) : null}
            </dl>
        </>
    );
}

export default function OutdoorsIndex({ outings, preview = false }: { outings: OutingCard[]; preview?: boolean }) {
    const { pages, account } = resolveNav(preview);
    const [choices, setChoices] = useState<OutingChoices>(() => parseOutingChoices(typeof window === 'undefined' ? '' : window.location.search));

    useEffect(() => replaceSearch(outingQuery(choices)), [choices]);

    const change = (next: Partial<OutingChoices>) => setChoices((current) => ({ ...current, ...next }));
    const shown = useMemo(() => browseOutings(outings, choices), [outings, choices]);
    const regions = useMemo(() => outingOptions(outings, 'region'), [outings]);
    const activities = useMemo(() => outingOptions(outings, 'activity'), [outings]);
    const kinds = useMemo(() => outingOptions(outings, 'kind'), [outings]);

    return (
        <PublicLayout activeId="outdoors" pages={pages} account={account}>
            <Head title="Outdoors — Mojave River Valley">
                <meta head-key="description" name="description" content={DESCRIPTION} />
            </Head>

            <DirectoryHero eyebrow="Recreation" title="Outdoors in the high desert">
                Parks, trails, lakes, campgrounds, courses and outdoor programs in the valley, and in the mountains and desert within about an hour of
                it. Conditions change, so each page says what we could not confirm.
            </DirectoryHero>

            <section className="alt">
                <div className="mrv-container">
                    <div className="control-row event-filters">
                        <label className="event-filter event-search">
                            <span className="control-row-label">Search</span>
                            <input
                                className="select"
                                type="search"
                                placeholder="Name, town or activity"
                                value={choices.q}
                                onChange={(e) => change({ q: e.target.value })}
                            />
                        </label>
                        <label className="event-filter">
                            <span className="control-row-label">Area</span>
                            <select className="select" value={choices.region} onChange={(e) => change({ region: e.target.value })}>
                                <option value="">All areas</option>
                                {regions.map((o) => (
                                    <option key={o.value} value={o.value}>
                                        {o.value} ({o.count})
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="event-filter">
                            <span className="control-row-label">Activity</span>
                            <select className="select" value={choices.activity} onChange={(e) => change({ activity: e.target.value })}>
                                <option value="">All activities</option>
                                {activities.map((o) => (
                                    <option key={o.value} value={o.value}>
                                        {o.value} ({o.count})
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="event-filter">
                            <span className="control-row-label">Kind of place</span>
                            <select className="select" value={choices.kind} onChange={(e) => change({ kind: e.target.value })}>
                                <option value="">All kinds</option>
                                {kinds.map((o) => (
                                    <option key={o.value} value={o.value}>
                                        {o.value} ({o.count})
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="event-filter">
                            <span className="control-row-label">Visiting</span>
                            <select className="select" value={choices.access} onChange={(e) => change({ access: e.target.value })}>
                                <option value="">Any</option>
                                {ACCESS_CHOICES.map((o) => (
                                    <option key={o.value} value={o.value}>
                                        {o.label}
                                    </option>
                                ))}
                            </select>
                        </label>
                        {isNarrowed(choices) ? (
                            <div className="event-filter">
                                <button type="button" className="btn-toggle" onClick={() => setChoices(NO_OUTING_CHOICES)}>
                                    Clear filters
                                </button>
                            </div>
                        ) : null}
                    </div>

                    <p className="card-note" role="status">
                        {shown.length === outings.length ? `${outings.length} places.` : `${shown.length} of ${outings.length} places match.`}
                    </p>

                    {shown.length === 0 ? (
                        <p>{outings.length === 0 ? 'No places are listed yet.' : 'No place matches those choices. Clear a filter to see more.'}</p>
                    ) : (
                        <div className="activity-grid grid">
                            {shown.map((outing) => (
                                <Link key={outing.slug} href={route('outdoors.show', outing.slug)} className="card activity-card">
                                    <CardBody outing={outing} />
                                </Link>
                            ))}
                        </div>
                    )}

                    <p className="card-note">
                        These details come from published sources and have mostly not been confirmed with the people who manage the places. Trails
                        close for weather, fire and repair, fees change, and some land is private. Check with the manager before a special trip.
                    </p>
                </div>
            </section>
        </PublicLayout>
    );
}
