import { MarkerMapView } from '@/components/mrv/map';
import CardPicture from '@/components/museums/card-picture';
import { escapeHtml } from '@/lib/mrv/html';
import { type PointMarker } from '@/lib/mrv/leaflet-map';
import { mapped, type MuseumCard } from '@/lib/museums';
import { Link } from '@inertiajs/react';
import { useMemo, useState } from 'react';

const FIT = { padding: 30, maxZoom: 11 };

/**
 * The museums that can be walked into, one marker each. A museum with no point, or one a visitor cannot simply turn up
 * at, is counted and can be listed under the map. Points are approximate, which the note says.
 */
export default function MuseumMap({ museums }: { museums: MuseumCard[] }) {
    const { placed, unplaced } = useMemo(() => mapped(museums), [museums]);
    const [listUnplaced, setListUnplaced] = useState(false);

    const markers = useMemo<PointMarker[]>(
        () =>
            placed.map((m) => ({
                lat: m.point![0],
                lon: m.point![1],
                radius: 8,
                fillColor: '#C1592F',
                fillOpacity: 0.85,
                tooltip: escapeHtml(m.name),
                popup:
                    (m.picture
                        ? `<img class="museum-map-popup-img" src="${escapeHtml(m.picture.src)}" alt="" width="180" height="${Math.round((180 * m.picture.height) / m.picture.width)}" loading="lazy"><br>`
                        : '') +
                    `<strong>${escapeHtml(m.name)}</strong><br>${escapeHtml(m.community)} · ${escapeHtml(m.visit_label)}` +
                    `<br><a href="${escapeHtml(route('museums.show', m.slug))}">See the museum&rsquo;s page</a>`,
            })),
        [placed],
    );
    const fitPoints = useMemo(() => placed.map((m) => m.point as [number, number]), [placed]);

    return (
        <>
            <p className="card-note">
                {placed.length} {placed.length === 1 ? 'place' : 'places'} on the map. Select a marker for its name and a link to its page. Positions
                are approximate: check the address before you set out.
            </p>
            {placed.length > 0 ? <MarkerMapView className="museum-map" markers={markers} fitPoints={fitPoints} fit={FIT} refitOnChange /> : null}

            {unplaced.length > 0 ? (
                <div className="event-unplaced">
                    <p className="card-note">
                        {unplaced.length} {unplaced.length === 1 ? 'place is' : 'places are'} not on the map: no point yet, or a place you cannot
                        simply walk into.{' '}
                        <button
                            type="button"
                            className="event-more-inline"
                            aria-expanded={listUnplaced}
                            onClick={() => setListUnplaced(!listUnplaced)}
                        >
                            {listUnplaced ? 'Hide them' : 'List them'}
                        </button>
                    </p>
                    {listUnplaced ? (
                        <div className="activity-grid grid">
                            {unplaced.map((m) => (
                                <Link key={m.slug} href={route('museums.show', m.slug)} className="card activity-card">
                                    <CardPicture picture={m.picture} name={m.name} />
                                    <div className="activity-eyebrow">{m.topic_label || m.category}</div>
                                    <h3>{m.name}</h3>
                                    <p>
                                        {m.community} · {m.visit_label}
                                    </p>
                                </Link>
                            ))}
                        </div>
                    ) : null}
                </div>
            ) : null}
        </>
    );
}
