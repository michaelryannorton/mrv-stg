// What the Holiday Light Tour signup form holds. The choices come from the server (App\Support\HolidayForm).

export interface HolidayOptions {
    kinds: Record<string, string>;
    towns: string[];
    states: Record<string, string>;
    features: string[];
    walkUp: Record<string, string>;
    eventTypes: string[];
    settings: string[];
    changes: Record<string, string>;
}

export const EMPTY_VALUES = {
    title: '',
    address: '',
    town: '',
    town_other: '',
    state: 'CA',
    first_date: '',
    last_date: '',
    hours: '',
    about: '',
    photo_url: '',
    notes: '',
    features: [] as string[],
    features_other: '',
    radio: '',
    walk_up: '',
    event_type: '',
    event_type_other: '',
    organizer: '',
    venue: '',
    cost: '',
    ticket_url: '',
    links: '',
    setting: '',
    ages: '',
    change_action: '',
    message: '',
    wants_reply: false,
};

export type HolidayValues = typeof EMPTY_VALUES;

/** What was stored (missing or empty answers may be null) as the values the fields expect. */
export const toValues = (data: Record<string, unknown>): HolidayValues => {
    const values = { ...EMPTY_VALUES } as Record<string, unknown>;
    for (const key of Object.keys(values)) {
        if (data[key] !== undefined && data[key] !== null) values[key] = data[key];
    }
    values.wants_reply = Boolean(data.wants_reply);

    return values as HolidayValues;
};
