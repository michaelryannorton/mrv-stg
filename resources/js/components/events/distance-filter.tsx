import { type useOrigin } from '@/components/events/use-origin';
import { useEffect, useState, type FormEvent } from 'react';

const RADII = [5, 10, 25, 50, 100];

/** "Distance from a ZIP code": the code or the device's location, and how far out to look. */
export default function DistanceFilter({ from }: { from: ReturnType<typeof useOrigin> }) {
    const { origin, isDefault, radius, message, setRadius, applyZip, applyLocation, clear } = from;
    const [zip, setZip] = useState(origin?.zip ?? '');

    // A default ZIP code arrives after the list of ZIP points has loaded.
    useEffect(() => {
        if (origin?.zip) setZip(origin.zip);
    }, [origin?.zip]);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        applyZip(zip);
    };

    return (
        <div className="event-distance-filter">
            <form className="event-filter" onSubmit={submit}>
                <label className="control-row-label" htmlFor="event-zip">
                    Distance from ZIP
                </label>
                <div className="event-filter-pair">
                    <input
                        id="event-zip"
                        className="select event-zip"
                        inputMode="numeric"
                        autoComplete="postal-code"
                        maxLength={10}
                        placeholder="92345"
                        value={zip}
                        onChange={(e) => setZip(e.target.value)}
                    />
                    <button type="submit" className="btn-toggle">
                        Set
                    </button>
                    <button type="button" className="btn-toggle" onClick={applyLocation}>
                        Use my location
                    </button>
                </div>
            </form>

            <label className="event-filter">
                <span className="control-row-label">Within</span>
                <select className="select" value={radius ?? ''} disabled={!origin} onChange={(e) => setRadius(Number(e.target.value) || null)}>
                    <option value="">Any distance</option>
                    {RADII.map((r) => (
                        <option key={r} value={r}>
                            {r} miles
                        </option>
                    ))}
                </select>
            </label>

            <p className="event-filter-note" role="status">
                {message}
                {!message && origin && isDefault && <>Straight-line miles from ZIP {origin.zip}, a starting point. Enter yours to change it.</>}
                {!message && origin && !isDefault && (
                    <>
                        Straight-line miles from {origin.zip ? `ZIP ${origin.zip}` : 'your location'}. Kept on this device only.{' '}
                        <button
                            type="button"
                            className="event-more-inline"
                            onClick={() => {
                                setZip('');
                                clear();
                            }}
                        >
                            Forget it
                        </button>
                    </>
                )}
            </p>
        </div>
    );
}
