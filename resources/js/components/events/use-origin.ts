/**
 * Where the visitor measures distances from: a ZIP code or their device's location, and how far out to look. Both are
 * kept on the device (localStorage) and used in the browser only; neither goes into the address bar or to the server.
 */
import { parseZip, type Point } from '@/lib/events-browse';
import { useCallback, useEffect, useState } from 'react';

const STORE = 'mrv-events-distance';
const POINTS = '/zip/us-zip-points.json';

export interface Origin {
    /** The ZIP code, or '' for the device's location. */
    zip: string;
    point: Point;
}

let points: Promise<Record<string, Point>> | null = null;

/** The whole list is fetched at once, so the server never learns which ZIP code was looked up. */
function zipPoints(): Promise<Record<string, Point>> {
    points ??= fetch(POINTS)
        .then((response) => {
            if (!response.ok) throw new Error(`${response.status}`);
            return response.json();
        })
        .catch((error) => {
            points = null;
            throw error;
        });
    return points;
}

function stored(): { origin: Origin | null; radius: number | null } {
    try {
        const value = JSON.parse(window.localStorage.getItem(STORE) ?? 'null');
        const point = value?.origin?.point;
        const origin = Array.isArray(point) && point.every(Number.isFinite) ? (value.origin as Origin) : null;
        return { origin, radius: Number.isFinite(value?.radius) ? value.radius : null };
    } catch {
        return { origin: null, radius: null };
    }
}

/**
 * `defaultZip` is used while the visitor has chosen nothing. It is not stored, so it does not carry to another page.
 *
 * `ownRadius` is for a page that should open showing everything: it starts at any distance, and a distance chosen there
 * lasts for the visit and leaves the one saved for the other pages as it was.
 */
export function useOrigin(defaultZip?: string, { ownRadius = false }: { ownRadius?: boolean } = {}) {
    const [origin, setOrigin] = useState<Origin | null>(() => (typeof window === 'undefined' ? null : stored().origin));
    const [fallback, setFallback] = useState<Origin | null>(null);
    const [radius, setRadius] = useState<number | null>(() => (typeof window === 'undefined' || ownRadius ? null : stored().radius));
    const [message, setMessage] = useState('');

    useEffect(() => {
        try {
            const kept = ownRadius ? stored().radius : radius;
            if (origin || kept) window.localStorage.setItem(STORE, JSON.stringify({ origin, radius: kept }));
            else window.localStorage.removeItem(STORE);
        } catch {
            // Private windows and blocked storage: the choice lasts for this visit only.
        }
    }, [origin, radius, ownRadius]);

    useEffect(() => {
        if (!defaultZip) return;
        let live = true;
        zipPoints().then(
            (list) => live && list[defaultZip] && setFallback({ zip: defaultZip, point: list[defaultZip] }),
            () => undefined,
        );

        return () => {
            live = false;
        };
    }, [defaultZip]);

    const applyZip = useCallback(async (input: string) => {
        const zip = parseZip(input);
        if (!zip) {
            setMessage('Enter a five-digit ZIP code.');
            return;
        }
        try {
            const point = (await zipPoints())[zip];
            if (!point) {
                setMessage(`${zip} is not in the list (post office box ZIP codes are not). Try a neighboring one.`);
                return;
            }
            setMessage('');
            setOrigin({ zip, point });
        } catch {
            setMessage('The ZIP code list could not be loaded. Try again.');
        }
    }, []);

    const applyLocation = useCallback(() => {
        if (!navigator.geolocation) {
            setMessage('This browser cannot give a location. Enter a ZIP code.');
            return;
        }
        setMessage('Finding your location…');
        navigator.geolocation.getCurrentPosition(
            (position) => {
                setMessage('');
                setOrigin({ zip: '', point: [position.coords.latitude, position.coords.longitude] });
            },
            () => setMessage('Your location was not shared. Enter a ZIP code.'),
            { timeout: 15000, maximumAge: 600000 },
        );
    }, []);

    const clear = useCallback(() => {
        try {
            window.localStorage.removeItem(STORE);
        } catch {
            // As above.
        }
        setOrigin(null);
        setRadius(null);
        setMessage('');
    }, []);

    return { origin: origin ?? fallback, isDefault: !origin && fallback !== null, radius, message, setRadius, applyZip, applyLocation, clear };
}
