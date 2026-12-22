import PictureSlot from '@/components/recreation/picture';
import { ACTIVITIES, ACTIVITIES_PAGE, ACTIVITY_PAUSED, type Activity } from '@/content/recreation';
import { ACTIVITY_VIEWS, searchForView, viewFromSearch, type ActivityView } from '@/lib/activities';
import { replaceSearch } from '@/lib/mrv/address';
import { classes } from '@/lib/mrv/classes';
import { Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';

// The activities as cards or a table, with the switch between them. The entries are in content/recreation.ts.

function CardBody({ activity }: { activity: Activity }) {
    const facts = [
        ['Cost', activity.cost],
        ['Best', activity.season],
        ['Where', activity.where],
    ].filter(([, value]) => value);

    return (
        <>
            <PictureSlot picture={activity.picture} shape="photo" />
            <div className="activity-eyebrow">{activity.type}</div>
            <h3>{activity.title}</h3>
            <p>{activity.summary}</p>
            {facts.length > 0 ? (
                <dl className="activity-facts">
                    {facts.map(([label, value]) => (
                        <div key={label}>
                            <dt>{label}</dt>
                            <dd>{value}</dd>
                        </div>
                    ))}
                </dl>
            ) : null}
            {activity.links?.length ? (
                <ul className="activity-links">
                    {activity.links.map((link) => (
                        <li key={link.href}>
                            <a href={link.href} rel="noopener noreferrer">
                                {link.label}
                            </a>
                        </li>
                    ))}
                </ul>
            ) : null}
            {activity.paused ? (
                <span className="activity-soon-badge">{ACTIVITY_PAUSED}</span>
            ) : activity.route ? null : (
                <span className="activity-soon-badge">{ACTIVITIES_PAGE.soon}</span>
            )}
        </>
    );
}

function Cards() {
    return (
        <div className="activity-grid grid">
            {ACTIVITIES.map((activity) =>
                activity.route ? (
                    <Link key={activity.id} href={route(activity.route, activity.query)} className="card activity-card">
                        <CardBody activity={activity} />
                    </Link>
                ) : (
                    <div key={activity.id} className={classes('card activity-card', !activity.paused && 'soon')}>
                        <CardBody activity={activity} />
                    </div>
                ),
            )}
        </div>
    );
}

function Table() {
    return (
        <div className="activity-table-wrap">
            <table className="data-table">
                <thead>
                    <tr>
                        <th>Activity</th>
                        <th>Type</th>
                        <th>Where</th>
                        <th>Cost</th>
                        <th>Best season</th>
                    </tr>
                </thead>
                <tbody>
                    {ACTIVITIES.map((activity) => (
                        <tr key={activity.id} className={classes(!activity.route && !activity.paused && 'activity-row-soon')}>
                            <td>
                                {activity.route ? (
                                    <Link href={route(activity.route, activity.query)}>{activity.title}</Link>
                                ) : activity.paused ? (
                                    <>
                                        {activity.title} <span className="activity-soon-badge">{ACTIVITY_PAUSED}</span>
                                    </>
                                ) : (
                                    <>
                                        {activity.title} <span className="activity-soon-badge">{ACTIVITIES_PAGE.soon}</span>
                                    </>
                                )}
                            </td>
                            <td>{activity.type}</td>
                            <td>{activity.where ?? '—'}</td>
                            <td>{activity.cost ?? '—'}</td>
                            <td>{activity.season ?? '—'}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

/** `keepInAddress` is off in the page editor, whose own address must not change. */
export default function ActivityList({ keepInAddress = true }: { keepInAddress?: boolean }) {
    const [view, setView] = useState<ActivityView>(() =>
        viewFromSearch(typeof window === 'undefined' || !keepInAddress ? '' : window.location.search),
    );

    // The address follows the choice, so the table view can be bookmarked.
    useEffect(() => {
        if (keepInAddress) replaceSearch(searchForView(view));
    }, [view, keepInAddress]);

    return (
        <>
            <div className="control-row">
                <span className="control-row-label">View:</span>
                <div className="map-controls">
                    {ACTIVITY_VIEWS.map((option) => (
                        <button
                            key={option.value}
                            type="button"
                            aria-pressed={view === option.value}
                            className={classes('btn-toggle', view === option.value && 'active')}
                            onClick={() => setView(option.value)}
                        >
                            {option.label}
                        </button>
                    ))}
                </div>
            </div>

            {view === 'cards' ? <Cards /> : <Table />}
        </>
    );
}
