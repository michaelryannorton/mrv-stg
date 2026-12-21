import { resolveNav } from '@/components/mrv/navigation';
import MuseumGallery from '@/components/museums/gallery';
import PublicLayout from '@/layouts/public-layout';
import { type MuseumDetail } from '@/lib/museums';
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

export default function MuseumShow({ museum, preview = false }: { museum: MuseumDetail; preview?: boolean }) {
    const { pages, account } = resolveNav(preview);
    const eyebrow = [museum.topic_label || museum.category, museum.community].filter(Boolean).join(' · ');

    return (
        <PublicLayout activeId="museums" pages={pages} account={account}>
            <Head title={`${museum.name} — Museums — Mojave River Valley`}>
                <meta head-key="description" name="description" content={museum.summary} />
            </Head>

            <div className="arts-backbar museum-backbar">
                <div className="mrv-container">
                    <Link href={route('museums.index')}>&larr; All museums</Link>
                </div>
            </div>

            <div className="mrv-container arts-detail museum-detail">
                <header className="arts-title">
                    <div className="activity-eyebrow">{eyebrow}</div>
                    <h1>{museum.name}</h1>
                    {museum.operator && museum.operator !== museum.name ? <p className="arts-by">Run by {museum.operator}</p> : null}
                    {museum.alternate_names.length ? <p className="arts-by">Also called {museum.alternate_names.join(', ')}</p> : null}
                    {museum.notice ? <p className="arts-notice">{museum.notice}.</p> : null}
                </header>

                <MuseumGallery pictures={museum.pictures} name={museum.name} />

                <div className="arts-columns">
                    <div>
                        <section className="arts-section">
                            <h2>About</h2>
                            <p>{museum.summary}</p>
                            {museum.highlights ? (
                                <p>
                                    <strong>On view or on offer:</strong> {museum.highlights}.
                                </p>
                            ) : null}
                        </section>

                        {museum.visit_notes || museum.extras.length ? (
                            <section className="arts-section">
                                <h2>Notes for your visit</h2>
                                {museum.visit_notes ? <p>{museum.visit_notes}</p> : null}
                                <Facts rows={museum.extras.map((e) => [e.label, e.text])} />
                                <p className="card-note">
                                    These notes are from our research of published sources. They are not the museum&rsquo;s own statement.
                                </p>
                            </section>
                        ) : null}

                        <section className="arts-section">
                            <h2>Where this comes from</h2>
                            {museum.needs_check ? (
                                <p className="arts-notice">We could not confirm all of these details with the museum. Call before you travel.</p>
                            ) : null}
                            <p>
                                {museum.checked_label ? `${museum.checked_label}, from the pages below. ` : ''}
                                We have not phoned or visited, so check hours, fees and access with the museum before a special trip.
                            </p>
                            {museum.sources.length ? (
                                <ul className="arts-sources">
                                    {museum.sources.map((source) => (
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
                                    ['Visiting', museum.visit_label],
                                    ['Hours', museum.hours],
                                    ['Address', museum.address ? `${museum.address}, ${museum.community}, CA` : null],
                                ]}
                            />
                            {museum.address ? null : <p className="card-note">No street address is confirmed.</p>}
                            {museum.maps_url ? (
                                <p>
                                    <a href={museum.maps_url} target="_blank" rel="noopener noreferrer">
                                        Find on a map &rarr;
                                    </a>
                                </p>
                            ) : null}
                            <dl className="arts-facts">
                                {museum.phone ? (
                                    <div>
                                        <dt>Phone</dt>
                                        <dd>{museum.phone_link ? <a href={museum.phone_link}>{museum.phone}</a> : museum.phone}</dd>
                                    </div>
                                ) : null}
                                {museum.email ? (
                                    <div>
                                        <dt>Email</dt>
                                        <dd>
                                            <a href={`mailto:${museum.email}`}>{museum.email}</a>
                                        </dd>
                                    </div>
                                ) : null}
                            </dl>
                        </div>

                        <div className="card">
                            <h2>Admission</h2>
                            {museum.admission.length ? (
                                <dl className="arts-facts">
                                    {museum.admission.map((row, i) => (
                                        <div key={`${row.who}-${i}`}>
                                            <dt>{row.who}</dt>
                                            <dd>
                                                {row.price}
                                                {row.note ? ` · ${row.note}` : ''}
                                            </dd>
                                        </div>
                                    ))}
                                </dl>
                            ) : (
                                <p>{museum.cost}.</p>
                            )}
                        </div>
                    </aside>
                </div>
            </div>
        </PublicLayout>
    );
}
