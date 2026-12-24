import { describe, expect, it } from 'vitest';
import { bulkActions } from './collections';

describe('bulkActions', () => {
    it('offers an editor the actions that never make a record public', () => {
        expect(bulkActions(false).map((a) => a.action)).toEqual(['checked', 'complete', 'take', 'release']);
    });

    it('adds publishing, returning, hiding and assigning for a person who may publish', () => {
        const actions = bulkActions(true);

        expect(actions.map((a) => a.action)).toEqual(['checked', 'complete', 'take', 'release', 'publish', 'return', 'hide', 'assign']);
        expect(actions.find((a) => a.action === 'return')?.needsNote).toBe(true);
        expect(actions.find((a) => a.action === 'assign')?.needsPerson).toBe(true);
    });

    it('says in the label that Complete is not public', () => {
        expect(bulkActions(false).find((a) => a.action === 'complete')?.label).toContain('not public');
    });
});
