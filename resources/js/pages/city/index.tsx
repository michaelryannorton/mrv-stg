import MrvChart from '@/components/mrv/chart';
import { cityFromUrl, CitySelect } from '@/components/mrv/city-select';
import { DataNote, NotedHeading } from '@/components/mrv/data-note';
import { MiniMapView } from '@/components/mrv/map';
import { pageById, resolveNav } from '@/components/mrv/navigation';
import { type DataStatus } from '@/components/mrv/site-footer';
import { pageHref } from '@/components/mrv/site-header';
import { StatCards } from '@/components/mrv/stat-card';
import { LookBack } from '@/components/mrv/town/look-back';
import { Drawing, Key, Numbers, Ramp, Tip, Words } from '@/components/mrv/town/parts';
import PublicLayout from '@/layouts/public-layout';
import { replaceSearch } from '@/lib/mrv/address';
import { loadObservedSnow, OBSERVED_SNOW_CITY, observedSnowCards, snowSeasonsChart, type ObservedSnow } from '@/lib/mrv/observed-snow';
import {
    drawDots,
    drawEvery,
    drawMonths,
    drawNext,
    drawRain,
    drawSnow,
    drawSpark,
    drawSpread,
    drawSun,
    drawWeek,
    drawWind,
    EVERY,
    facts,
    GUSTS,
    KINDS,
    rainSeasons,
    sunHours,
} from '@/lib/mrv/town/charts';
import { around, deg, marks, MLEN, MSTART, seasonName, slotShort, type Town } from '@/lib/mrv/town/days';
import { loadPlaces, loadTown, type Place, type TownHistory } from '@/lib/mrv/town/load';
import { lookFromSearch, lookToSearch, settle, withDates, withYears, type Look } from '@/lib/mrv/town/look';
import { findNearestCity } from '@/lib/mrv/town/nearest';
import {
    aroundWords,
    calendarDay,
    clock,
    dayAt,
    dayName,
    fetchNow,
    forecastDays,
    isoDay,
    odds,
    stationName,
    sunTimes,
    topWords,
    weekWords,
    type CalendarDay,
    type TownNow,
} from '@/lib/mrv/town/now';
import { C } from '@/lib/mrv/town/svg';
import {
    extremes,
    hasSnow,
    monthsTable,
    monthsWords,
    rainTable,
    rainWords,
    snowWords,
    sunWords,
    temperatureNote,
    temperatureWords,
    windTable,
    windWords,
} from '@/lib/mrv/town/words';
import { Head } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';

// Weather by Town: what the weather is now in one community, what is usual there, and every day since 2017 to look back on. It was
// City Explorer until 2026-12-28. The figures are worked out in lib/mrv/town/, and the forecast comes from App\Support\Weather\TownNow.

const DESCRIPTION =
    'The forecast beside the usual for communities across the Mojave River Valley, with what to expect around any date and every day since 2017 to compare.';
const FIRST_TOWN = 'Victorville';
const MODEL = 'comes from a weather model, not';

type History = { status: 'loading' } | { status: 'error' } | ({ status: 'ready'; place: Place } & TownHistory);
/** `answer` is null until it arrives, and `failed` when it did not. */
type Live = { id: number; answer: TownNow | null; failed: boolean };

export default function CityIndex({ preview = false }: { preview?: boolean }) {
    const { pages, account } = resolveNav(preview);
    const [places, setPlaces] = useState<Place[] | null>(null);
    const [name, setName] = useState<string | null>(null);
    const [history, setHistory] = useState<History>({ status: 'loading' });
    const [live, setLive] = useState<Live | null>(null);
    const place = places?.find((p) => p.name === name) ?? null;

    useEffect(() => {
        let alive = true;
        loadPlaces().then(
            (all) => {
                if (!alive) return;
                if (!all.length) return setHistory({ status: 'error' });
                const asked = cityFromUrl();
                setPlaces(all);
                setName((all.find((p) => p.name === asked) ?? all.find((p) => p.name === FIRST_TOWN) ?? all[0]).name);
            },
            (err) => {
                console.error(err);
                if (alive) setHistory({ status: 'error' });
            },
        );

        return () => {
            alive = false;
        };
    }, []);

    useEffect(() => {
        if (!place) return;
        let alive = true;
        setHistory({ status: 'loading' });
        loadTown(place).then(
            (h) => alive && setHistory({ status: 'ready', place, ...h }),
            (err) => {
                console.error(err);
                if (alive) setHistory({ status: 'error' });
            },
        );
        setLive({ id: place.id, answer: null, failed: false });
        fetchNow(place.id).then(
            (answer) => alive && setLive({ id: place.id, answer, failed: false }),
            (err) => {
                console.warn('no reading or forecast', err);
                if (alive) setLive({ id: place.id, answer: null, failed: true });
            },
        );

        return () => {
            alive = false;
        };
    }, [place]);

    const dataStatus: DataStatus | null =
        history.status === 'ready' && history.updated
            ? { state: '', message: `Data as of ${history.updated}` }
            : history.status === 'error'
              ? { state: 'error', message: 'Data failed to load' }
              : null;
    const ready = history.status === 'ready' ? history : null;

    return (
        <PublicLayout activeId="city" pages={pages} account={account} dataStatus={dataStatus}>
            <Head title="Weather by Town — Mojave River Valley">
                <meta head-key="description" name="description" content={DESCRIPTION} />
            </Head>
            <div className="town-page">
                <section className="hero town-hero">
                    <div className="mrv-container">
                        <div className="eyebrow">Weather by Town</div>
                        <div className="town-row">
                            <h1>{name ?? (history.status === 'error' ? 'Weather by Town' : 'Loading…')}</h1>
                            {places && name && <TownPicker places={places} name={name} onPick={setName} />}
                        </div>
                        {ready?.town && <TownTop t={ready.town} live={live?.id === ready.place.id ? live : null} />}
                    </div>
                </section>

                {history.status === 'loading' && <Message>Loading the weather…</Message>}
                {history.status === 'error' && <Message>The weather for this page did not load. Please try again in a few minutes.</Message>}
                {ready && !ready.town && <Message>There is not enough weather history for this place yet.</Message>}
                {ready?.town && <TownBody key={ready.place.id} t={ready.town} live={live?.id === ready.place.id ? live : null} pages={pages} />}
            </div>
            <Tip />
        </PublicLayout>
    );
}

const Message = ({ children }: { children: ReactNode }) => (
    <section>
        <div className="mrv-container">
            <p className="town-say" role="status">
                {children}
            </p>
        </div>
    </section>
);

function TownPicker({ places, name, onPick }: { places: Place[]; name: string; onPick: (name: string) => void }) {
    const [note, setNote] = useState('');
    // The location stays in the browser: the nearest town is worked out here.
    const nearest = () => {
        setNote('Finding the nearest town…');
        navigator.geolocation.getCurrentPosition(
            ({ coords }) => {
                const found = findNearestCity(
                    coords.latitude,
                    coords.longitude,
                    places.map((p) => p.name),
                    (n) => places.find((p) => p.name === n),
                );
                if (!found) return setNote('');
                setNote(found.distanceMiles < 1.5 ? '' : `${found.name} is the nearest, about ${Math.round(found.distanceMiles)} miles from you.`);
                onPick(found.name);
            },
            () => setNote('Your browser did not give a location. Choose a town from the list.'),
            { timeout: 8000, maximumAge: 600000 },
        );
    };

    return (
        <div className="town-pick">
            <label className="data-note-unseen" htmlFor="city-select">
                Change town
            </label>
            <CitySelect
                id="city-select"
                names={places.map((p) => p.name)}
                value={name}
                onChange={(n) => {
                    setNote('');
                    onPick(n);
                }}
            />
            {'geolocation' in navigator && (
                <button type="button" className="town-plain" onClick={nearest}>
                    Nearest to me
                </button>
            )}
            <span className="town-hint" role="status">
                {note}
            </span>
        </div>
    );
}

/** The top of the page: alerts, the reading, and the day against what is usual. */
function TownTop({ t, live }: { t: Town; live: Live | null }) {
    // An answer with nothing in it is the Weather Service not answering, which says nothing about the stations near a town.
    const answer = live?.answer && (live.answer.reading || live.answer.forecast || live.answer.alerts) ? live.answer : null;
    const today = dayAt(new Date());
    const reading = answer?.reading;

    return (
        <>
            {!!answer?.alerts?.length && (
                <div className="town-alert">
                    <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M12 3L22 20H2Z" fill="none" stroke="currentColor" strokeWidth="2" strokeLinejoin="round" />
                        <path d="M12 10v4M12 17v.5" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" />
                    </svg>
                    <div>
                        {answer.alerts.map((a) => (
                            <p key={a.event}>
                                <b>{a.event}</b>
                                {a.headline.replace(`${a.event} issued`, 'Issued')}
                            </p>
                        ))}
                        <a href={answer.page} target="_blank" rel="noopener">
                            Read it at the Weather Service<span className="data-note-unseen">, opens in a new tab</span>
                        </a>
                    </div>
                </div>
            )}
            <div className="town-now">
                {answer && (
                    <div className="town-reading">
                        <div className="data-note-heading">
                            {reading ? <span className="deg">{deg(reading.f)}</span> : <span className="none">No live reading near here</span>}
                            <DataNote
                                about="current reading and forecast"
                                text={`${reading ? 'The reading and the forecast are' : 'The forecast is'} from the National Weather Service. What is usual comes from this page's weather history.`}
                                sources={['forecast', 'temperatures']}
                            />
                        </div>
                        <span className="town-sub">
                            {reading
                                ? `at ${clock(new Date(reading.at))}, ${reading.miles < 1.5 ? 'in town' : `${Math.round(reading.miles)} miles away`} (${stationName(reading.station)})`
                                : 'No weather station close by, and at about the same height, has a new reading.'}
                        </span>
                    </div>
                )}
                {(live?.answer || live?.failed) && <Words className="town-lede">{topWords(t, today, forecastDays(answer?.forecast ?? null))}</Words>}
            </div>
        </>
    );
}

/** The sections, each on the other of the two backgrounds from the one before it. */
function TownBody({ t, live, pages }: { t: Town; live: Live | null; pages: ReturnType<typeof resolveNav>['pages'] }) {
    const today = useMemo(() => dayAt(new Date()), []);
    const week = useMemo(() => forecastDays(live?.answer?.forecast ?? null), [live]);
    const [look, setLook] = useState<Look>(() => settle(t, lookFromSearch(t, window.location.search)));
    const lookBack = useRef<HTMLDivElement>(null);
    const temps = temperatureNote(t);

    // The address follows the choices, once they rest: a drag passes through many.
    const search = lookToSearch(t, look);
    useEffect(() => {
        let cancel = () => {};
        const timer = window.setTimeout(() => (cancel = replaceSearch(search)), 350);

        return () => {
            window.clearTimeout(timer);
            cancel();
        };
    }, [search]);

    const openMonth = useCallback(
        (y: number, m: number) => {
            setLook((l) => settle(t, withDates(withYears(l, [y]), MSTART[m], MLEN[m])));
            lookBack.current?.scrollIntoView({ block: 'start' });
        },
        [t],
    );

    const solar = useMemo(() => sunHours(t), [t]);
    const sections: Array<[string, ReactNode] | false> = [
        week.length > 0 && [
            'week',
            <>
                <NotedHeading
                    text={`The forecast is from the National Weather Service. The usual highs and lows are the middle values for each date, ${t.span}, from a corrected weather model.`}
                    sources={['forecast', 'temperatures']}
                >
                    This week against the usual
                </NotedHeading>
                <Words>{weekWords(t, week)}</Words>
                <div className="card">
                    <Drawing on={[t, week, today]} draw={(host) => drawWeek(host, t, week, today)} />
                    <div className="town-legend">
                        <Key color={C.band}>From the usual low to the usual high</Key>
                        <Key color={C.warm}>Unusually warm</Key>
                        <Key color={C.cool}>Unusually cool</Key>
                        <Key color={C.calm}>In the usual range</Key>
                    </div>
                </div>
            </>,
        ],
        ['around', <Around t={t} today={today} pages={pages} />],
        [
            'look',
            <div ref={lookBack} className="town-anchor">
                <NotedHeading text={`${temps} Rain is the model's own value.`} sources={['temperatures', 'model']}>
                    Look back, and compare years
                </NotedHeading>
                <LookBack t={t} look={look} onLook={setLook} />
            </div>,
        ],
        ['year', <WholeYear t={t} />],
        ['months', <Months t={t} />],
        ['rain', <Rain t={t} />],
        [
            'wind',
            <>
                <NotedHeading text={`Wind ${MODEL} a wind gauge, and has not been checked against local stations.`} sources={['model']}>
                    When the wind blows
                </NotedHeading>
                <Words>{windWords(t)}</Words>
                <div className="card">
                    <div className="town-legend top">
                        {GUSTS.map((g, n) => (
                            <Key key={g.name} color={C.wind[n]}>
                                {g.name}
                            </Key>
                        ))}
                        <span>The arrow points the way the wind blows. Dark: from that side on at least half of days.</span>
                    </div>
                    <Drawing on={[t]} draw={(host) => drawWind(host, t)} />
                    <Numbers table={() => windTable(t)} />
                </div>
            </>,
        ],
        solar !== null && [
            'sun',
            <>
                <NotedHeading text={`Sunlight ${MODEL} a sensor in town.`} sources={['model']}>
                    Sun for solar panels
                </NotedHeading>
                <Words>{sunWords(t)}</Words>
                <div className="card">
                    <Drawing on={[solar]} draw={(host) => drawSun(host, solar)} />
                </div>
            </>,
        ],
        hasSnow(t) && ['snow', <Snow t={t} />],
        ['every', <Every t={t} open={openMonth} />],
        ['about', <About t={t} />],
    ];

    return sections
        .filter((s): s is [string, ReactNode] => s !== false)
        .map(([id, content], n) => (
            <section key={id} id={`town-${id}`} className={n % 2 ? 'alt' : undefined}>
                <div className="mrv-container">{content}</div>
            </section>
        ));
}

function Around({ t, today, pages }: { t: Town; today: CalendarDay; pages: ReturnType<typeof resolveNav>['pages'] }) {
    const [day, setDay] = useState(today);
    const isToday = isoDay(day) === isoDay(today);
    const date = dayName(day);
    const temps = temperatureNote(t);
    const sun = sunTimes(t, day);
    const frost = marks(t).find((m) => m.label.startsWith('Last freezing'));
    const tones = { warm: C.warm, cool: C.cool, wind: C.wind[1] };
    const more = [
        {
            id: 'garden',
            words: frost ? `The last freeze is usually around ${slotShort(frost.mid)}. Frost dates and watering.` : 'Frost dates, watering and soil.',
        },
        { id: 'airquality', words: 'Smoke, dust and sun strength.' },
        { id: 'compare', words: `See ${t.name} beside another town.` },
        { id: 'events', words: 'What is on near here.' },
    ].flatMap(({ id, words }) => {
        const page = pageById(pages, id);
        return page?.ready ? [{ page, words, town: id === 'garden' || id === 'airquality' }] : [];
    });

    return (
        <>
            <h2>{isToday ? 'Around this date' : `Around ${date}`}</h2>
            <div className="town-datebar">
                <label htmlFor="town-date">Planning ahead? Pick a date</label>
                <input
                    type="date"
                    id="town-date"
                    value={isoDay(day)}
                    onChange={(e) => {
                        const [y, m, d] = e.target.value.split('-').map(Number);
                        if (y && m && d) setDay(calendarDay(y, m - 1, d));
                    }}
                />
                {!isToday && (
                    <button type="button" className="town-button" onClick={() => setDay(today)}>
                        Back to today
                    </button>
                )}
            </div>
            <Words>{aroundWords(t, day.slot, date)}</Words>
            <div className="town-two">
                <div className="card">
                    <NotedHeading
                        level="h3"
                        text={`Counted from the days around this date, ${t.span}. ${temps} Rain and gusts are the model's own values. Sunrise and sunset are calculated.`}
                        sources={['temperatures', 'model']}
                    >
                        How often it happens
                    </NotedHeading>
                    <dl className="town-odds">
                        {odds(t, day.slot).map((o) => (
                            <div key={o.label}>
                                <dt>{o.label}</dt>
                                <dd>{o.words}</dd>
                                <span className="bar" aria-hidden="true">
                                    <i style={{ width: `${o.share * 100}%`, background: tones[o.tone] }} />
                                </span>
                            </div>
                        ))}
                        <div>
                            <dt>Sunrise and sunset</dt>
                            <dd>
                                {clock(sun.rise)}, {clock(sun.set)}
                            </dd>
                        </div>
                    </dl>
                </div>
                <div className="card">
                    <NotedHeading level="h3" text={temps} sources={['temperatures', 'model']}>
                        How warm the days got
                    </NotedHeading>
                    <p className="town-sub">
                        One dot for each of {around(t, day.slot).length} days: the week either side of {date}, {t.span}.
                    </p>
                    <Drawing on={[t, day.slot]} draw={(host) => drawSpread(host, t, day.slot)} />
                </div>
            </div>
            <div className="card town-gap">
                <NotedHeading level="h3" text={temps} sources={['temperatures', 'model']}>
                    What comes next
                </NotedHeading>
                <p className="town-sub">The dot is the middle year. The line runs from the earliest to the latest, {t.span}.</p>
                <Drawing on={[t, day.slot]} draw={(host) => drawNext(host, t, day.slot, day.m)} />
            </div>
            <nav className="town-more" aria-label="More for this town">
                {more.map(({ page, words, town }) => (
                    <a key={page.id} href={`${pageHref(page)}${town ? `?city=${encodeURIComponent(t.name)}` : ''}`}>
                        <b>{page.label}</b>
                        {words}
                    </a>
                ))}
            </nav>
        </>
    );
}

function WholeYear({ t }: { t: Town }) {
    return (
        <>
            <NotedHeading text={`${temperatureNote(t)} The other figures are the model's own values.`} sources={['temperatures', 'model']}>
                The whole year
            </NotedHeading>
            <Words>{`Averages for a year, ${t.span}. The small bars run from January to December.`}</Words>
            <div className="town-facts">
                {facts(t).map((f) => (
                    <div key={f.label}>
                        <div className="v">
                            {f.value} <small>{f.unit}</small>
                        </div>
                        <div className="l">{f.label}</div>
                        <Drawing on={[f]} draw={(host) => drawSpark(host, f.by, f.color)} />
                    </div>
                ))}
            </div>
            <p className="town-sub">{extremes(t)}</p>
        </>
    );
}

function Months({ t }: { t: Town }) {
    const [kind, setKind] = useState<number | null>(null);

    return (
        <>
            <NotedHeading text={temperatureNote(t)} sources={['temperatures', 'model']}>
                What each month is like
            </NotedHeading>
            <Words>{monthsWords(t)}</Words>
            <div className="card">
                <div className="town-seg" role="group" aria-label="Pick out one kind of day">
                    {KINDS.map((k, n) => (
                        <button key={k.name} type="button" aria-pressed={kind === n} onClick={() => setKind(kind === n ? null : n)}>
                            <i style={{ background: k.color }} />
                            {k.name}, {k.range}
                        </button>
                    ))}
                </div>
                <Drawing on={[t, kind]} draw={(host) => drawMonths(host, t, kind)} />
                <Numbers table={() => monthsTable(t)} />
            </div>
        </>
    );
}

function Rain({ t }: { t: Town }) {
    const seasons = useMemo(() => rainSeasons(t), [t]);
    // A season with less than a month behind it has nothing to show yet.
    const [chosen, setChosen] = useState(() => [...seasons].reverse().find((s) => s.days.length > 30)?.y ?? t.lastYear);
    const at = seasons.findIndex((s) => s.y === chosen);
    const step = (by: number, sign: string, label: string) => (
        <button type="button" aria-label={label} disabled={!seasons[at + by]} onClick={() => setChosen(chosen + by)}>
            {sign}
        </button>
    );

    return (
        <>
            <h2>When it rains</h2>
            <Words>{rainWords(t, seasons)}</Words>
            <div className="town-two">
                <div className="card">
                    <NotedHeading level="h3" text={`Rain ${MODEL} a rain gauge.`} sources={['model']}>
                        How a rain season adds up
                    </NotedHeading>
                    <p className="town-sub">Inches since October 1. One line for each season. Mountain snow counts as the water it melts to.</p>
                    <div className="town-stepper">
                        {step(-1, '‹', 'Season before')}
                        <span aria-live="polite">
                            {seasonName(chosen)}: {seasons[at].total.toFixed(1)} inches
                        </span>
                        {step(1, '›', 'Season after')}
                    </div>
                    <Drawing
                        label="Rain added up through a season. Use the left and right arrow keys to move by day."
                        on={[t, chosen]}
                        draw={(host) => drawRain(host, t, seasons, chosen)}
                    />
                    <Numbers table={() => rainTable(t, seasons)} />
                </div>
                <div className="card">
                    <NotedHeading level="h3" text={`Rain ${MODEL} a rain gauge.`} sources={['model']}>
                        The same month, different years
                    </NotedHeading>
                    <p className="town-sub">One dot for each year from {t.span}. The bar marks the middle year.</p>
                    <Drawing on={[t]} draw={(host) => drawDots(host, t)} />
                </div>
            </div>
        </>
    );
}

function Snow({ t }: { t: Town }) {
    const [observed, setObserved] = useState<ObservedSnow | null>(null);
    const measured = t.name === OBSERVED_SNOW_CITY;
    useEffect(() => {
        if (!measured) return;
        let alive = true;
        loadObservedSnow().then(
            (o) => alive && setObserved(o),
            (err) => console.warn('measured snow unavailable', err),
        );

        return () => {
            alive = false;
        };
    }, [measured]);
    const config = useMemo(() => (observed ? snowSeasonsChart(observed) : null), [observed]);

    return (
        <>
            <NotedHeading
                text={`Snow depth comes from a weather model.${measured ? ' Snowfall measured at Big Bear Lake is a separate record.' : ''}`}
                sources={measured ? ['model', 'snow'] : ['model']}
            >
                Snow on the ground
            </NotedHeading>
            <Words>{snowWords(t)}</Words>
            <div className="card">
                <Drawing on={[t]} draw={(host) => drawSnow(host, t)} />
                <div className="town-legend">
                    <Ramp colors={['#A9CBE8', '#5B8DBE', '#0E3E6E']} from="1 inch" to="24 inches or more" />
                </div>
            </div>
            {observed && (
                <div className="card town-gap">
                    <NotedHeading
                        level="h3"
                        text="Measured by an observer at Big Bear Lake, in NOAA's daily records. A day can be missing."
                        sources={['snow']}
                    >
                        Snowfall measured at Big Bear Lake
                    </NotedHeading>
                    <p className="town-sub">
                        Inches of new snow in each winter, July to June. A pale bar is a winter with days missing or not over yet.
                    </p>
                    <div className="grid-stats grid">
                        <StatCards cards={observedSnowCards(observed)} />
                    </div>
                    <div style={{ height: 300, marginTop: 20 }}>
                        <MrvChart id="chart-snow-seasons" config={config} />
                    </div>
                </div>
            )}
        </>
    );
}

function Every({ t, open }: { t: Town; open: (y: number, m: number) => void }) {
    const [shown, setShown] = useState<keyof typeof EVERY>('off');
    const kind = EVERY[shown];
    const [from, to] = kind.ends(t);

    return (
        <>
            <NotedHeading text={`${temperatureNote(t)} The other choices are the model's own values.`} sources={['temperatures', 'model']}>
                {`Every day since ${t.firstYear}`}
            </NotedHeading>
            <Words>{`${kind.say} Select a day to open its month above.`}</Words>
            <div className="card">
                <div className="town-seg" role="group" aria-label="What the color shows">
                    {(Object.keys(EVERY) as Array<keyof typeof EVERY>).map((k) => (
                        <button key={k} type="button" aria-pressed={shown === k} onClick={() => setShown(k)}>
                            {EVERY[k].label}
                        </button>
                    ))}
                </div>
                <Drawing
                    label="One row for each year and one cell for each day. Use the arrow keys to move, and Enter to open the month."
                    on={[t, shown, open]}
                    draw={(host) => drawEvery(host, t, kind, open)}
                />
                <div className="town-legend">
                    <Ramp colors={kind.ramp} from={from} to={to} />
                </div>
            </div>
        </>
    );
}

function About({ t }: { t: Town }) {
    return (
        <div className="town-two">
            <div className="town-about">
                <h2>About these numbers</h2>
                <p>{temperatureWords(t)}</p>
                <p>
                    Rain, wind, sun and snow are the weather model&apos;s own values. The model covers the valley in squares about 6 miles wide, so
                    two places close together can look the same. A record here is the most extreme day in this set since {t.firstYear}, not an
                    official record.
                </p>
                <p>
                    &ldquo;Usual&rdquo; is the middle value for the two weeks around each date, {t.span}. The current reading, alerts and forecast
                    come from the National Weather Service. Weather history by <a href="https://open-meteo.com/">Open-Meteo.com</a>. Corrections use
                    Daymet (<a href="https://doi.org/10.3334/ORNLDAAC/2129">Thornton and others, 2022</a>) and NOAA station records.
                </p>
                <p>
                    <a href="/manual#page-city">How to read this page</a>
                </p>
            </div>
            <MiniMapView id="city-mini-map" lat={t.lat} lon={t.lon} label={t.name} />
        </div>
    );
}
