import { DirectoryHero } from '@/components/mrv/directory-hero';
import { resolveNav } from '@/components/mrv/navigation';
import PublicLayout from '@/layouts/public-layout';
import {
    groupHelp,
    helpQuery,
    isNarrowed,
    needCounts,
    NO_HELP_CHOICES,
    parseHelpChoices,
    type HelpCard,
    type HelpChoices,
    type HelpNeed,
} from '@/lib/find-help';
import { replaceSearch } from '@/lib/mrv/address';
import { classes } from '@/lib/mrv/classes';
import { Head, Link } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

const DESCRIPTION =
    'Food, housing, health care, money, work and more: help in Victorville, Hesperia, Apple Valley, Adelanto, Barstow and Lucerne Valley, with county, state and national help.';

function Contact({ card }: { card: HelpCard }) {
    return (
        <p className="help-contact">
            {card.phone_link ? <a href={card.phone_link}>Call {card.phone}</a> : card.phone ? <span>{card.phone}</span> : null}
            {card.cta ? (
                <a href={card.cta} target="_blank" rel="noopener noreferrer">
                    {card.directory ? 'Browse the directory' : 'Provider’s website'} &rarr;
                </a>
            ) : null}
        </p>
    );
}

function HelpItem({ card }: { card: HelpCard }) {
    return (
        <div className="card activity-card help-card">
            <div className="activity-eyebrow">{card.type_label}</div>
            <h3>
                <Link href={route('findhelp.show', card.slug)}>{card.name}</Link>
            </h3>
            <p>{card.description}</p>
            {card.confirmed ? (
                <span className="activity-soon-badge">{card.confirmed_label}</span>
            ) : (
                <span className="activity-soon-badge">Not confirmed</span>
            )}
            <dl className="activity-facts">
                {card.hours ? (
                    <div>
                        <dt>Listed hours</dt>
                        <dd>{card.hours}</dd>
                    </div>
                ) : null}
                {card.cost ? (
                    <div>
                        <dt>Cost</dt>
                        <dd>{card.cost}</dd>
                    </div>
                ) : null}
            </dl>
            <Contact card={card} />
        </div>
    );
}

export default function FindHelpIndex({
    resources,
    needs,
    places,
    preview = false,
}: {
    resources: HelpCard[];
    needs: HelpNeed[];
    places: Record<string, string>;
    private?: boolean;
    preview?: boolean;
}) {
    const { pages, account } = resolveNav(preview);
    const [choices, setChoices] = useState<HelpChoices>(() => parseHelpChoices(typeof window === 'undefined' ? '' : window.location.search));

    // Only the need and the community are written in the address. The search words stay in the browser.
    useEffect(() => replaceSearch(helpQuery(choices)), [choices.need, choices.place]); // eslint-disable-line react-hooks/exhaustive-deps

    const change = (next: Partial<HelpChoices>) => setChoices((current) => ({ ...current, ...next }));
    const groups = useMemo(() => groupHelp(resources, choices, places), [resources, choices, places]);
    const counts = useMemo(() => needCounts(resources, choices, places), [resources, choices, places]);
    const urgent = resources.filter((card) => card.urgent);
    const total = groups.reduce((sum, group) => sum + group.cards.length, 0);
    const placeName = choices.place ? (places[choices.place] ?? '') : '';
    const chosen = needs.find((need) => need.id === choices.need.split('.')[0]);
    const unconfirmed = resources.some((card) => !card.confirmed);
    const here = groups.find((group) => group.key === 'here');

    return (
        <PublicLayout activeId="findhelp" pages={pages} account={account}>
            <Head title="Find Help — Mojave River Valley">
                <meta head-key="description" name="description" content={DESCRIPTION} />
            </Head>

            <DirectoryHero eyebrow="Community" title="Find help in the High Desert">
                Food, housing, health care, money, work and more, in Victorville, Hesperia, Apple Valley, Adelanto, Barstow and Lucerne Valley, with
                county, state and national help for places that have none listed. If someone is in danger or needs emergency help, call 911.
            </DirectoryHero>

            <section className="alt">
                <div className="mrv-container">
                    {urgent.length ? (
                        <div className="card help-urgent">
                            <h2>Need to talk to someone now?</h2>
                            <ul>
                                {urgent.map((card) => (
                                    <li key={card.slug}>
                                        <Link href={route('findhelp.show', card.slug)}>{card.name}</Link>
                                        {card.phone_link ? (
                                            <>
                                                {' '}
                                                <a href={card.phone_link}>Call {card.phone}</a>
                                            </>
                                        ) : card.cta ? (
                                            <>
                                                {' '}
                                                <a href={card.cta} target="_blank" rel="noopener noreferrer">
                                                    Open their website &rarr;
                                                </a>
                                            </>
                                        ) : null}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ) : null}

                    {unconfirmed ? (
                        <p className="card-note help-notice">
                            These listings come from published sources, gathered in December 2026. Most have not been confirmed with the providers, so
                            hours, eligibility and even whether a program is still running may have changed. Call or check before you travel.
                        </p>
                    ) : null}

                    <div className="control-row event-filters">
                        <label className="event-filter">
                            <span className="control-row-label">Where</span>
                            <select className="select" value={choices.place} onChange={(e) => change({ place: e.target.value })}>
                                <option value="">The whole High Desert</option>
                                {Object.entries(places).map(([id, name]) => (
                                    <option key={id} value={id}>
                                        {name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="event-filter event-search">
                            <span className="control-row-label">Search</span>
                            <input
                                className="select"
                                type="search"
                                placeholder="A name or what you need"
                                value={choices.q}
                                onChange={(e) => change({ q: e.target.value })}
                            />
                        </label>
                        {isNarrowed(choices) ? (
                            <div className="event-filter">
                                <button type="button" className="btn-toggle" onClick={() => setChoices(NO_HELP_CHOICES)}>
                                    Clear choices
                                </button>
                            </div>
                        ) : null}
                    </div>

                    <h2 id="needs-heading">What do you need?</h2>
                    <div className="help-needs" role="group" aria-labelledby="needs-heading">
                        <button
                            type="button"
                            aria-pressed={choices.need === ''}
                            className={classes('btn-toggle', choices.need === '' && 'active')}
                            onClick={() => change({ need: '' })}
                        >
                            Everything
                        </button>
                        {needs.map((need) => {
                            const count = counts.get(need.id) ?? 0;

                            return (
                                <button
                                    key={need.id}
                                    type="button"
                                    aria-pressed={choices.need.split('.')[0] === need.id}
                                    className={classes('btn-toggle', choices.need.split('.')[0] === need.id && 'active')}
                                    onClick={() => change({ need: need.id })}
                                    disabled={count === 0 && choices.need.split('.')[0] !== need.id}
                                >
                                    {need.label} ({count})
                                </button>
                            );
                        })}
                    </div>

                    {chosen && chosen.children.length > 1 ? (
                        <div className="help-needs" role="group" aria-label={`Kinds of help for ${chosen.label}`}>
                            <button
                                type="button"
                                aria-pressed={choices.need === chosen.id}
                                className={classes('btn-toggle', choices.need === chosen.id && 'active')}
                                onClick={() => change({ need: chosen.id })}
                            >
                                All {chosen.label.toLowerCase()}
                            </button>
                            {chosen.children.map((kind) => (
                                <button
                                    key={kind.id}
                                    type="button"
                                    aria-pressed={choices.need === kind.id}
                                    className={classes('btn-toggle', choices.need === kind.id && 'active')}
                                    onClick={() => change({ need: kind.id })}
                                    disabled={(counts.get(kind.id) ?? 0) === 0 && choices.need !== kind.id}
                                >
                                    {kind.label} ({counts.get(kind.id) ?? 0})
                                </button>
                            ))}
                        </div>
                    ) : null}
                    {chosen ? <p className="card-note">{chosen.definition}</p> : null}

                    <p className="card-note" role="status">
                        {total} {total === 1 ? 'listing' : 'listings'}
                        {placeName ? ` for ${placeName} and beyond` : ''}.
                    </p>

                    {choices.place && here && here.cards.length === 0 ? (
                        <p className="help-empty">
                            {choices.need ? 'No listing for this need in' : 'No listing in'} {placeName} yet. The county-wide and statewide help below
                            is open to people who live there.
                        </p>
                    ) : null}
                    {total === 0 ? (
                        <p>{resources.length === 0 ? 'Nothing is listed yet.' : 'Nothing matches those choices. Clear a choice to see more.'}</p>
                    ) : null}

                    {groups.map((group) =>
                        group.cards.length ? (
                            <div key={group.key} className="directory-group">
                                <h2>{group.title}</h2>
                                {group.note ? <p className="card-note">{group.note}</p> : null}
                                <div className="activity-grid grid">
                                    {group.cards.map((card) => (
                                        <HelpItem key={card.slug} card={card} />
                                    ))}
                                </div>
                            </div>
                        ) : null,
                    )}

                    <p className="card-note">
                        A listing is not an endorsement, and being listed does not mean a provider has room or that you qualify. The search words you
                        type stay in your browser and are not sent to this site.
                    </p>
                </div>
            </section>
        </PublicLayout>
    );
}
