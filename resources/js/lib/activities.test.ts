import { ACTIVITIES } from '@/content/recreation';
import { describe, expect, it } from 'vitest';
import { searchForView, viewFromSearch } from './activities';

describe('the activities page', () => {
    it('keeps the table view in the address and treats anything else as cards', () => {
        expect(viewFromSearch('')).toBe('cards');
        expect(viewFromSearch('?view=table')).toBe('table');
        expect(viewFromSearch('?view=map')).toBe('cards');
        expect(searchForView('table')).toBe('?view=table');
        expect(searchForView('cards')).toBe('');
    });

    it('lists geocaching first, with its page, and each activity once', () => {
        expect(ACTIVITIES[0]).toMatchObject({ id: 'geocaching', route: 'activities.geocaching' });
        expect(new Set(ACTIVITIES.map((a) => a.id)).size).toBe(ACTIVITIES.length);
    });
});
