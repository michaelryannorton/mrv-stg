import { Ramp, Words } from '@/components/mrv/town/parts';
import { M, MLEN } from '@/lib/mrv/town/days';
import { inkOn, longDay, monthNumber, OFF, type RecordKind, type Valley } from '@/lib/mrv/valley/model';
import { monthsWords, offWords } from '@/lib/mrv/valley/words';

const RECORDS: Array<[RecordKind, string, (v: number) => string, string]> = [
    ['hot', 'the hottest day', (v) => `${Math.round(v)}°`, ''],
    ['cold', 'the coldest night', (v) => `${Math.round(v)}°`, ''],
    ['wet', 'the most rain in a day', (v) => v.toFixed(1), 'inches'],
    ['gust', 'the strongest gust', (v) => String(Math.round(v)), 'mph'],
];

/** Each month since 2017 against its usual, and the four records under it, each a link to its month in Weather by Town. */
export function MonthByMonth({ valley, monthHref }: { valley: Valley; monthHref: (town: string, search: string) => string }) {
    const years = [...new Set(Object.keys(valley.months).map((k) => k.slice(0, 4)))];

    return (
        <>
            <Words>{monthsWords(valley.months)}</Words>
            <div className="card">
                <table className="valley-months">
                    <thead>
                        <tr>
                            <th scope="col">
                                <span className="data-note-unseen">Year</span>
                            </th>
                            {M.map((m) => (
                                <th key={m} scope="col">
                                    <span className="long">{m}</span>
                                    <span className="short" aria-hidden="true">
                                        {m[0]}
                                    </span>
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {years.map((y) => (
                            <tr key={y}>
                                <th scope="row">{y}</th>
                                {M.map((m, i) => {
                                    const v = valley.months[`${y}-${String(i + 1).padStart(2, '0')}`];
                                    if (v === undefined) return <td key={m} />;
                                    const color = OFF(v);
                                    return (
                                        <td key={m} style={{ background: color, color: inkOn(color) }}>
                                            {offWords(v)}
                                        </td>
                                    );
                                })}
                            </tr>
                        ))}
                    </tbody>
                </table>
                <div className="town-legend">
                    <Ramp colors={[-8, -4, 0, 4, 8, 15].map(OFF)} from="Cooler" to="Warmer" />
                    <span>Degrees above or below usual, average of the {valley.towns.length} towns</span>
                </div>
            </div>
            <div className="town-facts valley-records">
                {RECORDS.map(([kind, name, show, unit]) => {
                    const r = valley.records[kind];
                    if (!r) return null;
                    const mm = r.date.slice(5, 7);
                    const last = monthNumber(r.date) === 1 && Number(r.date.slice(0, 4)) % 4 ? 28 : MLEN[monthNumber(r.date)];
                    return (
                        <div key={kind}>
                            <div className="v">
                                {show(r.v)}
                                {unit && <small> {unit}</small>}
                            </div>
                            <div className="l">
                                {name}, in {r.towns.length > 2 ? `${r.towns[0]} and ${r.towns.length - 1} other towns` : r.towns.join(' and ')} on{' '}
                                <a href={monthHref(r.towns[0], `&years=${r.date.slice(0, 4)}&from=${mm}-01&to=${mm}-${last}`)}>{longDay(r.date)}</a>
                            </div>
                        </div>
                    );
                })}
            </div>
        </>
    );
}
