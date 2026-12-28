import { cityFromUrl, CitySelect } from '@/components/mrv/city-select';
import { DateBar } from '@/components/mrv/garden/dated';
import { Frost, FruitTrees, GroundAround, HowMuchWater, Sow } from '@/components/mrv/garden/sections';
import { pageById, resolveNav } from '@/components/mrv/navigation';
import { type DataStatus } from '@/components/mrv/site-footer';
import { pageHref } from '@/components/mrv/site-header';
import { Words } from '@/components/mrv/town/parts';
import PublicLayout from '@/layouts/public-layout';
import { replaceSearch } from '@/lib/mrv/address';
import { INK } from '@/lib/mrv/garden/charts';
import { dateFrom, fetchGarden, forecastNights, makeGarden, searchOf, type Garden, type Night } from '@/lib/mrv/garden/model';
import { topWords, weekWords } from '@/lib/mrv/garden/words';
import { loadPlaces, type Place } from '@/lib/mrv/town/load';
import { dayAt, fetchNow } from '@/lib/mrv/town/now';
import { Head } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';

// Garden & Grow: can I plant this now, and what will it need? One town and one date for the whole page: frost, sowing and water answer
// for the date, and winter cold and soil for the town. The figures come from App\Support\Weather\GardenSummary, and the rules and the
// sentences are in lib/mrv/garden/.

const DESCRIPTION =
    'When frost risk ends, what to sow on any date, how much water it needs, and the soil around 36 communities of the Mojave River Valley.';
const FIRST_TOWN = 'Victorville';

/** The town shown, which stays, pale, until the figures of the next one arrive. */
interface Shown {
    id: number;
    g: Garden;
    /** Null until the forecast arrives; empty when there is none. */
    nights: Night[] | null;
}

export default function GardenIndex({ preview = false }: { preview?: boolean }) {
    const { pages, account } = resolveNav(preview);
    const [places, setPlaces] = useState<Place[] | null>(null);
    const [name, setName] = useState<string | null>(null);
    const [shown, setShown] = useState<Shown | null>(null);
    const [failed, setFailed] = useState(false);
    const [today] = useState(() => dayAt(new Date()).slot);
    const [date, setDate] = useState(today);
    const place = places?.find((p) => p.name === name) ?? null;

    useEffect(() => {
        let alive = true;
        const asked = dateFrom(window.location.search);
        if (asked !== null) setDate(asked);
        loadPlaces().then(
            (all) => {
                if (!alive) return;
                if (!all.length) return setFailed(true);
                const wanted = cityFromUrl();
                setPlaces(all);
                setName((all.find((p) => p.name === wanted) ?? all.find((p) => p.name === FIRST_TOWN) ?? all[0]).name);
            },
            (err) => {
                console.error(err);
                if (alive) setFailed(true);
            },
        );

        return () => {
            alive = false;
        };
    }, []);

    useEffect(() => {
        if (!place) return;
        let alive = true;
        let nights: Night[] | null = null;
        setFailed(false);
        const forecast = (n: Night[]) => {
            nights = n;
            if (alive) setShown((s) => (s?.id === place.id ? { ...s, nights: n } : s));
        };
        fetchNow(place.id).then(
            (now) => forecast(forecastNights(now.forecast)),
            (err) => {
                console.warn('no forecast', err);
                forecast([]);
            },
        );
        fetchGarden(place.id).then(
            (answer) => alive && setShown({ id: place.id, g: makeGarden(place.name, answer), nights }),
            (err) => {
                console.error(err);
                if (alive) setFailed(true);
            },
        );

        return () => {
            alive = false;
        };
    }, [place]);

    // Dragging changes the date many times a second; the address follows when it stops.
    useEffect(() => {
        if (!name) return;
        let cancel = () => {};
        const timer = setTimeout(() => (cancel = replaceSearch(searchOf(name, date, today))), 250);

        return () => {
            clearTimeout(timer);
            cancel();
        };
    }, [name, date, today]);

    const g = failed ? null : (shown?.g ?? null);
    const waiting = !!g && g.name !== name;
    const dataStatus: DataStatus | null = failed
        ? { state: 'error', message: 'Data failed to load' }
        : g
          ? { state: '', message: `Data to ${g.last}` }
          : null;
    const theDate = { date, onDate: setDate };
    const [city, compare] = [pageById(pages, 'city'), pageById(pages, 'compare')];

    return (
        <PublicLayout activeId="garden" pages={pages} account={account} dataStatus={dataStatus}>
            <Head title="Garden & Grow — Mojave River Valley">
                <meta head-key="description" name="description" content={DESCRIPTION} />
            </Head>
            <div className="town-page compare-page garden-page">
                <section className="hero town-hero">
                    <div className="mrv-container">
                        <h1 className="eyebrow">Garden &amp; Grow</h1>
                        {places && name && (
                            <div className="compare-names">
                                <span>Growing in</span>
                                <span className="who" style={{ borderColor: INK.grow }}>
                                    <span className="pick">
                                        <span aria-hidden="true">{name}</span>
                                        <svg className="arrow" viewBox="0 0 16 10" width="16" height="10" aria-hidden="true">
                                            <path
                                                d="M2 2l6 6 6-6"
                                                fill="none"
                                                stroke="currentColor"
                                                strokeWidth="2.2"
                                                strokeLinecap="round"
                                                strokeLinejoin="round"
                                            />
                                        </svg>
                                        <label className="data-note-unseen" htmlFor="garden-town">
                                            Town
                                        </label>
                                        <CitySelect id="garden-town" names={places.map((p) => p.name)} value={name} onChange={setName} />
                                    </span>
                                </span>
                            </div>
                        )}
                        {g && !waiting && (
                            <>
                                <p className="town-lede compare-lede" aria-live="polite">
                                    {topWords(g)}
                                </p>
                                <Words className="garden-week">{shown?.nights ? weekWords(shown.nights) : 'Loading the forecast…'}</Words>
                            </>
                        )}
                    </div>
                </section>

                {failed && <Message>The figures for this page did not load. Choose another town, or try again in a few minutes.</Message>}
                {!failed && !g && <Message>Loading the garden year…</Message>}
                {g && (
                    <div className={waiting ? 'compare-days waiting' : 'compare-days'} aria-busy={waiting}>
                        <DateBar g={g} today={today} {...theDate} />
                        <Frost g={g} {...theDate} />
                        <Sow g={g} {...theDate} />
                        <HowMuchWater g={g} {...theDate} />
                        {g.winters.length > 0 && <FruitTrees g={g} />}
                        <GroundAround g={g} />
                        <section className="alt">
                            <div className="mrv-container">
                                <h2 id="garden-closer">Look closer</h2>
                                <nav className="town-more" aria-labelledby="garden-closer">
                                    {city?.ready && (
                                        <a href={`${pageHref(city)}?city=${encodeURIComponent(g.name)}`}>
                                            <b>Weather in {g.name}</b>
                                            This week, any date, and each day since 2017
                                        </a>
                                    )}
                                    {compare?.ready && (
                                        <a href={`${pageHref(compare)}?cities=${encodeURIComponent(g.name)}`}>
                                            <b>{compare.label}</b>
                                            How another town differs, and when
                                        </a>
                                    )}
                                    <a href="https://ucanr.edu/program/uc-master-gardener-program" target="_blank" rel="noopener">
                                        <b>
                                            UC Master Gardeners<span className="data-note-unseen">, opens in a new tab</span>
                                        </b>
                                        Local volunteers who answer garden questions
                                    </a>
                                </nav>
                                <p className="town-sub compare-manual">
                                    <a href="/manual#page-garden">How to read this page</a>
                                </p>
                            </div>
                        </section>
                    </div>
                )}
            </div>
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
