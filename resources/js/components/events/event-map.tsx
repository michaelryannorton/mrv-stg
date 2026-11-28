import EventCards, { CARD_STEP } from '@/components/events/event-cards';
import { MarkerMapView } from '@/components/mrv/map';
import { countPhrase, groupSeries, mapPlaces, openingPoints, type Point } from '@/lib/events-browse';
import { popupHtml } from '@/lib/events-popup';
import { escapeHtml } from '@/lib/mrv/html';
import { type PointMarker } from '@/lib/mrv/leaflet-map';
import { type EventItem } from '@/types/event';
import { useMemo, useState } from 'react';

const FIT = { padding: 30, maxZoom: 12 };

interface EventMapProps {
    /** Filtered and sorted. */
    events: EventItem[];
    origin: Point | null;
    today: string;
    /** The visitor chose cities or a distance, so the map shows all of what matches. */
    narrowed: boolean;
}

/** One marker per place, sized by its number of events; what cannot be mapped is counted and can be listed. */
export default function EventMap({ events, origin, today, narrowed }: EventMapProps) {
    const { places, unplaced } = useMemo(() => mapPlaces(events), [events]);
    const [listUnplaced, setListUnplaced] = useState(false);
    const [limit, setLimit] = useState(CARD_STEP);

    const markers = useMemo<PointMarker[]>(() => {
        const list: PointMarker[] = places.map((place) => ({
            lat: place.point[0],
            lon: place.point[1],
            radius: Math.min(14, 6 + Math.sqrt(place.events.length) * 0.8),
            fillColor: '#C1592F',
            fillOpacity: 0.85,
            tooltip: `${escapeHtml(place.name)} (${place.events.length})`,
            popup: popupHtml(place, origin),
        }));
        if (origin) {
            list.push({
                lat: origin[0],
                lon: origin[1],
                radius: 7,
                fillColor: '#4E7C9B',
                fillOpacity: 1,
                tooltip: 'You',
                popup: 'Distances are measured from here.',
            });
        }
        return list;
    }, [places, origin]);

    const fitPoints = useMemo(
        () =>
            openingPoints(
                places.map((place) => place.point),
                narrowed,
            ),
        [places, narrowed],
    );
    const mapped = useMemo(() => places.flatMap((place) => place.events), [places]);

    return (
        <>
            <p className="card-note">
                {countPhrase(mapped)} at {places.length} {places.length === 1 ? 'place' : 'places'}. Select a marker to list them.
            </p>
            <MarkerMapView className="events-map" markers={markers} fitPoints={fitPoints} fit={FIT} refitOnChange />

            {unplaced.length > 0 && (
                <div className="event-unplaced">
                    <p className="card-note">
                        {countPhrase(unplaced)} {groupSeries(unplaced).length === 1 ? 'is' : 'are'} not on the map: online, or at a place with no map
                        point.{' '}
                        <button
                            type="button"
                            className="event-more-inline"
                            aria-expanded={listUnplaced}
                            onClick={() => setListUnplaced(!listUnplaced)}
                        >
                            {listUnplaced ? 'Hide them' : 'List them'}
                        </button>
                    </p>
                    {listUnplaced && (
                        <EventCards events={unplaced} sort="date" descending={false} origin={origin} today={today} limit={limit} onMore={setLimit} />
                    )}
                </div>
            )}
        </>
    );
}
