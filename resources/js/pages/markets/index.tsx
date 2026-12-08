import { DirectoryHero, mapBoxStyle } from '@/components/mrv/directory-hero';
import { MarkerMapView } from '@/components/mrv/map';
import { MarketCard, MarketLegend } from '@/components/mrv/markets';
import { resolveNav } from '@/components/mrv/navigation';
import PublicLayout from '@/layouts/public-layout';
import { marketCountNote, marketPins, parseMarket, sortMarkets, type MarketRow } from '@/lib/mrv/markets';
import { Head } from '@inertiajs/react';
import { useMemo } from 'react';

// Farmers Market Directory (production: markets.html with js/markets.js): a regional map and a card grid.

const DESCRIPTION =
    "Every farmers market and community market we've researched across the Mojave River Valley region — schedules, seasons, products, and how to find them.";

export default function MarketsIndex({ markets: rows, preview = false }: { markets: MarketRow[]; preview?: boolean }) {
    const { pages, account } = resolveNav(preview);
    const markets = useMemo(() => sortMarkets(rows.map(parseMarket)), [rows]);
    const pins = useMemo(() => marketPins(markets), [markets]);
    const fitPoints = useMemo(() => pins.map((p) => [p.lat, p.lon] as [number, number]), [pins]);

    return (
        <PublicLayout activeId="markets" pages={pages} account={account}>
            <Head title="Farmers Markets — Mojave River Valley">
                <meta head-key="description" name="description" content={DESCRIPTION} />
            </Head>

            <DirectoryHero eyebrow="Farmers Market Directory" title="Which market, when, and why">
                Every recurring farmers and community market we've researched across the Victor Valley, Barstow area, San Bernardino Mountains, and
                Antelope Valley — with real schedules, not just a list of names.
            </DirectoryHero>

            <section>
                <div className="mrv-container">
                    <div className="section-heading">
                        <h2>Regional Market Map</h2>
                    </div>
                    <p className="card-note">Click any pin for its schedule at a glance. Colors group markets by region.</p>
                    <div className="map-legend" id="market-legend">
                        <MarketLegend markets={markets} />
                    </div>
                    {pins.length > 0 ? (
                        <MarkerMapView
                            id="market-map"
                            style={mapBoxStyle(520)}
                            markers={pins}
                            fitPoints={fitPoints}
                            fit={{ padding: 30, maxZoom: 11 }}
                            appendOnly
                        />
                    ) : (
                        <div id="market-map" style={mapBoxStyle(520)}>
                            <div className="error-panel">No market locations available yet.</div>
                        </div>
                    )}
                </div>
            </section>

            <section className="alt">
                <div className="mrv-container">
                    <div className="section-heading">
                        <h2>All Markets</h2>
                    </div>
                    <p className="card-note" id="market-count-note">
                        {marketCountNote(markets)}
                    </p>
                    <div className="grid-markets grid" id="market-grid" style={{ marginTop: '16px' }}>
                        {markets.map((m, i) => (
                            <MarketCard key={m.id ?? i} market={m} />
                        ))}
                    </div>
                    <p className="census-notice">
                        Map points: This product uses the Census Bureau Data API but is not endorsed or certified by the Census Bureau.
                    </p>
                    <p className="census-notice">
                        Geocoding by <a href="https://www.geocod.io/">Geocodio</a>. Address data from public sources including the U.S. Census Bureau,
                        state and local governments, OpenAddresses, © OpenStreetMap contributors, and GeoNames (CC BY 4.0).{' '}
                        <a href="https://www.geocod.io/data-sources/">Source details</a>.
                    </p>
                </div>
            </section>
        </PublicLayout>
    );
}
