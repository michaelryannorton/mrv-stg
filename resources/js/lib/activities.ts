// The Activities page's two views, and keeping the chosen one in the address (?view=table).

export type ActivityView = 'cards' | 'table';

export const ACTIVITY_VIEWS: { value: ActivityView; label: string }[] = [
    { value: 'cards', label: 'Cards' },
    { value: 'table', label: 'Table' },
];

/** Cards unless the address asks for the table. */
export const viewFromSearch = (search: string): ActivityView => (new URLSearchParams(search).get('view') === 'table' ? 'table' : 'cards');

export const searchForView = (view: ActivityView): string => (view === 'table' ? '?view=table' : '');
