import { cityTicked, toggleCity, type CityChoice } from '@/lib/events-browse';
import { useEffect, useId, useRef, useState } from 'react';

interface CityFilterProps {
    options: { city: string; count: number }[];
    choice: CityChoice;
    onChange: (choice: CityChoice) => void;
}

/** A drop-down of city checkboxes, with select all and clear all. */
export default function CityFilter({ options, choice, onChange }: CityFilterProps) {
    const [open, setOpen] = useState(false);
    const root = useRef<HTMLDivElement>(null);
    const button = useRef<HTMLButtonElement>(null);
    const panelId = useId();
    const present = options.map((o) => o.city);
    const ticked = present.filter((city) => cityTicked(choice, city)).length;
    const summary = ticked === present.length ? 'All cities' : ticked === 0 ? 'None selected' : `${ticked} of ${present.length}`;

    useEffect(() => {
        if (!open) return;
        const outside = (e: PointerEvent) => !root.current?.contains(e.target as Node) && setOpen(false);
        const escape = (e: KeyboardEvent) => {
            if (e.key !== 'Escape') return;
            setOpen(false);
            button.current?.focus();
        };
        document.addEventListener('pointerdown', outside);
        document.addEventListener('keydown', escape);
        return () => {
            document.removeEventListener('pointerdown', outside);
            document.removeEventListener('keydown', escape);
        };
    }, [open]);

    return (
        <div className="event-filter city-filter" ref={root}>
            <span className="control-row-label">City</span>
            <button
                ref={button}
                type="button"
                className="select city-filter-button"
                aria-expanded={open}
                aria-controls={panelId}
                aria-label={`City: ${summary}`}
                onClick={() => setOpen(!open)}
            >
                {summary}
            </button>
            <div id={panelId} className="city-filter-panel" hidden={!open}>
                <div className="city-filter-actions">
                    <button type="button" className="btn-toggle" onClick={() => onChange(null)}>
                        Select all
                    </button>
                    <button type="button" className="btn-toggle" onClick={() => onChange({ only: [] })}>
                        Clear all
                    </button>
                </div>
                <fieldset>
                    <legend className="sr-only">Cities</legend>
                    {options.map((o) => (
                        <label key={o.city} className="city-filter-option">
                            <input
                                type="checkbox"
                                checked={cityTicked(choice, o.city)}
                                onChange={() => onChange(toggleCity(choice, o.city, present))}
                            />
                            <span>{o.city}</span>
                            <span className="city-filter-count">{o.count}</span>
                        </label>
                    ))}
                </fieldset>
            </div>
        </div>
    );
}
