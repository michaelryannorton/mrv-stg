import DistanceFilter from '@/components/events/distance-filter';
import { useOrigin } from '@/components/events/use-origin';
import { DirectoryHero, mapBoxStyle } from '@/components/mrv/directory-hero';
import { MarkerMapView } from '@/components/mrv/map';
import { resolveNav } from '@/components/mrv/navigation';
import PublicLayout from '@/layouts/public-layout';
import { DEFAULT_ZIP } from '@/lib/mrv/art';
import { classes } from '@/lib/mrv/classes';
import {
    ALL_AREAS,
    areasOf,
    browseLights,
    directionsUrl,
    KIND_COLORS,
    KINDS,
    lightPins,
    openingChoices,
    pageTitle,
    readAt,
    type LightChoices,
    type LightPlace,
    type Listed,
    type Season,
} from '@/lib/mrv/holiday';
import { Head, Link } from '@inertiajs/react';
import { useMemo, useState } from 'react';

const DESCRIPTION =
    'A free map of Christmas light displays and holiday events in the Victor Valley and High Desert, with hours, features and directions.';

interface Props {
    places: LightPlace[];
    fetchedAt: string | null;
    mapUrl: string;
    signupsOpen: boolean;
    season: Season;
    preview?: boolean;
}

function PlaceCard({ item }: { item: Listed }) {
    const { place, distance } = item;
    const walkUp = place.walkUp.toLowerCase();

    return (
        <article className="card holiday-card" id={`light-${place.id}`}>
            <div className="arts-eyebrow">
                {[place.kind === 'event' ? place.type || 'Holiday event' : place.town, distance === null ? '' : `${distance.toFixed(1)} mi`]
                    .filter(Boolean)
                    .join(' · ')}
            </div>
            <h3>{place.name}</h3>
            {place.venue || place.address ? (
                <p className="card-note">{[place.venue, place.address, place.address ? place.town : ''].filter(Boolean).join(', ')}</p>
            ) : null}
            {place.hours ? <p className="holiday-when">{place.hours}</p> : null}
            {place.about ? <p className="holiday-text">{place.about}</p> : null}
            {place.notes ? <p className="holiday-text">{place.notes}</p> : null}
            {place.cost ? <p className="holiday-text">Cost: {place.cost}</p> : null}
            {place.radio ? <p className="holiday-text">Tune to {place.radio}.</p> : null}
            {place.organizer ? <p className="card-note">Put on by {place.organizer}</p> : null}
            {place.features.length || walkUp || place.setting || place.ages ? (
                <div className="arts-chips">
                    {walkUp ? (
                        <span className="arts-chip">
                            {walkUp === 'yes' ? 'Walk-up friendly' : walkUp === 'no' ? 'View from the street or car' : place.walkUp}
                        </span>
                    ) : null}
                    {[place.setting, place.ages, ...place.features].filter(Boolean).map((feature) => (
                        <span key={feature} className="arts-chip">
                            {feature}
                        </span>
                    ))}
                </div>
            ) : null}
            <p className="holiday-actions">
                <a href={directionsUrl(place.point)} target="_blank" rel="noopener noreferrer">
                    Directions &rarr;
                </a>
                {place.tickets ? (
                    <a href={place.tickets} target="_blank" rel="noopener noreferrer nofollow">
                        Tickets &rarr;
                    </a>
                ) : null}
                {place.media ? (
                    <a href={place.media} target="_blank" rel="noopener noreferrer nofollow">
                        {place.kind === 'event' ? 'Flyer' : 'Photos'} &rarr;
                    </a>
                ) : null}
                {place.links.map((link) => (
                    <a key={link.url} href={link.url} target="_blank" rel="noopener noreferrer nofollow">
                        {link.label} &rarr;
                    </a>
                ))}
            </p>
        </article>
    );
}

export default function HolidayLights({ places, fetchedAt, mapUrl, signupsOpen, season, preview = false }: Props) {
    const { pages, account } = resolveNav(preview);
    const [choices, setChoices] = useState<LightChoices>(() => openingChoices(places));
    const [copied, setCopied] = useState(false);
    const from = useOrigin(DEFAULT_ZIP, { ownRadius: true });
    const point = from.origin?.point ?? null;

    const change = (next: Partial<LightChoices>) => setChoices((current) => ({ ...current, ...next }));

    const items = useMemo(() => browseLights(places, choices, point, from.radius), [places, choices, point, from.radius]);
    const markers = useMemo(() => lightPins(items), [items]);
    const fitPoints = useMemo(() => markers.map((m) => [m.lat, m.lon] as [number, number]), [markers]);
    const areas = useMemo(() => areasOf(places), [places]);
    const displays = places.filter((p) => p.kind === 'display').length;
    const events = places.length - displays;

    const share = async () => {
        const url = window.location.origin + window.location.pathname;
        try {
            if (navigator.share) {
                await navigator.share({ title: pageTitle(season), url });
                return;
            }
            await navigator.clipboard.writeText(url);
            setCopied(true);
        } catch {
            // The visitor closed the share sheet, or the browser refused the clipboard: nothing to do.
        }
    };

    return (
        <PublicLayout activeId="holiday" pages={pages} account={account}>
            <Head title={pageTitle(season)}>
                <meta head-key="description" name="description" content={DESCRIPTION} />
            </Head>

            <DirectoryHero eyebrow="Holiday Lights" title={`${season.year} High Desert Holiday Light Tour`}>
                Load up the car, turn up the holiday music and go see the lights. This free map shows Christmas light displays and holiday events that
                neighbors around the High Desert have shared.
            </DirectoryHero>

            <section className="alt">
                <div className="mrv-container">
                    <div className="holiday-intro">
                        <p>
                            {places.length ? (
                                <>
                                    <strong>
                                        {displays} light {displays === 1 ? 'display' : 'displays'} and {events} holiday{' '}
                                        {events === 1 ? 'event' : 'events'}
                                    </strong>{' '}
                                    are on the map so far. More are added as they come in, so look again before your next drive.
                                </>
                            ) : (
                                <>The list is not available right now. The tour is also on Google Maps.</>
                            )}
                        </p>
                        <p className="holiday-buttons">
                            {signupsOpen ? (
                                <Link className="btn-toggle active" href={route('holiday.create')}>
                                    Add your display or event
                                </Link>
                            ) : null}
                            <a className="btn-toggle" href={mapUrl} target="_blank" rel="noopener noreferrer">
                                Open in Google Maps
                            </a>
                            <button type="button" className="btn-toggle" onClick={share}>
                                {copied ? 'Link copied' : 'Share with friends'}
                            </button>
                        </p>
                    </div>

                    {places.length ? (
                        <>
                            <div className="control-row view-switch">
                                <span className="control-row-label">Show:</span>
                                <div className="map-controls">
                                    {KINDS.map((kind) => (
                                        <button
                                            key={kind.value}
                                            type="button"
                                            className={classes('btn-toggle', choices.kind === kind.value && 'active')}
                                            aria-pressed={choices.kind === kind.value}
                                            onClick={() => change({ kind: kind.value })}
                                        >
                                            {kind.label}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            <div className="control-row event-filters">
                                <label className="event-filter">
                                    <span className="control-row-label">Area</span>
                                    <select className="select" value={choices.area} onChange={(e) => change({ area: e.target.value })}>
                                        {areas.map((area) => (
                                            <option key={area} value={area}>
                                                {area}
                                            </option>
                                        ))}
                                        <option value={ALL_AREAS}>All areas</option>
                                    </select>
                                </label>
                                <div className="event-filter">
                                    <label className="check">
                                        <input type="checkbox" checked={choices.walkUp} onChange={(e) => change({ walkUp: e.target.checked })} />{' '}
                                        Walk-up friendly
                                    </label>
                                </div>
                                <div className="event-filter">
                                    <label className="check">
                                        <input type="checkbox" checked={choices.music} onChange={(e) => change({ music: e.target.checked })} /> Lights
                                        set to music
                                    </label>
                                </div>
                                <DistanceFilter from={from} />
                            </div>

                            <MarkerMapView
                                id="holiday-map"
                                style={mapBoxStyle(520)}
                                markers={markers}
                                fitPoints={fitPoints}
                                fit={{ padding: 30, maxZoom: 13 }}
                                refitOnChange
                            />
                            <div className="map-legend">
                                <span>
                                    <span className="swatch" style={{ background: KIND_COLORS.display }} /> Light display
                                </span>
                                <span>
                                    <span className="swatch" style={{ background: KIND_COLORS.event }} /> Holiday event
                                </span>
                            </div>

                            <h2 className="holiday-count">{items.length === 1 ? '1 place to visit' : `${items.length} places to visit`}</h2>
                            {items.length ? (
                                <div className="arts-grid arts-grid-wide holiday-grid">
                                    {items.map((item) => (
                                        <PlaceCard key={item.place.id} item={item} />
                                    ))}
                                </div>
                            ) : (
                                <p className="arts-empty">Nothing matches those choices. Try all areas or a longer distance.</p>
                            )}
                            {fetchedAt ? <p className="card-note holiday-read">List updated {readAt(fetchedAt)}.</p> : null}
                        </>
                    ) : null}
                </div>
            </section>

            <section>
                <div className="mrv-container holiday-more">
                    <div>
                        <h2>Before you head out</h2>
                        <ul>
                            <li>Check the hours. Each household sets its own, and wind or rain can turn a display off for the night.</li>
                            <li>These are family homes. Keep driveways clear, keep it quiet and stay off lawns unless you are invited.</li>
                            <li>Drive slowly and watch for kids. Where a display is set to music, dim your headlights and tune in.</li>
                            <li>Bring a jacket. Desert nights get cold.</li>
                        </ul>
                    </div>
                    <div>
                        <h2>Put your lights on the map</h2>
                        {signupsOpen ? (
                            <>
                                <p>
                                    Decorating this year, or hosting a holiday event? Add it to the tour. It is free, and signups are open through
                                    {season.closes}.
                                </p>
                                <p>
                                    <Link className="btn-toggle active" href={route('holiday.create')}>
                                        Sign up
                                    </Link>
                                </p>
                            </>
                        ) : (
                            <p>Signups for {season.year} are closed. Thank you to everyone who shared a location.</p>
                        )}
                        <p className="card-note">
                            Addresses on the map are public. Listings are sent in by the public and are not verified, and the organizers cannot
                            guarantee the safety or behavior of visitors or hosts.
                        </p>
                        <p>
                            <Link href={route('holiday.create', { kind: 'change' })}>Change or remove a listing</Link>
                            {' · '}
                            <Link href={route('holiday.create', { kind: 'question' })}>Ask a question</Link>
                        </p>
                    </div>
                    <p className="census-notice holiday-credit">
                        Some map points: This product uses the Census Bureau Data API but is not endorsed or certified by the Census Bureau. Geocoding
                        by <a href="https://www.geocod.io/">Geocodio</a>. Address data from public sources including the U.S. Census Bureau, state and
                        local governments, OpenAddresses, © OpenStreetMap contributors, and GeoNames (CC BY 4.0).{' '}
                        <a href="https://www.geocod.io/data-sources/">Source details</a>.
                    </p>
                </div>
            </section>
        </PublicLayout>
    );
}
