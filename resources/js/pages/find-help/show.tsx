import { ReportForm } from '@/components/find-help/report-form';
import { resolveNav } from '@/components/mrv/navigation';
import PublicLayout from '@/layouts/public-layout';
import { type HelpDetail } from '@/lib/find-help';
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

export default function FindHelpShow({
    resource,
    reportKinds,
    formToken,
    preview = false,
}: {
    resource: HelpDetail;
    reportKinds: Record<string, string>;
    formToken: string;
    private?: boolean;
    preview?: boolean;
}) {
    const { pages, account } = resolveNav(preview);

    return (
        <PublicLayout activeId="findhelp" pages={pages} account={account}>
            <Head title={`${resource.name} — Find Help — Mojave River Valley`}>
                <meta head-key="description" name="description" content={resource.description} />
            </Head>

            <div className="arts-backbar museum-backbar">
                <div className="mrv-container">
                    <Link href={route('findhelp.index')}>&larr; All help</Link>
                </div>
            </div>

            <div className="mrv-container arts-detail museum-detail">
                <header className="arts-title">
                    <div className="activity-eyebrow">{resource.type_label}</div>
                    <h1>{resource.name}</h1>
                    {resource.confirmed ? (
                        <p className="arts-notice">{resource.confirmed_label}.</p>
                    ) : (
                        <p className="arts-notice">Not confirmed with the provider. Call or check before you travel.</p>
                    )}
                </header>

                <div className="arts-columns">
                    <div>
                        <section className="arts-section">
                            <h2>About</h2>
                            <p>{resource.description}</p>
                            {resource.intake ? (
                                <p>
                                    <strong>How to start:</strong> {resource.intake}
                                </p>
                            ) : null}
                            {resource.eligibility ? (
                                <p>
                                    <strong>Who it is for:</strong> {resource.eligibility}
                                </p>
                            ) : null}
                            {resource.audience.length ? <p>Listed for: {resource.audience.join(', ')}.</p> : null}
                            {resource.directory ? (
                                <p className="card-note">This is a directory: it links to other providers rather than offering the service itself.</p>
                            ) : null}
                            {resource.categories_labels.length ? (
                                <div className="card-note">
                                    Kinds of help:
                                    <ul className="activity-links">
                                        {resource.categories_labels.map((c) => (
                                            <li key={c.id}>
                                                <Link href={`${route('findhelp.index')}?need=${c.id}`}>{c.label}</Link>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            ) : null}
                        </section>

                        <section className="arts-section">
                            <h2>Where this comes from</h2>
                            <p>
                                {resource.checked_label ? `${resource.checked_label}. ` : ''}
                                {resource.confirmed
                                    ? 'An editor confirmed the details with the provider on the date above, and they may have changed since.'
                                    : 'Nobody has confirmed these details with the provider, so hours, eligibility, cost and availability may have changed.'}{' '}
                                {resource.areas_label ? `Area as listed: ${resource.areas_label}.` : ''}
                            </p>
                            {resource.sources.length ? (
                                <ul className="arts-sources">
                                    {resource.sources.map((source) => (
                                        <li key={source.url}>
                                            <a href={source.url} target="_blank" rel="noopener noreferrer">
                                                {source.label}
                                            </a>
                                        </li>
                                    ))}
                                </ul>
                            ) : null}
                        </section>
                        <ReportForm slug={resource.slug} kinds={reportKinds} formToken={formToken} />
                    </div>

                    <aside className="arts-aside">
                        <div className="card">
                            <h2>Get in touch</h2>
                            <Facts
                                rows={[
                                    ['Phone', resource.phone],
                                    ['Email', resource.email],
                                    ['Address', resource.address],
                                    ['Listed hours', resource.hours],
                                    ['Cost', resource.cost],
                                    ['Languages', resource.languages],
                                ]}
                            />
                            {resource.phone_link ? (
                                <p>
                                    <a href={resource.phone_link}>Call {resource.phone}</a>
                                </p>
                            ) : null}
                            {resource.cta ? (
                                <p>
                                    <a href={resource.cta} target="_blank" rel="noopener noreferrer">
                                        {resource.directory ? 'Browse the directory' : 'Go to the provider’s website'} &rarr;
                                    </a>
                                </p>
                            ) : null}
                        </div>
                    </aside>
                </div>
            </div>
        </PublicLayout>
    );
}
