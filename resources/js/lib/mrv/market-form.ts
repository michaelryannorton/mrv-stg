/** The shapes and small rules of the market edit form (/manage/markets). The server checks and stores the answers. */

export type SeasonDay = {
    day: string;
    opens: string;
    closes: string;
};

export type Season = {
    kind: 'all_year' | 'yearly' | 'dated' | 'open';
    label: string;
    from: string;
    to: string;
    days: SeasonDay[];
};

export type MarketValues = {
    name: string;
    city: string;
    region: string;
    venue_name: string;
    address: string;
    latitude: string;
    longitude: string;
    description: string;
    why_visit: string;
    location_notes: string;
    parking_notes: string;
    schedule_text: string;
    check_note: string;
    website: string;
    phone: string;
    email: string;
    operator_name: string;
    internal_notes: string;
    products: string;
    links: Record<string, string>;
    programs: Record<string, string>;
    seasons: Season[];
    closed_dates: string[];
    needs_check: boolean;
    checked_on: string;
    is_hidden: boolean;
};

export interface MarketOptions {
    regions: string[];
    platforms: Record<string, string>;
    programs: Record<string, string>;
    programAnswers: Record<string, string>;
    kinds: Record<Season['kind'], string>;
    days: string[];
}

export const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

// February 29 is allowed; a season that ends in February usually means the 28th.
const MONTH_LENGTHS = [31, 29, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];

export const monthOf = (value: string): string => value.slice(0, 2);
export const dayOf = (value: string): string => (value.length === 5 ? String(Number(value.slice(3))) : '');

/** "MM-DD" from a chosen month and a typed day; without a day, the first or the last day of the month. */
export function monthDay(month: string, day: string, end: 'from' | 'to'): string {
    if (!month) return '';
    const last = Number(month) === 2 ? 28 : MONTH_LENGTHS[Number(month) - 1];
    const chosen = Number(day) || (end === 'from' ? 1 : last);

    return `${month}-${String(chosen).padStart(2, '0')}`;
}

export const newDay = (days: string[]): SeasonDay => ({ day: days[5] ?? days[0], opens: '', closes: '' });

export const newSeason = (days: string[]): Season => ({ kind: 'yearly', label: '', from: '', to: '', days: [newDay(days)] });

/** A season of another kind keeps its days; its dates are cleared, since they are written differently. */
export function withKind(season: Season, kind: Season['kind']): Season {
    return season.kind === kind ? season : { ...season, kind, from: '', to: '' };
}
