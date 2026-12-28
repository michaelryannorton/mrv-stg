/** The communities, and one community's days. Only the chosen town is asked for, never the whole table of 36. */
import { fetchJson, MRV_API_BASE, type FetchLike } from '../api';
import { CORRECTED } from '../weather-data';
import { COLUMNS, FIRST_DATE, makeTown, type Row, type Town } from './days';

export interface Place {
    id: number;
    name: string;
    lat: number;
    lon: number;
}
export async function loadPlaces(fetchImpl?: FetchLike): Promise<Place[]> {
    const rows = await fetchJson<Array<Record<string, unknown>>>(`${MRV_API_BASE}/query.php?table=cities&limit=2000`, fetchImpl);

    return rows
        .filter((c) => c.place_type === 'city')
        .map((c) => ({ id: Number(c.id), name: String(c.name), lat: Number(c.latitude), lon: Number(c.longitude) }))
        .sort((a, b) => a.name.localeCompare(b.name));
}

export interface TownHistory {
    /** Null when there are too few days to say what is usual. */
    town: Town | null;
    /** When the newest value was stored ("2026-12-28"). */
    updated: string | null;
}
const kept = new Map<number, Promise<TownHistory>>();
/** Kept for the visit, so going back to a town asks for nothing. A failure is forgotten. */
export function loadTown(place: Place, fetchImpl?: FetchLike): Promise<TownHistory> {
    let answer = kept.get(place.id);
    if (!answer) {
        const columns = ['date', ...COLUMNS, 'updated_at'].join(',');
        const url = `${MRV_API_BASE}/query.php?table=weather_daily&columns=${columns}&city_id=${place.id}&from=${FIRST_DATE}&limit=20000&${CORRECTED}`;
        answer = fetchJson<Array<Row & { updated_at?: string | null }>>(url, fetchImpl).then((rows) => ({
            town: makeTown(place, rows),
            updated: rows.reduce<string | null>((a, r) => (r.updated_at && (!a || r.updated_at > a) ? r.updated_at : a), null)?.slice(0, 10) ?? null,
        }));
        answer.catch(() => kept.delete(place.id));
        kept.set(place.id, answer);
    }

    return answer;
}
