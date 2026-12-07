import { byline, initials, milesText, typeMeta, type ArtCard, type ArtistCard, type Picture, type Placed } from '@/lib/mrv/art';
import { classes } from '@/lib/mrv/classes';
import { Link } from '@inertiajs/react';
import { useState } from 'react';

/** Says a picture is shown while the site is private but may not be published yet. */
export function PermissionBadge({ picture }: { picture: Picture }) {
    return picture.approved ? null : <span className="arts-unapproved">Awaiting permission</span>;
}

/**
 * The picture area of a card or page: the picture, or a panel in the type's color when there is none (or when the
 * linked picture no longer loads). Linked pictures are asked for without saying which site is asking.
 */
export function Frame({ picture, type, alt, className }: { picture: Picture | null; type: string; alt: string; className?: string }) {
    const [broken, setBroken] = useState(false);
    const meta = typeMeta(type);

    return (
        <div className={classes('arts-frame', className)}>
            {picture && !broken ? (
                <>
                    <img src={picture.url} alt={alt} loading="lazy" referrerPolicy="no-referrer" onError={() => setBroken(true)} />
                    <PermissionBadge picture={picture} />
                </>
            ) : (
                <div className="arts-frame-empty" style={{ background: meta.color }}>
                    <span className="arts-frame-type">{meta.label}</span>
                    <span className="arts-frame-note">Photo wanted</span>
                </div>
            )}
        </div>
    );
}

export function ArtCardLink({ card, miles = null }: { card: ArtCard; miles?: number | null }) {
    const meta = typeMeta(card.type);
    const by = byline(card);

    return (
        <Link href={route('art.show', card.code)} className="arts-card">
            <Frame picture={card.picture} type={card.type} alt={card.title} />
            <div className="arts-card-body">
                <div className="arts-eyebrow" style={{ color: meta.color }}>
                    {meta.label} · {card.town}
                </div>
                <h3>{card.title}</h3>
                <p className="arts-by">{by ? `By ${by}` : 'Artist not yet identified'}</p>
                <p className="arts-meta">{[card.year, milesText(miles, card.precision)].filter(Boolean).join(' · ')}</p>
                <div className="arts-chips">
                    {card.statusLabel ? <span className={classes('arts-chip', `arts-chip-${card.status}`)}>{card.statusLabel}</span> : null}
                    {card.artists.length ? <span className="arts-chip">Artist profile</span> : null}
                    {card.pictureCount > 1 ? <span className="arts-chip">{card.pictureCount} photos</span> : null}
                    {card.route66 ? <span className="arts-chip">Route 66</span> : null}
                </div>
                <span className="arts-more">View details &rarr;</span>
            </div>
        </Link>
    );
}

export function ArtGrid({ items }: { items: Placed[] }) {
    return (
        <div className="arts-grid">
            {items.map(({ card, miles }) => (
                <ArtCardLink key={card.code} card={card} miles={miles} />
            ))}
        </div>
    );
}

export function ArtTable({ items }: { items: Placed[] }) {
    return (
        <div style={{ overflowX: 'auto' }}>
            <table className="art-table">
                <thead>
                    <tr>
                        <th>Title</th>
                        <th>Artist</th>
                        <th>Type</th>
                        <th>Town</th>
                        <th>Year</th>
                        <th>Distance</th>
                    </tr>
                </thead>
                <tbody>
                    {items.map(({ card, miles }) => (
                        <tr key={card.code}>
                            <td>
                                <Link href={route('art.show', card.code)}>{card.title}</Link>
                                {card.statusLabel ? <div className="arts-table-status">{card.statusLabel}</div> : null}
                            </td>
                            <td>{byline(card) || '—'}</td>
                            <td>
                                <span className="table-type-swatch" style={{ background: typeMeta(card.type).color }}></span>
                                {typeMeta(card.type).label}
                            </td>
                            <td>{card.town}</td>
                            <td>{card.year || '—'}</td>
                            <td>{milesText(miles, card.precision) || '—'}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

/** The artist's portrait, or their initials. */
export function Monogram({ name, picture = null, large = false }: { name: string; picture?: Picture | null; large?: boolean }) {
    const [broken, setBroken] = useState(false);
    const shape = classes('arts-monogram', large && 'arts-monogram-large');

    return picture && !broken ? (
        <img className={shape} src={picture.url} alt="" referrerPolicy="no-referrer" onError={() => setBroken(true)} />
    ) : (
        <span className={shape} aria-hidden="true">
            {initials(name)}
        </span>
    );
}

export function ArtistCardLink({ artist }: { artist: ArtistCard }) {
    return (
        <Link href={route('artists.show', artist.code)} className="arts-card arts-artist-card">
            <div className="arts-card-body">
                <div className="arts-artist-head">
                    <Monogram name={artist.name} picture={artist.picture} />
                    <div>
                        <h3>{artist.name}</h3>
                        <p className="arts-by">{artist.role}</p>
                    </div>
                </div>
                <p className="arts-meta">
                    {artist.workCount === 1 ? '1 public work' : `${artist.workCount} public works`} · {artist.towns.join(', ')}
                </p>
                <div className="arts-chips">
                    {artist.group ? <span className="arts-chip">Group</span> : null}
                    {artist.memorial ? <span className="arts-chip">In memoriam</span> : null}
                    {artist.hasWebsite ? <span className="arts-chip">Website</span> : null}
                </div>
                <span className="arts-more">View profile &rarr;</span>
            </div>
        </Link>
    );
}
