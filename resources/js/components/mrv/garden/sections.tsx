import { NotedHeading } from '@/components/mrv/data-note';
import { Drawing, Key, Numbers, Words } from '@/components/mrv/town/parts';
import { useWidth } from '@/components/mrv/valley/use-width';
import { classes } from '@/lib/mrv/classes';
import { drawFrost, drawFruit, drawGroundScale, drawSoak, drawSow, drawWater, GROUND_SCALES, INK } from '@/lib/mrv/garden/charts';
import { nextArea, PLANTS, settleArea, waterFor, type Garden } from '@/lib/mrv/garden/model';
import {
    frostNote,
    frostTable,
    frostWords,
    fruitWords,
    groundWords,
    KINDS,
    percent,
    soakWords,
    sowTable,
    sowWords,
    tomatoWords,
    waterTable,
    waterWords,
    whole,
} from '@/lib/mrv/garden/words';
import { C } from '@/lib/mrv/town/svg';
import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { DatedChart, MarkedChart, Night, type TheDate } from './dated';

type Part = TheDate & { g: Garden };

function Section({ id, alt = false, children }: { id: string; alt?: boolean; children: ReactNode }) {
    return (
        <section id={`garden-${id}`} className={classes('garden-section', alt && 'alt')}>
            <div className="mrv-container">{children}</div>
        </section>
    );
}

export function Frost({ g, ...date }: Part) {
    return (
        <Section id="frost">
            <NotedHeading text={frostNote(g)} sources={['temperatures', 'model']}>
                Between the frosts
            </NotedHeading>
            <Words>{frostWords(g, date.date)}</Words>
            <div className="card">
                <div className="town-legend top">
                    <Key color={INK.grow}>No frost risk, with the days it lasted</Key>
                    <span>
                        <Night />
                        Night with frost risk
                    </span>
                    <span>
                        <Night hard />
                        Hard freeze
                    </span>
                </div>
                <DatedChart id="garden-frost-chart" on={[g]} draw={(host) => drawFrost(host, g)} {...date} />
                <Numbers table={() => frostTable(g)} />
            </div>
        </Section>
    );
}

export function Sow({ g, ...date }: Part) {
    const years = g.years.length;

    return (
        <Section id="sow" alt>
            <NotedHeading
                text={`From the usual topsoil warmth here, ${g.span}, and the warmth each seed needs. It is modeled for bare ground; mulch and water keep a bed cooler in summer. Crops killed by frost wait until frost risk is over in ${years - 1} of ${years} years, and stop when too few days are left to ripen.`}
                sources={['seeds', 'model']}
            >
                What to sow, and when
            </NotedHeading>
            <Words>{sowWords(g, date.date)}</Words>
            <div className="card">
                <div className="town-legend top">
                    <Key color={INK.best}>Topsoil at its best for the seed</Key>
                    <Key color={INK.fair}>Seed comes up, but not at its best</Key>
                    <Key color={INK.cold}>Frost</Key>
                    <Key color={INK.hot}>Soil too hot</Key>
                </div>
                <DatedChart id="garden-sow-chart" on={[g]} draw={(host) => drawSow(host, g)} {...date} />
                <Words className="town-hint garden-small">{tomatoWords(g)}</Words>
                <p className="town-hint garden-small">
                    The colors show when seed comes up, not how the crop will do later. Lettuce, spinach and peas sown late in spring meet the summer
                    heat, and seed sown late in fall meets hard freezes.
                </p>
                <Numbers table={() => sowTable(g)} />
            </div>
        </Section>
    );
}

export function HowMuchWater({ g, ...date }: Part) {
    const [key, setKey] = useState<string>(PLANTS[0].key);
    const [area, setArea] = useState(100);
    const [typed, setTyped] = useState('100');
    const plant = PLANTS.find((p) => p.key === key) ?? PLANTS[0];
    const water = useMemo(() => waterFor(g, plant, area), [g, plant, area]);
    useEffect(() => setTyped(whole(area)), [area]);
    const take = () => {
        const v = Number(typed.replace(/[^0-9.]/g, ''));
        if (v > 0) setArea(settleArea(v));
        setTyped(whole(v > 0 ? settleArea(v) : area));
    };

    return (
        <Section id="water">
            <NotedHeading
                text={`The usual loss from watered grass, ${g.span}, times the share each kind of plant uses. For nine towns our yearly figure is from 6% under to 16% over the one in California's landscape rules. Sprinklers lose some water on the way, so they need more.`}
                sources={['seeds', 'model']}
            >
                How much water
            </NotedHeading>
            <Words>{waterWords(water, date.date)}</Words>
            <div className="town-two">
                <div className="card">
                    <div className="garden-controls">
                        <div className="town-presets" role="group" aria-label="What is growing">
                            {PLANTS.map((p) => (
                                <button key={p.key} type="button" aria-pressed={p.key === key} onClick={() => setKey(p.key)}>
                                    {p.label}
                                </button>
                            ))}
                        </div>
                        <div className="town-stepper garden-area">
                            <button type="button" aria-label="Smaller area" onClick={() => setArea(nextArea(area, false))}>
                                −
                            </button>
                            <label className="town-span">
                                <input
                                    inputMode="numeric"
                                    maxLength={6}
                                    aria-label="Area in square feet"
                                    value={typed}
                                    onChange={(e) => setTyped(e.target.value)}
                                    onBlur={take}
                                    onKeyDown={(e) => e.key === 'Enter' && take()}
                                />
                                sq ft
                            </label>
                            <button type="button" aria-label="Larger area" onClick={() => setArea(nextArea(area, true))}>
                                +
                            </button>
                        </div>
                    </div>
                    <DatedChart id="garden-water-chart" on={[g, water]} draw={(host) => drawWater(host, g, water)} {...date} />
                    <div className="town-legend">
                        <Key color={C.warm} line>
                            Gallons a week the plants use
                        </Key>
                        <Key color={INK.rain}>What rain gives</Key>
                    </div>
                    <Numbers table={() => waterTable(water)} />
                </div>
                <div className="card">
                    <h3>How long a soaking lasts</h3>
                    <Words className="town-sub">{soakWords(g, date.date)}</Words>
                    <MarkedChart id="garden-soak-chart" on={[g]} draw={(host) => drawSoak(host, g)} date={date.date} />
                </div>
            </div>
        </Section>
    );
}

export const FruitTrees = ({ g }: { g: Garden }) => (
    <Section id="fruit" alt>
        <NotedHeading
            text="Hours below 45° from November through February, worked out from each day's high and low. Within a few percent of hourly readings at Daggett and Palmdale airports on average; low by about 15% at Big Bear."
            sources={['seeds', 'temperatures']}
        >
            Winter cold for fruit trees
        </NotedHeading>
        <Words>{fruitWords(g)}</Words>
        <div className="card">
            <Drawing id="garden-fruit-chart" on={[g]} draw={(host) => drawFruit(host, g)} />
        </div>
    </Section>
);

export const GroundAround = ({ g }: { g: Garden }) => (
    <Section id="ground">
        <NotedHeading
            text="The top foot of the soils mapped within about two miles of the town's center. The pale marks are the other towns. Rock, washes and pavement are left out."
            sources={['soil']}
        >
            The ground around town
        </NotedHeading>
        <Words>{groundWords(g.ground)}</Words>
        <div className="card">
            <SoilKinds g={g} />
            <div className="compare-scales garden-scales">
                {GROUND_SCALES.map((scale) => (
                    <div key={scale.name}>
                        <h3>{scale.name}</h3>
                        <Drawing on={[g]} draw={(host) => drawGroundScale(host, g, scale)} />
                    </div>
                ))}
            </div>
            <p className="town-hint garden-small">
                <b>This describes the land around town, not your yard.</b> Fill, grading and years of watering change the soil. Only a test of your
                own soil tells you what is in it.
            </p>
        </div>
    </Section>
);
/** One bar split by kind of soil. A part too narrow for its words is named under the bar. */
function SoilKinds({ g }: { g: Garden }) {
    const [ref, width] = useWidth();
    const parts = KINDS.map(([key, name, color]) => ({ name, color, v: g.ground.kinds[key] ?? 0 })).filter((k) => k.v >= 0.005);
    const words = (k: { name: string; v: number }) => `${k.name} ${percent(k.v)}`;
    const fits = (k: { name: string; v: number }) => k.v * width > words(k).length * 7.6 + 12;
    const rest = parts.filter((k) => !fits(k));

    return (
        <div ref={ref} className="garden-kinds">
            <h3>The top foot, within two miles of town</h3>
            <div className="bar" role="img" aria-label={parts.map(words).join(', ')}>
                {parts.map((k) => (
                    <span key={k.name} style={{ flex: k.v, background: k.color, color: k.name === 'Loam' || k.name === 'Clay' ? C.card : C.ink }}>
                        {fits(k) && words(k)}
                    </span>
                ))}
            </div>
            {rest.length > 0 && (
                <div className="town-legend" aria-hidden="true">
                    {rest.map((k) => (
                        <Key key={k.name} color={k.color}>
                            {words(k)}
                        </Key>
                    ))}
                </div>
            )}
        </div>
    );
}
