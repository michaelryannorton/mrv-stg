import { useOrigin } from '@/components/events/use-origin';
import { ArtCardLink, ArtistCardLink, Frame, PermissionBadge } from '@/components/mrv/art';
import { mapBoxStyle } from '@/components/mrv/directory-hero';
import { MarkerMapView } from '@/components/mrv/map';
import { resolveNav } from '@/components/mrv/navigation';
import PublicLayout from '@/layouts/public-layout';
import { miles } from '@/lib/events-browse';
import { artPins, DEFAULT_ZIP, milesText, typeMeta, type ArtCard, type ArtistCard, type Artwork, type Picture } from '@/lib/mrv/art';
import { Head, Link } from '@inertiajs/react';
import { Fragment, useMemo } from 'react';

interface Props {
    artwork: Artwork;
    makers: ArtistCard[];
    sameArtist: ArtCard[];
    nearby: ArtCard[];
    preview?: boolean;
}

const Credit = ({ picture }: { picture: Picture }) => (
    <p className="arts-credit">
        Photo:{' '}
        <a href={picture.link} target="_blank" rel="noopener noreferrer">
            {picture.credit}
        </a>
        {picture.license ? ` · ${picture.license}` : ''}
    </p>
);

function Facts({ rows }: { rows: [string, string][] }) {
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

function Strip({ title, cards }: { title: string; cards: ArtCard[] }) {
    return cards.length ? (
        <section className="arts-section">
            <h2>{title}</h2>
            <div className="arts-grid">
                {cards.map((card) => (
                    <ArtCardLink key={card.code} card={card} />
                ))}
            </div>
        </section>
    ) : null;
}

export default function ArtShow({ artwork, makers, sameArtist, nearby, preview = false }: Props) {
    const { pages, account } = resolveNav(preview);
    const from = useOrigin(DEFAULT_ZIP);
    const [hero, ...gallery] = artwork.pictures;
    const meta = typeMeta(artwork.type);

    const distance = from.origin && artwork.point ? milesText(miles(from.origin.point, artwork.point), artwork.precision) : '';
    const where = artwork.point && artwork.precision !== 'approximate' ? artwork.point.join(',') : [artwork.venue, artwork.address].join(', ');
    const pin = useMemo(() => artPins([{ ...artwork, text: '', picture: null, pictureCount: 0 }], (code) => route('art.show', code)), [artwork]);
    const fit = useMemo(() => pin.map((m) => [m.lat, m.lon] as [number, number]), [pin]);

    return (
        <PublicLayout activeId="art" pages={pages} account={account}>
            <Head title={`${artwork.title} — Public Art — Mojave River Valley`}>
                <meta head-key="description" name="description" content={artwork.description || `${meta.label} in ${artwork.town}.`} />
            </Head>

            <div className="arts-backbar">
                <div className="mrv-container">
                    <Link href={route('art.index')}>&larr; All public art</Link>
                </div>
            </div>

            <div className="mrv-container arts-detail">
                <Frame picture={hero ?? null} type={artwork.type} alt={artwork.title} className="arts-hero" />
                {hero ? <Credit picture={hero} /> : null}

                <header className="arts-title">
                    <div className="arts-eyebrow" style={{ color: meta.color }}>
                        {[meta.label, artwork.town, artwork.year].filter(Boolean).join(' · ')}
                    </div>
                    <h1>{artwork.title}</h1>
                    <p className="arts-by">
                        {artwork.artists.length ? (
                            <>
                                By{' '}
                                {artwork.artists.map((a, i) => (
                                    <Fragment key={a.code}>
                                        {i ? ', ' : ''}
                                        <Link href={route('artists.show', a.code)}>{a.name}</Link>
                                    </Fragment>
                                ))}
                            </>
                        ) : artwork.credit ? (
                            `By ${artwork.credit}`
                        ) : (
                            'Artist not yet identified'
                        )}
                    </p>
                    {artwork.statusLabel ? <p className="arts-notice">{artwork.statusLabel}.</p> : null}
                </header>

                <div className="arts-columns">
                    <div>
                        <section className="arts-section">
                            <h2>About this work</h2>
                            <p>{artwork.description || 'No description yet.'}</p>
                            {artwork.themes.length ? (
                                <div className="arts-chips">
                                    {artwork.themes.map((t) => (
                                        <span key={t} className="arts-chip">
                                            {t}
                                        </span>
                                    ))}
                                </div>
                            ) : null}
                        </section>

                        {gallery.length ? (
                            <section className="arts-section">
                                <h2>More photos</h2>
                                <div className="arts-gallery">
                                    {gallery.map((picture) => (
                                        <figure key={picture.url}>
                                            <div className="arts-frame">
                                                <img src={picture.url} alt={artwork.title} loading="lazy" referrerPolicy="no-referrer" />
                                                <PermissionBadge picture={picture} />
                                            </div>
                                            <Credit picture={picture} />
                                        </figure>
                                    ))}
                                </div>
                            </section>
                        ) : null}

                        {makers.length ? (
                            <section className="arts-section">
                                <h2>{makers.length === 1 ? 'The artist' : 'The artists'}</h2>
                                <div className="arts-grid arts-grid-wide">
                                    {makers.map((maker) => (
                                        <ArtistCardLink key={maker.code} artist={maker} />
                                    ))}
                                </div>
                            </section>
                        ) : null}

                        {artwork.sources.length ? (
                            <section className="arts-section">
                                <h2>Sources</h2>
                                <ul className="arts-sources">
                                    {artwork.sources.map((source) => (
                                        <li key={source.url}>
                                            <a href={source.url} target="_blank" rel="noopener noreferrer">
                                                {source.title}
                                            </a>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        ) : null}
                    </div>

                    <aside className="arts-aside">
                        <div className="card">
                            <h2>Visit</h2>
                            <p className="arts-address">
                                {artwork.venue}
                                {artwork.address ? (
                                    <>
                                        <br />
                                        {artwork.address}
                                    </>
                                ) : null}
                            </p>
                            {distance ? (
                                <p className="card-note">
                                    {distance} from {from.origin?.zip ? `ZIP ${from.origin.zip}` : 'your location'}
                                </p>
                            ) : null}
                            <p>
                                <a
                                    href={`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(where)}`}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    Open in Maps &rarr;
                                </a>
                            </p>
                            {pin.length ? (
                                <MarkerMapView
                                    id="art-detail-map"
                                    style={mapBoxStyle(220)}
                                    markers={pin}
                                    fitPoints={fit}
                                    fit={{ padding: 20, maxZoom: 13 }}
                                />
                            ) : (
                                <p className="card-note">The exact spot is not yet known.</p>
                            )}
                            <Facts
                                rows={[
                                    ['Access', artwork.access],
                                    ['Good to know', artwork.accessNotes],
                                    ['Setting', artwork.setting],
                                ]}
                            />
                        </div>
                        <div className="card">
                            <h2>Details</h2>
                            <Facts
                                rows={[
                                    ['Kind', artwork.subtype || meta.label],
                                    ['Year', artwork.year],
                                    ['Materials', artwork.materials],
                                    ['Size', artwork.dimensions],
                                    ['Part of', artwork.program],
                                    ['Commissioned by', artwork.commissionedBy],
                                    ['Hosted by', artwork.hostedBy],
                                    ['Funded by', artwork.fundedBy],
                                    ['Route 66', artwork.route66 ? 'On the Route 66 corridor' : ''],
                                ]}
                            />
                        </div>
                    </aside>
                </div>

                <Strip title="More by the same artists" cards={sameArtist} />
                <Strip title="Nearby" cards={nearby} />
                <p className="census-notice">
                    Map points and distances: This product uses the Census Bureau Data API but is not endorsed or certified by the Census Bureau.
                </p>
            </div>
        </PublicLayout>
    );
}
