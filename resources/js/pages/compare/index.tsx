import { Names, Starts } from '@/components/mrv/compare/names';
import { AsWarm, HowOften, InAYear, LookBack, ThisWeek, ThroughTheYear } from '@/components/mrv/compare/sections';
import { NotedHeading } from '@/components/mrv/data-note';
import { pageById, resolveNav } from '@/components/mrv/navigation';
import { type DataStatus } from '@/components/mrv/site-footer';
import { pageHref } from '@/components/mrv/site-header';
import { Tip } from '@/components/mrv/town/parts';
import PublicLayout from '@/layouts/public-layout';
import { replaceSearch } from '@/lib/mrv/address';
import { classes } from '@/lib/mrv/classes';
import { choicesFrom, placed, searchOf, type Choices, type Placed, type Side, type Slots } from '@/lib/mrv/compare/model';
import { topWords } from '@/lib/mrv/compare/words';
import { list, type Town } from '@/lib/mrv/town/days';
import { loadTown } from '@/lib/mrv/town/load';
import { fetchValley, fetchWeek, makeWeek, type Valley, type WeekAnswer } from '@/lib/mrv/valley/model';
import { Head } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';

// Compare Towns: two to four towns side by side, for someone choosing between them, moving from one to the other, or driving there this
// week. The address keeps the choices. The yearly figures come from the server's summary of the 36 towns, which the Overview uses, and
// the days since 2017 are asked for only for the towns chosen. The figures and the sentences are in lib/mrv/compare/.

const DESCRIPTION =
    'Compare the weather of two to four Mojave River Valley towns: an average year, this week, how often they differ, and each day since 2017.';

/** `waiting` until it arrives, null when it did not. */
type Loaded<T> = T | 'waiting' | null;

export default function CompareIndex({ preview = false }: { preview?: boolean }) {
    const { pages, account } = resolveNav(preview);
    const [valley, setValley] = useState<Loaded<Valley>>('waiting');
    const [answer, setAnswer] = useState<Loaded<WeekAnswer>>('waiting');
    const [choices, setChoices] = useState<Choices | null>(null);
    /** The days of each town asked for, by its id; null when they did not arrive. */
    const [days, setDays] = useState<Record<number, Town | null>>({});

    useEffect(() => {
        let alive = true;
        const failed = (err: unknown) => {
            console.error(err);
            return null;
        };
        fetchValley()
            .catch(failed)
            .then((v) => {
                if (!alive) return;
                if (v)
                    setChoices(
                        choicesFrom(
                            window.location.search,
                            v.towns.map((t) => t.name),
                        ),
                    );
                setValley(v);
            });
        fetchWeek()
            .catch(failed)
            .then((v) => alive && setAnswer(v));

        return () => {
            alive = false;
        };
    }, []);

    const ready = valley === 'waiting' ? null : valley;
    const slots = choices?.slots;
    const who = useMemo(() => (ready && slots ? placed(slots, ready.towns) : []), [ready, slots]);
    const asked = useRef(new Set<number>());
    useEffect(() => {
        for (const t of who) {
            if (asked.current.has(t.id)) continue;
            asked.current.add(t.id);
            const keep = (town: Town | null) => setDays((d) => ({ ...d, [t.id]: town }));
            loadTown(t).then(
                (h) => keep(h.town),
                (err) => {
                    console.error(err);
                    asked.current.delete(t.id); // asked for again at the next change
                    keep(null);
                },
            );
        }
    }, [who]);

    const settled = who.length > 0 && who.every((t) => t.id in days);
    const now = useMemo(() => who.flatMap((t): Side[] => (days[t.id] ? [{ ...t, town: days[t.id] as Town }] : [])), [who, days]);
    // The towns before stay on the page, pale, until the days of a new one arrive.
    const before = useRef<Side[]>([]);
    useEffect(() => {
        if (settled) before.current = now;
    }, [settled, now]);
    const sides = settled ? now : before.current;
    const lost = who.filter((t) => days[t.id] === null).map((t) => t.name);

    // Dragging changes the dates many times a second; the address follows when it stops.
    useEffect(() => {
        if (!choices) return;
        let cancel = () => {};
        const timer = setTimeout(() => (cancel = replaceSearch(searchOf(choices))), 250);

        return () => {
            clearTimeout(timer);
            cancel();
        };
    }, [choices]);

    const week = useMemo(() => (answer && answer !== 'waiting' && ready ? makeWeek(answer, ready.towns) : null), [answer, ready]);
    const forecast = week ? who.filter((t) => week.days.some((d) => week.at(t.id, d)?.hi != null)) : [];
    const alerts = (answer && answer !== 'waiting' ? (answer.alerts ?? []) : [])
        .map((a) => ({ event: a.event, towns: who.filter((t) => a.towns.includes(t.id)).map((t) => t.name) }))
        .filter((a) => a.towns.length);

    const change = (part: Partial<Choices>) => setChoices((c) => c && { ...c, ...part });
    const setSlots = (next: Slots) => change({ slots: next });
    const names = useMemo(() => (ready ? ready.towns.map((t) => t.name).sort((a, b) => a.localeCompare(b)) : []), [ready]);

    const city = pageById(pages, 'city');
    const overview = pageById(pages, 'overview');
    const townHref = (name: string) => `${city ? pageHref(city) : '/weather-by-town'}?city=${encodeURIComponent(name)}`;
    const dataStatus: DataStatus | null = ready
        ? { state: '', message: `Data to ${ready.last}` }
        : valley === null
          ? { state: 'error', message: 'Data failed to load' }
          : null;

    const forecastPart = ready && (
        <section id="compare-forecast" className="alt">
            <div className="mrv-container">
                <NotedHeading
                    text="The National Weather Service forecast for each town. A low belongs to the night that follows the day."
                    sources={['forecast']}
                >
                    This week, side by side
                </NotedHeading>
                {week && forecast.length > 1 ? (
                    <ThisWeek
                        who={forecast}
                        week={week}
                        alerts={alerts}
                        missing={who.filter((t) => !forecast.includes(t)).map((t) => t.name)}
                        townHref={townHref}
                    />
                ) : (
                    <p className="town-say" role="status">
                        {answer === 'waiting'
                            ? 'Loading the forecast…'
                            : 'The forecast for these towns is not available right now. Please try again in a few minutes.'}
                    </p>
                )}
            </div>
        </section>
    );

    return (
        <PublicLayout activeId="compare" pages={pages} account={account} dataStatus={dataStatus}>
            <Head title="Compare Towns — Mojave River Valley">
                <meta head-key="description" name="description" content={DESCRIPTION} />
            </Head>
            <div className="town-page compare-page">
                <section className="hero town-hero">
                    <div className="mrv-container">
                        <h1 className="eyebrow">Compare Towns</h1>
                        {choices && (
                            <>
                                <Names who={who} names={names} slots={choices.slots} change={setSlots} />
                                <p className="town-lede compare-lede" aria-live="polite">
                                    {topWords(who)}
                                </p>
                                <Starts names={names} change={setSlots} />
                            </>
                        )}
                    </div>
                </section>

                {(!ready || !choices) && (
                    <section>
                        <div className="mrv-container">
                            <p className="town-say" role="status">
                                {valley === null
                                    ? 'The weather for this page did not load. Please try again in a few minutes.'
                                    : 'Loading the weather…'}
                            </p>
                        </div>
                    </section>
                )}
                {ready && choices && (
                    <>
                        <section id="compare-year">
                            <div className="mrv-container">
                                <NotedHeading
                                    text={`Averages of ${ready.span} from a weather model, with corrected temperatures. Wind has not been checked against local stations. Weather varies within a town too.`}
                                    sources={['temperatures', 'model']}
                                >
                                    In an average year
                                </NotedHeading>
                                <InAYear who={who} towns={ready.towns} />
                            </div>
                        </section>
                        {lost.length > 0 && (
                            <section>
                                <div className="mrv-container">
                                    <p className="town-say" role="status">
                                        The days of {list(lost)} did not load. Choose another town, or try again in a few minutes.
                                    </p>
                                </div>
                            </section>
                        )}
                        {sides.length > 1 ? (
                            <div className={classes('compare-days', !settled && 'waiting')} aria-busy={!settled}>
                                <Daily sides={sides} span={ready.span} choices={choices} change={change}>
                                    {forecastPart}
                                </Daily>
                            </div>
                        ) : (
                            <>
                                {!lost.length && (
                                    <section>
                                        <div className="mrv-container">
                                            <p className="town-say" role="status">
                                                Loading the days since 2017…
                                            </p>
                                        </div>
                                    </section>
                                )}
                                {forecastPart}
                            </>
                        )}
                        <section>
                            <div className="mrv-container">
                                <h2 id="compare-closer">Look closer</h2>
                                <nav className="town-more" aria-labelledby="compare-closer">
                                    <Closer who={who} townHref={townHref} />
                                    {overview?.ready && (
                                        <a href={pageHref(overview)}>
                                            <b>{overview.label}</b>
                                            All {ready.towns.length} towns, and which would suit you
                                        </a>
                                    )}
                                </nav>
                                <p className="town-sub compare-manual">
                                    <a href="/manual#page-compare">How to read this page</a>
                                </p>
                            </div>
                        </section>
                    </>
                )}
            </div>
            <Tip />
        </PublicLayout>
    );
}

const Closer = ({ who, townHref }: { who: Placed[]; townHref: (name: string) => string }) =>
    who.map((t) => (
        <a key={t.id} href={townHref(t.name)}>
            <b>{t.name}</b>
            This week, any date, and each day since 2017
        </a>
    ));

/** The parts that need the days of the chosen towns, with the week between them. */
function Daily({
    sides,
    span,
    choices,
    change,
    children,
}: {
    sides: Side[];
    span: string;
    choices: Choices;
    change: (part: Partial<Choices>) => void;
    children: ReactNode;
}) {
    return (
        <>
            <section id="compare-seasons" className="alt">
                <div className="mrv-container">
                    <NotedHeading
                        text={`Usual means the middle value of the days near a date, ${span}. Rain and windy days are averages. From a weather model with corrected temperatures.`}
                        sources={['temperatures', 'model']}
                    >
                        Through the year
                    </NotedHeading>
                    <ThroughTheYear sides={sides} measure={choices.measure} onMeasure={(measure) => change({ measure })} />
                </div>
            </section>
            <section id="compare-warm">
                <div className="mrv-container">
                    <NotedHeading
                        text="Matches the usual high only, to within a degree. Sun, wind and nights can still feel different."
                        sources={['temperatures', 'model']}
                    >
                        When one is as warm as the other
                    </NotedHeading>
                    <AsWarm sides={sides} />
                </div>
            </section>
            {children}
            <section id="compare-often">
                <div className="mrv-container">
                    <NotedHeading
                        text={`The high in each town on the same date, for each day of ${span}. From a weather model with corrected temperatures.`}
                        sources={['temperatures', 'model']}
                    >
                        How often are they different?
                    </NotedHeading>
                    <HowOften sides={sides} />
                </div>
            </section>
            <section id="compare-lookback" className="alt">
                <div className="mrv-container">
                    <NotedHeading
                        text="Each day since 2017, from a weather model with corrected temperatures. Not official station records."
                        sources={['temperatures', 'model']}
                    >
                        Look back
                    </NotedHeading>
                    <LookBack sides={sides} choices={choices} change={change} />
                </div>
            </section>
        </>
    );
}
