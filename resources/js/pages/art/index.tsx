import DistanceFilter from '@/components/events/distance-filter';
import { useOrigin } from '@/components/events/use-origin';
import { ArtGrid, ArtTable } from '@/components/mrv/art';
import { DirectoryHero, mapBoxStyle } from '@/components/mrv/directory-hero';
import { MarkerMapView } from '@/components/mrv/map';
import { resolveNav } from '@/components/mrv/navigation';
import PublicLayout from '@/layouts/public-layout';
import { replaceSearch } from '@/lib/mrv/address';
import {
    artPins,
    artQuery,
    browseArt,
    DEFAULT_ZIP,
    NO_ART_CHOICES,
    optionsOf,
    parseArtChoices,
    SORT_LABELS,
    SORTS,
    TYPE_META,
    VIEW_LABELS,
    VIEWS,
    type ArtCard,
    type ArtChoices,
    type ArtSort,
} from '@/lib/mrv/art';
import { classes } from '@/lib/mrv/classes';
import { Head, Link } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

const DESCRIPTION = 'Murals, sculptures, memorials and other public art across the Mojave River Valley region.';
const PAGE = 48;

export default function ArtIndex({ artworks, preview = false }: { artworks: ArtCard[]; preview?: boolean }) {
    const { pages, account } = resolveNav(preview);
    const [choices, setChoices] = useState<ArtChoices>(() => parseArtChoices(typeof window === 'undefined' ? '' : window.location.search));
    const [shown, setShown] = useState(PAGE);
    const from = useOrigin(DEFAULT_ZIP);
    const point = from.origin?.point ?? null;

    useEffect(() => replaceSearch(artQuery(choices)), [choices]);

    const change = (next: Partial<ArtChoices>) => {
        setChoices((current) => ({ ...current, ...next }));
        setShown(PAGE);
    };

    const items = useMemo(() => browseArt(artworks, choices, point, from.radius), [artworks, choices, point, from.radius]);
    const towns = useMemo(() => optionsOf(artworks, 'town'), [artworks]);
    const types = useMemo(() => optionsOf(artworks, 'type'), [artworks]);

    const markers = useMemo(
        () =>
            artPins(
                items.map((i) => i.card),
                (code) => route('art.show', code),
            ),
        [items],
    );
    const fitPoints = useMemo(() => markers.map((m) => [m.lat, m.lon] as [number, number]), [markers]);
    const unpinned = items.filter((i) => i.card.precision === 'approximate' || !i.card.point).length;
    const narrowed = artQuery({ ...choices, view: 'card', sort: 'distance' }) !== '' || from.radius !== null;

    return (
        <PublicLayout activeId="art" pages={pages} account={account}>
            <Head title="Public Art — Mojave River Valley">
                <meta head-key="description" name="description" content={DESCRIPTION} />
            </Head>

            <DirectoryHero eyebrow="Local Arts" title="Public art across the valley">
                Murals, sculpture, memorials and roadside art, and the people who made them.{' '}
                <Link href={route('artists.index')}>Meet the artists</Link>.
            </DirectoryHero>

            <section className="alt">
                <div className="mrv-container">
                    <div className="control-row view-switch">
                        <span className="control-row-label">View:</span>
                        <div className="map-controls">
                            {VIEWS.map((view) => (
                                <button
                                    key={view}
                                    type="button"
                                    className={classes('btn-toggle', choices.view === view && 'active')}
                                    aria-pressed={choices.view === view}
                                    onClick={() => change({ view })}
                                >
                                    {VIEW_LABELS[view]}
                                </button>
                            ))}
                        </div>
                    </div>

                    <div className="control-row event-filters">
                        <label className="event-filter event-search">
                            <span className="control-row-label">Search</span>
                            <input
                                className="select"
                                type="search"
                                placeholder="Title, artist, place or subject"
                                value={choices.q}
                                onChange={(e) => change({ q: e.target.value })}
                            />
                        </label>
                        <label className="event-filter">
                            <span className="control-row-label">Town</span>
                            <select className="select" value={choices.town} onChange={(e) => change({ town: e.target.value })}>
                                <option value="">All towns</option>
                                {towns.map((t) => (
                                    <option key={t.value} value={t.value}>
                                        {t.value} ({t.count})
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="event-filter">
                            <span className="control-row-label">Type</span>
                            <select className="select" value={choices.type} onChange={(e) => change({ type: e.target.value })}>
                                <option value="">All types</option>
                                {types.map((t) => (
                                    <option key={t.value} value={t.value}>
                                        {TYPE_META[t.value]?.label ?? t.value} ({t.count})
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="event-filter">
                            <span className="control-row-label">Sort</span>
                            <select className="select" value={choices.sort} onChange={(e) => change({ sort: e.target.value as ArtSort })}>
                                {SORTS.map((s) => (
                                    <option key={s} value={s}>
                                        {SORT_LABELS[s]}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <div className="event-filter">
                            <label className="check">
                                <input type="checkbox" checked={choices.route66} onChange={(e) => change({ route66: e.target.checked })} /> Route 66
                            </label>
                        </div>
                        <div className="event-filter">
                            <label className="check">
                                <input type="checkbox" checked={choices.standing} onChange={(e) => change({ standing: e.target.checked })} /> Leave
                                out planned and removed
                            </label>
                        </div>
                    </div>

                    <DistanceFilter from={from} />

                    <p className="event-count" role="status">
                        {items.length === artworks.length ? `${items.length} works` : `${items.length} of ${artworks.length} works`}
                        {narrowed ? (
                            <>
                                {' · '}
                                <button
                                    type="button"
                                    className="event-more-inline"
                                    onClick={() => {
                                        change({ ...NO_ART_CHOICES, view: choices.view });
                                        from.setRadius(null);
                                    }}
                                >
                                    Clear filters
                                </button>
                            </>
                        ) : null}
                    </p>

                    {items.length === 0 ? (
                        <div className="card">
                            <p className="card-note">Nothing matches. Try fewer filters or a wider distance.</p>
                        </div>
                    ) : null}

                    {choices.view === 'card' ? (
                        <>
                            <ArtGrid items={items.slice(0, shown)} />
                            {items.length > shown ? (
                                <p style={{ textAlign: 'center', marginTop: '20px' }}>
                                    <button type="button" className="btn-toggle" onClick={() => setShown(shown + PAGE)}>
                                        Show more ({items.length - shown} left)
                                    </button>
                                </p>
                            ) : null}
                        </>
                    ) : null}

                    {choices.view === 'table' ? <ArtTable items={items} /> : null}

                    {choices.view === 'map' ? (
                        <>
                            <div className="map-legend">
                                {types.map((t) => (
                                    <span key={t.value} className="map-legend-item">
                                        <span className="swatch" style={{ background: TYPE_META[t.value]?.color }}></span>
                                        {TYPE_META[t.value]?.label ?? t.value}
                                    </span>
                                ))}
                            </div>
                            <MarkerMapView
                                id="art-map"
                                style={mapBoxStyle(560)}
                                markers={markers}
                                fitPoints={fitPoints}
                                fit={{ padding: 30, maxZoom: 12 }}
                                refitOnChange
                            />
                            {unpinned ? (
                                <p className="card-note" style={{ marginTop: '8px' }}>
                                    {unpinned} of these are known only to their ZIP code and are not on the map.
                                </p>
                            ) : null}
                        </>
                    ) : null}

                    <p className="census-notice">
                        Map points and distances: This product uses the Census Bureau Data API but is not endorsed or certified by the Census Bureau.
                    </p>
                </div>
            </section>
        </PublicLayout>
    );
}
