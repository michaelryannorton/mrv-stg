import { resolveNav } from '@/components/mrv/navigation';
import MuseumGallery from '@/components/museums/gallery';
import PublicLayout from '@/layouts/public-layout';
import { type OutingDetail, type OutingPart } from '@/lib/outdoors';
import { Head, Link } from '@inertiajs/react';

function Facts({ rows }: { rows: [string, string | null][] }) {
    const filled = rows.filter(([, value]) => value);

    return filled.length ? (
        <dl className="arts-facts">
            {filled.map(([label, value]) => (
                <div key={label}>
                    <dt>{label}</dt>
                    <dd>{value}</dd>
                </div>
            ))}
        </dl>
    ) : null;
}

function Parts({ title, parts }: { title: string; parts: OutingPart[] }) {
    return parts.length ? (
        <section className="arts-section">
            <h2>{title}</h2>
            <ul className="arts-sources">
                {parts.map((part) => (
                    <li key={part.slug}>
                        <Link href={route('outdoors.show', part.slug)}>{part.name}</Link>
                        {[part.kind, part.length, part.access_label].filter(Boolean).map((text) => ` · ${text}`)}
                    </li>
                ))}
            </ul>
        </section>
    ) : null;
}

export default function OutdoorsShow({ outing, preview = false }: { outing: OutingDetail; preview?: boolean }) {
    const { pages, account } = resolveNav(preview);
    const eyebrow = [outing.kind, outing.locality].filter(Boolean).join(' · ');
    const gain = outing.gain_ft ? `${outing.gain_ft.toLocaleString('en-US')} feet` : null;

    return (
        <PublicLayout activeId="outdoors" pages={pages} account={account}>
            <Head title={`${outing.name} — Outdoors — Mojave River Valley`}>
                {outing.summary ? <meta head-key="description" name="description" content={outing.summary} /> : null}
            </Head>

            <div className="arts-backbar museum-backbar">
                <div className="mrv-container">
                    {outing.parent ? (
                        <Link href={route('outdoors.show', outing.parent.slug)}>&larr; {outing.parent.name}</Link>
                    ) : (
                        <Link href={route('outdoors.index')}>&larr; All outdoor places</Link>
                    )}
                </div>
            </div>

            <div className="mrv-container arts-detail museum-detail">
                <header className="arts-title">
                    <div className="activity-eyebrow">{eyebrow}</div>
                    <h1>{outing.name}</h1>
                    {outing.access !== 'listed' ? <p className="arts-notice">{outing.access_label}.</p> : null}
                </header>

                <MuseumGallery pictures={outing.pictures} name={outing.name} />

                <div className="arts-columns">
                    <div>
                        <section className="arts-section">
                            <h2>About</h2>
                            {outing.summary ? <p>{outing.summary}</p> : null}
                            {outing.activities.length ? (
                                <p>
                                    <strong>What people do here:</strong> {outing.activities.join(', ')}.
                                </p>
                            ) : null}
                            {outing.how_to_participate ? (
                                <p>
                                    <strong>How to take part:</strong> {outing.how_to_participate}
                                </p>
                            ) : null}
                        </section>

                        <Parts title={outing.kind === 'Trail' ? 'Parts of this route' : 'Inside this place'} parts={outing.children} />

                        {outing.research_note || outing.access_note || outing.access_detail ? (
                            <section className="arts-section">
                                <h2>{outing.summary ? 'More from our research' : 'From our research'}</h2>
                                {outing.research_note && !outing.summary ? <p>{outing.research_note}</p> : null}
                                {outing.access_detail ? <p>{outing.access_detail}</p> : null}
                                {outing.access_note ? (
                                    <p>
                                        <strong>Getting there:</strong> {outing.access_note}
                                    </p>
                                ) : null}
                                <p className="card-note">
                                    These notes are from our research of published sources. They are not the manager&rsquo;s own statement.
                                </p>
                            </section>
                        ) : null}

                        <Parts title="Related places" parts={outing.related} />

                        <section className="arts-section">
                            <h2>Where this comes from</h2>
                            {outing.needs_check ? (
                                <p className="arts-notice">We could not confirm all of these details. Check with the manager before you go.</p>
                            ) : null}
                            <p>
                                {outing.checked_label ? `${outing.checked_label}, from the pages below. ` : ''}
                                We have not visited, so check conditions, fees and access with the manager before a special trip. Trails and roads
                                close for weather, fire and repair.
                            </p>
                            {outing.sources.length ? (
                                <ul className="arts-sources">
                                    {outing.sources.map((source) => (
                                        <li key={source.url}>
                                            <a href={source.url} target="_blank" rel="noopener noreferrer">
                                                {source.label}
                                            </a>
                                        </li>
                                    ))}
                                </ul>
                            ) : null}
                        </section>
                    </div>

                    <aside className="arts-aside">
                        <div className="card">
                            <h2>Visit</h2>
                            <Facts
                                rows={[
                                    ['Visiting', outing.access_label],
                                    ['Area', outing.region],
                                    ['Length', outing.length],
                                    ['Effort', outing.effort],
                                    ['Climb', gain],
                                    ['Cost', outing.cost],
                                    ['Where to start', outing.location_hint],
                                ]}
                            />
                            {outing.maps_url ? (
                                <p>
                                    <a href={outing.maps_url} target="_blank" rel="noopener noreferrer">
                                        Find on a map &rarr;
                                    </a>
                                </p>
                            ) : (
                                <p className="card-note">No place to start is confirmed.</p>
                            )}
                        </div>
                    </aside>
                </div>
            </div>
        </PublicLayout>
    );
}
