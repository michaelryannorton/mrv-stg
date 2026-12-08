import { ArtCardLink, Monogram, PermissionBadge } from '@/components/mrv/art';
import { mapBoxStyle } from '@/components/mrv/directory-hero';
import { MarkerMapView } from '@/components/mrv/map';
import { resolveNav } from '@/components/mrv/navigation';
import PublicLayout from '@/layouts/public-layout';
import { artPins, type ArtCard, type ArtistPage, type Showing } from '@/lib/mrv/art';
import { Head, Link } from '@inertiajs/react';
import { Fragment, useMemo } from 'react';

interface Props {
    artist: ArtistPage;
    works: ArtCard[];
    shows: { current: Showing[]; past: Showing[] };
    collaborators: { code: string; name: string; shared: number }[];
    preview?: boolean;
}

function Shows({ shows }: { shows: Showing[] }) {
    return (
        <ul className="arts-shows">
            {shows.map((show) => (
                <li key={show.id}>
                    <div className="arts-eyebrow">{[show.dates, show.coming ? 'Coming' : ''].filter(Boolean).join(' · ')}</div>
                    <h3>{show.title}</h3>
                    <p>{[show.venue, show.address, show.town].filter(Boolean).join(', ')}</p>
                    {show.details ? <p>{show.details}</p> : null}
                    {show.with.length ? (
                        <p className="card-note">
                            With{' '}
                            {show.with.map((other, i) => (
                                <Fragment key={other.code}>
                                    {i ? ', ' : ''}
                                    <Link href={route('artists.show', other.code)}>{other.name}</Link>
                                </Fragment>
                            ))}
                        </p>
                    ) : null}
                    {show.url ? (
                        <a href={show.url} target="_blank" rel="noopener noreferrer">
                            More about this show &rarr;
                        </a>
                    ) : null}
                </li>
            ))}
        </ul>
    );
}

export default function ArtistShow({ artist, works, shows, collaborators, preview = false }: Props) {
    const { pages, account } = resolveNav(preview);
    const markers = useMemo(() => artPins(works, (code) => route('art.show', code)), [works]);
    const fitPoints = useMemo(() => markers.map((m) => [m.lat, m.lon] as [number, number]), [markers]);
    const years = works.map((w) => Number(w.year)).filter(Boolean);
    const span = years.length ? [...new Set([Math.min(...years), Math.max(...years)])].join('–') : '';

    return (
        <PublicLayout activeId="artists" pages={pages} account={account}>
            <Head title={`${artist.name} — Local Artists — Mojave River Valley`}>
                <meta head-key="description" name="description" content={`${artist.name}, ${artist.role}.`} />
            </Head>

            <div className="arts-backbar">
                <div className="mrv-container">
                    <Link href={route('artists.index')}>&larr; All artists</Link>
                </div>
            </div>

            <div className="mrv-container arts-detail">
                <header className="arts-artist-title">
                    <Monogram name={artist.name} picture={artist.picture} large />
                    <div>
                        <div className="arts-eyebrow">{artist.role}</div>
                        <h1>{artist.name}</h1>
                        <p className="arts-by">{artist.basedIn}</p>
                        <div className="arts-chips">
                            {artist.group ? <span className="arts-chip">Group</span> : null}
                            {artist.memorial ? <span className="arts-chip">In memoriam</span> : null}
                            <span className="arts-chip">{artist.workCount === 1 ? '1 public work' : `${artist.workCount} public works`}</span>
                            {span ? <span className="arts-chip">{span}</span> : null}
                        </div>
                        {artist.website || artist.links.length ? (
                            <p className="arts-links">
                                {artist.website ? (
                                    <a className="btn-toggle" href={artist.website} target="_blank" rel="noopener noreferrer">
                                        Visit website &rarr;
                                    </a>
                                ) : null}
                                {artist.links.map((link) => (
                                    <a key={link.url} className="btn-toggle" href={link.url} target="_blank" rel="noopener noreferrer">
                                        {link.label} &rarr;
                                    </a>
                                ))}
                            </p>
                        ) : null}
                    </div>
                </header>

                <section className="arts-section">
                    <h2>About</h2>
                    {artist.bio ? (
                        <p className="arts-bio">{artist.bio}</p>
                    ) : (
                        <p className="arts-empty">No biography yet. It will be written with the artist.</p>
                    )}
                </section>

                {artist.pictures.length ? (
                    <section className="arts-section">
                        <h2>Photos</h2>
                        <div className="arts-gallery">
                            {artist.pictures.map((picture) => (
                                <figure key={picture.url}>
                                    <div className="arts-frame">
                                        <img src={picture.url} alt={artist.name} loading="lazy" referrerPolicy="no-referrer" />
                                        <PermissionBadge picture={picture} />
                                    </div>
                                    <p className="arts-credit">Photo: {picture.credit}</p>
                                </figure>
                            ))}
                        </div>
                    </section>
                ) : null}

                <section className="arts-section">
                    <h2>Public art</h2>
                    <div className="arts-grid">
                        {works.map((card) => (
                            <ArtCardLink key={card.code} card={card} />
                        ))}
                    </div>
                    {markers.length ? (
                        <MarkerMapView
                            id="artist-map"
                            style={mapBoxStyle(360)}
                            markers={markers}
                            fitPoints={fitPoints}
                            fit={{ padding: 30, maxZoom: 13 }}
                        />
                    ) : null}
                </section>

                {collaborators.length ? (
                    <section className="arts-section">
                        <h2>Has worked with</h2>
                        <div className="arts-chips">
                            {collaborators.map((other) => (
                                <Link key={other.code} className="arts-chip arts-chip-link" href={route('artists.show', other.code)}>
                                    {other.name} · {other.shared === 1 ? '1 work' : `${other.shared} works`}
                                </Link>
                            ))}
                        </div>
                    </section>
                ) : null}

                <section className="arts-section">
                    <h2>Shows and exhibitions</h2>
                    {shows.current.length ? (
                        <Shows shows={shows.current} />
                    ) : (
                        <p className="arts-empty">
                            {shows.past.length
                                ? 'Nothing on view now.'
                                : 'Nothing listed yet. Work on view at a gallery, café or other venue will appear here.'}
                        </p>
                    )}
                    {shows.past.length ? (
                        <>
                            <h3>Past shows</h3>
                            <Shows shows={shows.past} />
                        </>
                    ) : null}
                </section>

                <section className="arts-section">
                    <h2>Upcoming events</h2>
                    <p className="arts-empty">Nothing listed yet.</p>
                </section>

                <p className="census-notice">
                    Map points and distances: This product uses the Census Bureau Data API but is not endorsed or certified by the Census Bureau.
                </p>
            </div>
        </PublicLayout>
    );
}
