/* eslint-disable @typescript-eslint/no-explicit-any -- the golden files are untyped JSON made by the legacy code */
import { MarketCard, MarketLegend } from '@/components/mrv/markets';
import { StationLegend } from '@/components/mrv/stations';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it, vi } from 'vitest';
import { asJson, readGolden } from './golden';
import { drawMarkers, mountMarkerMap, type MarkerMapSpec, type RegionMapHandle } from './leaflet-map';
import { benefitTicks, hasLocation, marketCountNote, marketPins, parseMarket, sortMarkets, type Market } from './markets';
import { allPoints, drawableStations, initialNetworks, stationCountNote, stationPins } from './stations';
import { canon } from './test-helpers/html-canon';

// Leaflet is replaced by the recording stand-in the legacy scripts ran against to make the golden file.
const log = vi.hoisted(() => [] as unknown[]);
vi.mock('leaflet', async () => {
    const { makeLeaflet } = await import('./__golden__/leaflet-stub.mjs');

    return makeLeaflet(log, { invalidateSize: true });
});

/**
 * The Farmers Markets and Data Explorer pages against the legacy scripts (markets.js, stations.js,
 * run unmodified over a fake DOM): what they wrote into the page and every Leaflet call they made. The React components
 * must build the same DOM, and the port's map functions must make the same Leaflet calls in the same order.
 */
const golden = readGolden<any>('phase3-golden.json.gz');
const inputs = readGolden<any>('phase3-inputs.json.gz');
const html = (node: React.ReactElement) => renderToStaticMarkup(node);
const takeLog = () => (log as any[]).splice(0, (log as any[]).length);

/** Tooltips and popups are HTML strings: compare them as DOM, everything else exactly. */
const normalizeCalls = (calls: any[]) =>
    asJson(calls).map(([name, args]: [string, any[]]) =>
        name === 'marker.bindTooltip' || name === 'marker.bindPopup' ? [name, [canon(args[0]), ...args.slice(1)]] : [name, args],
    );

const ebtOnly = (m: Market): Market => ({
    ...m,
    assistance_programs: (m.assistance_programs || []).filter((p) => /ebt|calfresh|snap/i.test(p.program || '')),
});

describe('Farmers Markets (markets.js)', () => {
    for (const variant of Object.keys(inputs.markets)) {
        it(variant, () => {
            const expected = golden.markets[variant];
            // The legacy card ticked EBT only; the port also ticks Market Match and Senior WIC (an intended difference,
            // tested below), so those two are left out here.
            const markets = sortMarkets(inputs.markets[variant].map(parseMarket)).map(ebtOnly);
            const pins = marketPins(markets);

            expect(marketCountNote(markets)).toBe(expected.count);
            expect(canon(html(<MarketLegend markets={markets} />), 'map-legend')).toBe(canon(expected.legend, 'map-legend'));
            expect(
                canon(
                    html(
                        <>
                            {markets.map((m, i) => (
                                <MarketCard key={i} market={m} />
                            ))}
                        </>,
                    ),
                    'grid',
                ),
            ).toBe(canon(expected.grid, 'grid'));
            // No located market: production puts a message where the map would be.
            expect(pins.length === 0).toBe(expected.map.startsWith('<div class="error-panel">No market locations'));
            expect(markets.filter(hasLocation)).toHaveLength(pins.length);

            takeLog();
            if (pins.length) {
                mountMarkerMap('market-map', {
                    markers: pins,
                    fitPoints: pins.map((p) => [p.lat, p.lon]),
                    fit: { padding: 30, maxZoom: 11 },
                    appendOnly: true,
                });
            }
            expect(normalizeCalls(takeLog())).toEqual(normalizeCalls(expected.calls));
        });
    }

    it('ticks each benefit answered yes, in a fixed order, and leaves out an unconfirmed one', () => {
        const base = parseMarket(inputs.markets.real[0]);
        const program = (name: string, status: string) => ({ program: name, status });
        const market = (programs: Array<{ program: string; status: string }>): Market => ({ ...base, assistance_programs: programs });

        expect(benefitTicks(market([]))).toEqual([]);
        expect(
            benefitTicks(
                market([program('Senior WIC', 'accepted'), program('Market Match', 'accepted'), program('CalFresh / SNAP EBT', 'accepted')]),
            ),
        ).toEqual(['EBT accepted', 'Market Match', 'Senior WIC accepted']);
        expect(
            benefitTicks(
                market([program('CalFresh / SNAP EBT', 'unconfirmed'), program('Market Match', 'unconfirmed'), program('Senior WIC', 'accepted')]),
            ),
        ).toEqual(['Senior WIC accepted']);

        const card = html(<MarketCard market={market([program('Market Match', 'accepted'), program('Senior WIC', 'accepted')])} />);
        expect(card).toContain('✓ Market Match');
        expect(card).toContain('✓ Senior WIC accepted');
        expect(card).not.toContain('EBT accepted');
    });

    it('keeps the production error text for a failed request', () => {
        expect(golden.markets.httpError.grid).toBe(
            '<div class="error-panel">Couldn\'t load farmers market data right now. Market fetch failed: HTTP 503</div>',
        );
    });
});

describe('Data Explorer (stations.js)', () => {
    for (const variant of Object.keys(inputs.stations)) {
        it(variant, () => {
            const stations = inputs.stations[variant];
            const active = initialNetworks(stations);
            const steps = golden.stations[variant] as any[];
            let handle: RegionMapHandle | null = null;
            const spec = (): MarkerMapSpec => ({
                markers: stationPins(drawableStations(stations, active)),
                fitPoints: allPoints(stations),
                fit: { padding: 24, maxZoom: 11 },
                fitFirst: true,
            });

            takeLog();
            steps.forEach((step, i) => {
                if (i === 0) {
                    handle = mountMarkerMap('station-map', spec());
                } else {
                    const network = step.step.replace('toggle ', '');
                    if (active.has(network)) active.delete(network);
                    else active.add(network);
                    drawMarkers((handle as RegionMapHandle).markers, spec().markers, { clear: true });
                }
                const drawn = drawableStations(stations, active);
                expect(stationCountNote(drawn.length, stations.length), step.step).toBe(step.count);
                expect(canon(html(<StationLegend stations={stations} active={active} onToggle={() => {}} />), 'map-legend'), step.step).toBe(
                    canon(step.legend, 'map-legend'),
                );
                expect(normalizeCalls(takeLog()), step.step).toEqual(normalizeCalls(step.calls));
            });
        });
    }

    it('the legacy page shows the error text for a failed request', () => {
        expect(golden.stations.httpError[0].map).toBe(
            '<div class="error-panel">Couldn\'t load station data right now. Station fetch failed: HTTP 500</div>',
        );
    });
});
