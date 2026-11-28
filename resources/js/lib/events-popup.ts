/** The popup of a place on the events map. Leaflet takes a string of HTML, so every value from data is escaped. */
import { formatMiles, formatWhen } from '@/lib/event-formatting';
import { groupSeries, miles, type MapPlace, type Point } from '@/lib/events-browse';
import { escapeHtml, safeHttpUrl } from '@/lib/mrv/html';

const IN_POPUP = 8;

export function popupHtml(place: MapPlace, origin: Point | null): string {
    const series = groupSeries(place.events);
    const items = series.slice(0, IN_POPUP).map(({ event, others }) => {
        const url = safeHttpUrl(event.link?.url);
        const title = url
            ? `<a href="${escapeHtml(url)}" target="_blank" rel="noopener noreferrer">${escapeHtml(event.title)}</a>`
            : escapeHtml(event.title);
        const more = others.length ? `, and ${others.length} more ${others.length === 1 ? 'date' : 'dates'}` : '';

        return `<li>${title}<br><span>${escapeHtml(formatWhen(event))}${more}</span></li>`;
    });
    const rest = series.length - items.length;
    const where = [place.city, origin ? formatMiles(miles(origin, place.point)) : null].filter(Boolean).join(' · ');

    return (
        `<div class="event-popup"><strong>${escapeHtml(place.name)}</strong>` +
        (where ? `<br>${escapeHtml(where)}` : '') +
        `<ul>${items.join('')}</ul>` +
        (rest > 0 ? `<p>${rest} more here. The table view lists them.</p>` : '') +
        '</div>'
    );
}
