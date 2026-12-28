import { addTown, MAX_TOWNS, MIN_TOWNS, removeSlot, setSlot, STARTS, startWith, type Placed, type Slots } from '@/lib/mrv/compare/model';
import { list } from '@/lib/mrv/town/days';
import { Fragment } from 'react';

/**
 * The names of the towns, large, as the way to choose them. A list lies unseen over each name: a browser draws a list as wide as
 * its longest entry, and here the name's own width is wanted.
 */
export function Names({ who, names, slots, change }: { who: Placed[]; names: string[]; slots: Slots; change: (slots: Slots) => void }) {
    return (
        <>
            <div className="compare-names" role="group" aria-label="Towns to compare">
                {who.map((t, k) => (
                    <Fragment key={t.slot}>
                        {k === who.length - 1 && (
                            <span className="and" aria-hidden="true">
                                and
                            </span>
                        )}
                        <span className="who" style={{ borderColor: t.ink }}>
                            <span className="pick">
                                <span aria-hidden="true">{t.name}</span>
                                <Arrow />
                                <select aria-label={`Town ${k + 1}`} value={t.name} onChange={(e) => change(setSlot(slots, t.slot, e.target.value))}>
                                    {names.map((n) => (
                                        <option key={n} value={n} disabled={n !== t.name && slots.includes(n)}>
                                            {n}
                                        </option>
                                    ))}
                                </select>
                            </span>
                            {who.length > MIN_TOWNS && (
                                <button type="button" aria-label={`Remove ${t.name}`} onClick={() => change(removeSlot(slots, t.slot))}>
                                    <svg viewBox="0 0 14 14" width="13" height="13" aria-hidden="true">
                                        <path d="M2 2l10 10M12 2L2 12" stroke="currentColor" strokeWidth="2" strokeLinecap="round" />
                                    </svg>
                                </button>
                            )}
                        </span>
                    </Fragment>
                ))}
                {who.length < MAX_TOWNS && (
                    <span className="add">
                        <span aria-hidden="true">Add a town</span>
                        <Arrow />
                        <select aria-label="Add a town" value="" onChange={(e) => change(addTown(slots, e.target.value))}>
                            <option value="" disabled>
                                Add a town
                            </option>
                            {names
                                .filter((n) => !slots.includes(n))
                                .map((n) => (
                                    <option key={n} value={n}>
                                        {n}
                                    </option>
                                ))}
                        </select>
                    </span>
                )}
            </div>
        </>
    );
}

const Arrow = () => (
    <svg className="arrow" viewBox="0 0 16 10" width="16" height="10" aria-hidden="true">
        <path d="M2 2l6 6 6-6" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
);

/** Comparisons to start from. */
export function Starts({ names, change }: { names: string[]; change: (slots: Slots) => void }) {
    const have = STARTS.filter(([, towns]) => towns.every((t) => names.includes(t)));

    return have.length ? (
        <div className="compare-starts">
            <span>Or try</span>
            {have.map(([label, towns]) => (
                <button key={label} type="button" className="town-button" title={list(towns)} onClick={() => change(startWith(towns))}>
                    {label}
                </button>
            ))}
        </div>
    ) : null;
}
