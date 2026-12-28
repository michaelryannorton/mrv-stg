import { CitySelect } from '@/components/mrv/city-select';
import { NotedHeading } from '@/components/mrv/data-note';
import { pageById, resolveNav } from '@/components/mrv/navigation';
import { type DataStatus } from '@/components/mrv/site-footer';
import { pageHref } from '@/components/mrv/site-header';
import { Tip } from '@/components/mrv/town/parts';
import { DroughtHistory } from '@/components/mrv/valley/drought-history';
import { FitTowns } from '@/components/mrv/valley/fit';
import { PickDay, type WeekState } from '@/components/mrv/valley/pick';
import { MonthByMonth } from '@/components/mrv/valley/years';
import PublicLayout from '@/layouts/public-layout';
import { fetchDrought, type Drought } from '@/lib/mrv/valley/drought';
import { fetchValley, fetchWeek, makeWeek, type Valley, type ValleyTown, type WeekAnswer } from '@/lib/mrv/valley/model';
import { openingWords } from '@/lib/mrv/valley/words';
import { Head } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

// The Overview, "Weather across the valley": how the weather changes from town to town, for someone who lives here or who has not yet
// chosen a town. Weather by Town takes over from there. The figures are in lib/mrv/valley/, and the server sums up the 36 towns
// (App\Support\Weather\ValleySummary), so this page never loads every day of every town.

const DESCRIPTION =
    'How the weather changes from town to town across the Mojave River Valley: this week, a usual month, which towns would suit you, and drought since 2000.';
const FIRST_TOWN = 'Victorville';

/** `waiting` until it arrives, null when it did not. */
type Loaded<T> = T | 'waiting' | null;

export default function OverviewIndex({ preview = false }: { preview?: boolean }) {
    const { pages, account } = resolveNav(preview);
    const [valley, setValley] = useState<Loaded<Valley>>('waiting');
    const [answer, setAnswer] = useState<Loaded<WeekAnswer>>('waiting');
    const [drought, setDrought] = useState<Loaded<Drought>>('waiting');

    useEffect(() => {
        let alive = true;
        const read = <T,>(asked: Promise<T | null>, set: (v: Loaded<T>) => void) =>
            asked.then(
                (v) => alive && set(v),
                (err) => {
                    console.error(err);
                    if (alive) set(null);
                },
            );
        read(fetchValley(), setValley);
        read(fetchWeek(), setAnswer);
        read(fetchDrought(), setDrought);

        return () => {
            alive = false;
        };
    }, []);

    const ready = valley === 'waiting' ? null : valley;
    const week = useMemo<WeekState>(
        () => (answer === 'waiting' ? 'waiting' : answer && ready ? makeWeek(answer, ready.towns) : null),
        [answer, ready],
    );

    const city = pageById(pages, 'city');
    const compare = pageById(pages, 'compare');
    const townHref = (name: string, more = '') => `${city ? pageHref(city) : '/weather-by-town'}?city=${encodeURIComponent(name)}${more}`;
    const compareHref = compare?.ready ? (names: string[]) => `${pageHref(compare)}?cities=${names.map(encodeURIComponent).join(',')}` : null;
    const closer = [
        ['city', 'One town: this week, any date, and each day since 2017'],
        ['compare', 'Two to four towns side by side'],
        ['garden', 'Frost dates, soil and watering'],
        ['climate', 'What models expect by 2050'],
    ].flatMap(([id, words]) => {
        const page = pageById(pages, id);
        return page?.ready ? [{ page, words }] : [];
    });
    const dataStatus: DataStatus | null = ready
        ? { state: '', message: `Data to ${ready.last}` }
        : valley === null
          ? { state: 'error', message: 'Data failed to load' }
          : null;

    return (
        <PublicLayout activeId="overview" pages={pages} account={account} dataStatus={dataStatus}>
            <Head title="Weather Across the Valley — Mojave River Valley">
                <meta head-key="description" name="description" content={DESCRIPTION} />
            </Head>
            <div className="town-page valley-page">
                <section className="hero town-hero">
                    <div className="mrv-container">
                        <div className="eyebrow">Overview</div>
                        <h1>Weather across the valley</h1>
                        {ready && <p className="town-lede valley-lede">{openingWords(ready.towns, week === 'waiting' ? null : week)}</p>}
                        {ready && answer !== 'waiting' && <Alerts alerts={answer?.alerts ?? []} towns={ready.towns} townHref={townHref} />}
                        {ready && <GoToTown towns={ready.towns} townHref={townHref} />}
                    </div>
                </section>

                {!ready && (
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
                {ready && (
                    <>
                        <section id="valley-pick">
                            <div className="mrv-container">
                                <NotedHeading
                                    text={`This week is the National Weather Service forecast. A usual year is the middle high and low, and the average rain and windy days, of ${ready.span}, from a weather model with corrected temperatures. The shaded ground is from the USGS National Map 3D Elevation Program.`}
                                    sources={['forecast', 'temperatures', 'model', 'elevation']}
                                >
                                    Pick a day, or a month
                                </NotedHeading>
                                <PickDay towns={ready.towns} week={week} month={new Date().getMonth()} townHref={townHref} />
                            </div>
                        </section>
                        <section id="valley-fit" className="alt">
                            <div className="mrv-container">
                                <NotedHeading
                                    text={`Averages of ${ready.span} from a weather model, with corrected temperatures. Wind has not been checked against local stations. Weather varies within a town too.`}
                                    sources={['temperatures', 'model']}
                                >
                                    Which towns would suit you?
                                </NotedHeading>
                                <p className="town-say">
                                    Each dot is a town. Drag the ends of a line to say what you would put up with, and see which towns are left.
                                </p>
                                <FitTowns towns={ready.towns} townHref={townHref} compareHref={compareHref} />
                            </div>
                        </section>
                        <section id="valley-months">
                            <div className="mrv-container">
                                <NotedHeading
                                    text={`Each month against the middle value of that month, ${ready.span}, averaged over the towns. From a weather model with corrected temperatures. The extremes are not official records.`}
                                    sources={['temperatures', 'model']}
                                >
                                    Month by month since 2017
                                </NotedHeading>
                                <MonthByMonth valley={ready} monthHref={townHref} />
                            </div>
                        </section>
                    </>
                )}
                <section id="valley-drought" className="alt">
                    <div className="mrv-container">
                        <NotedHeading
                            text="Published each week for San Bernardino County, which is far larger than the valley. A few of the towns are in other counties."
                            sources={['drought']}
                        >
                            Drought
                        </NotedHeading>
                        {drought && drought !== 'waiting' ? (
                            <DroughtHistory d={drought} />
                        ) : (
                            <p className="town-say" role="status">
                                {drought === null
                                    ? 'The drought figures did not load. Please try again in a few minutes.'
                                    : 'Loading the drought figures…'}
                            </p>
                        )}
                    </div>
                </section>
                <section>
                    <div className="mrv-container">
                        <h2 id="valley-closer">Look closer</h2>
                        <nav className="town-more" aria-labelledby="valley-closer">
                            {closer.map(({ page, words }) => (
                                <a key={page.id} href={pageHref(page)}>
                                    <b>{page.label}</b>
                                    {words}
                                </a>
                            ))}
                        </nav>
                        <p className="town-sub valley-manual">
                            <a href="/manual#page-overview">How to read this page</a>
                        </p>
                    </div>
                </section>
            </div>
            <Tip />
        </PublicLayout>
    );
}

/** Each kind of alert with the towns it covers; a town's own page has its words. */
function Alerts({
    alerts,
    towns,
    townHref,
}: {
    alerts: Array<{ event: string; towns: number[] }>;
    towns: ValleyTown[];
    townHref: (name: string) => string;
}) {
    const named = alerts
        .map((a) => ({ event: a.event, names: towns.filter((t) => a.towns.includes(t.id)).map((t) => t.name) }))
        .filter((a) => a.names.length);

    return named.map(({ event, names }) => (
        <div key={event} className="town-alert">
            <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M12 3L22 20H2Z" fill="none" stroke="currentColor" strokeWidth="2" strokeLinejoin="round" />
                <path d="M12 10v4M12 17v.5" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" />
            </svg>
            <div>
                <b>{event}</b>
                {names.length === towns.length
                    ? `All ${towns.length} towns`
                    : names.map((name, i) => (
                          <span key={name}>
                              {i > 0 && (i === names.length - 1 ? ' and ' : ', ')}
                              <a href={townHref(name)}>{name}</a>
                          </span>
                      ))}
            </div>
        </div>
    ));
}

function GoToTown({ towns, townHref }: { towns: ValleyTown[]; townHref: (name: string) => string }) {
    const [name, setName] = useState(() => (towns.find((t) => t.name === FIRST_TOWN) ?? towns[0]).name);

    return (
        <div className="town-pick valley-go">
            <label htmlFor="valley-town">See one town in detail</label>
            <CitySelect id="valley-town" names={towns.map((t) => t.name)} value={name} onChange={setName} />
            <a className="valley-open" href={townHref(name)}>
                Open Weather by Town
            </a>
        </div>
    );
}
