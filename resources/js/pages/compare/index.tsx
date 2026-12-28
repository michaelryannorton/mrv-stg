import MrvChart from '@/components/mrv/chart';
import ChartHelp from '@/components/mrv/chart-help';
import { pageById, resolveNav } from '@/components/mrv/navigation';
import { type DataStatus } from '@/components/mrv/site-footer';
import { pageHref } from '@/components/mrv/site-header';
import TemperatureNote from '@/components/mrv/temperature-note';
import { ToggleButtons } from '@/components/mrv/toggle-buttons';
import PublicLayout from '@/layouts/public-layout';
import { replaceSearch } from '@/lib/mrv/address';
import {
    addCity,
    chosen,
    compareData,
    dailyChart,
    dayLabel,
    glanceRows,
    MAX_CITIES,
    MEASURES,
    MIN_CITIES,
    monthlyPrecipitationChart,
    monthlyTemperatureChart,
    RANGES,
    removeSlot,
    searchOf,
    seriesOf,
    setSlot,
    SLOT_COLORS,
    stateFromSearch,
    summaryText,
    type CompareState,
    type Measure,
    type Range,
} from '@/lib/mrv/compare';
import { type DayRow } from '@/lib/mrv/stats';
import { Head } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';

// Compare Cities: two to four communities side by side. The address keeps the choices (`cities`, `measure`, `range`).

const DESCRIPTION = 'Compare the weather of two to four Mojave River Valley communities: summer heat, freezing nights, rain and recent days.';

export default function CompareIndex({ preview = false }: { preview?: boolean }) {
    const { pages, account } = resolveNav(preview);
    const [names, setNames] = useState<string[] | null>(null);
    const [failed, setFailed] = useState(false);
    const [state, setState] = useState<CompareState | null>(null);
    const [loaded, setLoaded] = useState<Record<string, DayRow[]>>({});
    const [missing, setMissing] = useState<string[]>([]);
    const mounted = useRef(true);

    useEffect(() => {
        mounted.current = true;
        compareData.cities().then(
            (cities) => {
                if (!mounted.current) return;
                const list = [...cities.keys()];
                setNames(list);
                setState(stateFromSearch(window.location.search, list));
            },
            (err: Error) => {
                console.error(err);
                if (mounted.current) setFailed(true);
            },
        );

        return () => {
            mounted.current = false;
        };
    }, []);

    const slots = state?.slots;
    const picked = useMemo(() => (slots ? chosen(slots) : []), [slots]);

    useEffect(() => {
        setMissing([]);
        for (const name of picked) {
            compareData.rows(name).then(
                (rows) => mounted.current && setLoaded((known) => (known[name] ? known : { ...known, [name]: rows })),
                (err: Error) => {
                    console.error(err);
                    if (mounted.current) setMissing((m) => (m.includes(name) ? m : [...m, name]));
                },
            );
        }
    }, [picked]);

    useEffect(() => (state ? replaceSearch(searchOf(state)) : undefined), [state]);

    const series = useMemo(() => (slots ? seriesOf(slots, loaded) : []), [slots, loaded]);
    const measure = state?.measure ?? 'high';
    const range = state?.range ?? '90';
    const glance = useMemo(() => glanceRows(series), [series]);
    const summary = useMemo(() => summaryText(series), [series]);
    const temperature = useMemo(() => monthlyTemperatureChart(series, measure), [series, measure]);
    const precipitation = useMemo(() => monthlyPrecipitationChart(series), [series]);
    const daily = useMemo(() => dailyChart(series, measure, range), [series, measure, range]);

    const change = (part: Partial<CompareState>) => setState((s) => (s ? { ...s, ...part } : s));
    const problems = missing.filter((name) => picked.includes(name) && !loaded[name]);
    const waiting = picked.length > series.length + problems.length;
    const cityPage = pageById(pages, 'city');
    const dataStatus: DataStatus | null = failed
        ? { state: 'error', message: 'Data failed to load' }
        : daily
          ? { state: problems.length ? 'error' : '', message: `Data through ${dayLabel(daily.last)}` }
          : null;

    const measureButtons = (
        <div className="control-row">
            <span className="control-row-label">Show:</span>
            <div className="map-controls">
                <ToggleButtons options={MEASURES} active={measure} attribute="measure" onChange={(key) => change({ measure: key as Measure })} />
            </div>
        </div>
    );

    return (
        <PublicLayout activeId="compare" pages={pages} account={account} dataStatus={dataStatus}>
            <Head title="Compare Cities — Mojave River Valley">
                <meta head-key="description" name="description" content={DESCRIPTION} />
            </Head>

            <section className="hero" style={{ padding: '36px 0' }}>
                <div className="mrv-container">
                    <div className="eyebrow">Compare Cities</div>
                    <h1 style={{ fontSize: 'clamp(1.8rem, 3.4vw, 2.6rem)' }}>The same weather, in different places</h1>
                    <p style={{ maxWidth: '640px' }}>
                        Choose two to four communities to see how their summers, winters and rain compare. The figures cover 2017 to now.
                    </p>
                    <p className="card-note">
                        <a href="/manual#page-compare">How to read this page</a>.
                    </p>

                    {state && names ? (
                        <div className="compare-cities">
                            {state.slots.map((name, i) =>
                                name ? (
                                    <div className="compare-city" key={i}>
                                        <span className="table-type-swatch" style={{ background: SLOT_COLORS[i] }} aria-hidden="true" />
                                        <select
                                            className="select"
                                            aria-label={`Community ${picked.indexOf(name) + 1}`}
                                            value={name}
                                            onChange={(e) => change({ slots: setSlot(state.slots, i, e.target.value) })}
                                        >
                                            {names.map((n) => (
                                                <option key={n} value={n} disabled={n !== name && picked.includes(n)}>
                                                    {n}
                                                </option>
                                            ))}
                                        </select>
                                        {picked.length > MIN_CITIES ? (
                                            <button
                                                type="button"
                                                className="btn-toggle"
                                                aria-label={`Remove ${name}`}
                                                onClick={() => change({ slots: removeSlot(state.slots, i) })}
                                            >
                                                Remove
                                            </button>
                                        ) : null}
                                    </div>
                                ) : null,
                            )}
                            {picked.length < MAX_CITIES ? (
                                <select
                                    className="select"
                                    aria-label="Add a community"
                                    value=""
                                    onChange={(e) => change({ slots: addCity(state.slots, e.target.value) })}
                                >
                                    <option value="" disabled>
                                        Add a community
                                    </option>
                                    {names
                                        .filter((n) => !picked.includes(n))
                                        .map((n) => (
                                            <option key={n} value={n}>
                                                {n}
                                            </option>
                                        ))}
                                </select>
                            ) : null}
                        </div>
                    ) : null}
                </div>
            </section>

            <section>
                <div className="mrv-container">
                    <div className="section-heading">
                        <h2>At a Glance</h2>
                        <p aria-live="polite">{summary}</p>
                        <ChartHelp id="chart-compare-glance" />
                    </div>
                    {failed ? <div className="error-panel">The weather data could not be loaded right now. Please try again later.</div> : null}
                    {problems.length ? (
                        <div className="error-panel">
                            The data for {problems.join(' and ')} could not be loaded right now. Please try again later.
                        </div>
                    ) : null}
                    {!failed && (waiting || !state) ? <div className="loading-panel">Loading weather data…</div> : null}
                    {series.length ? (
                        <div className="chart-scroll">
                            <table className="data-table compare-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Measure</th>
                                        {series.map((s) => (
                                            <th scope="col" key={s.name}>
                                                <span className="table-type-swatch" style={{ background: SLOT_COLORS[s.slot] }} aria-hidden="true" />
                                                {cityPage?.ready ? (
                                                    <a href={`${pageHref(cityPage)}?city=${encodeURIComponent(s.name)}`}>{s.name}</a>
                                                ) : (
                                                    s.name
                                                )}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {glance.map((row) => (
                                        <tr key={row.label}>
                                            <th scope="row">{row.label}</th>
                                            {row.cells.map((cell, i) => (
                                                <td key={series[i].name}>
                                                    {cell.value}
                                                    {cell.sub ? <span className="compare-date">{cell.sub}</span> : null}
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    ) : null}
                    <p className="card-note" style={{ maxWidth: '720px', marginTop: '14px' }}>
                        These figures are for one point in each community and are not thermometer readings, so the extremes are not official records.
                        Communities a few miles apart can look much the same.
                    </p>
                    <TemperatureNote />
                </div>
            </section>

            {series.length ? (
                <>
                    <section className="alt">
                        <div className="mrv-container">
                            <div className="section-heading">
                                <h2>A Typical Year</h2>
                                <p>The average daily {measure === 'high' ? 'high' : 'low'} in each month.</p>
                                <ChartHelp id="chart-compare-temperature" />
                            </div>
                            {measureButtons}
                            <div className="card chart-card">
                                <div className="chart-tall">
                                    <MrvChart id="chart-compare-temperature" config={temperature} />
                                </div>
                            </div>
                        </div>
                    </section>

                    <section>
                        <div className="mrv-container">
                            <div className="section-heading">
                                <h2>Rain and Snow by Month</h2>
                                <p>The average total in each month, with snow counted as the water it melts to.</p>
                                <ChartHelp id="chart-compare-precipitation" />
                            </div>
                            <div className="card chart-card">
                                <div className="chart-tall">
                                    <MrvChart id="chart-compare-precipitation" config={precipitation} />
                                </div>
                            </div>
                        </div>
                    </section>

                    <section className="alt">
                        <div className="mrv-container">
                            <div className="section-heading">
                                <h2>The Same Days</h2>
                                <p>
                                    {daily
                                        ? `The ${measure === 'high' ? 'high' : 'low'} of each day, ${dayLabel(daily.first)} to ${dayLabel(daily.last)}.`
                                        : ''}
                                </p>
                                <ChartHelp id="chart-compare-days" />
                            </div>
                            {measureButtons}
                            <div className="control-row">
                                <span className="control-row-label">Period:</span>
                                <div className="map-controls">
                                    <ToggleButtons
                                        options={RANGES}
                                        active={range}
                                        attribute="range"
                                        onChange={(key) => change({ range: key as Range })}
                                    />
                                </div>
                            </div>
                            <div className="card chart-card">
                                <div className="chart-tall">
                                    <MrvChart id="chart-compare-days" config={daily?.config ?? null} />
                                </div>
                            </div>
                        </div>
                    </section>
                </>
            ) : null}
        </PublicLayout>
    );
}
