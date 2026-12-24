import { describe, expect, it } from 'vitest';
import { bulkActions, choicesQuery } from './collections';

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

describe('choicesQuery', () => {
    const choices = { status: 'all', q: '', town: 'Barstow', type: '', attention: 'no_source', state: '' };

    it('leaves out what is not chosen and the list usual choice', () => {
        expect(choicesQuery(choices)).toEqual({ town: 'Barstow', attention: 'no_source' });
        expect(choicesQuery({ ...choices, status: 'hidden' })).toEqual({ status: 'hidden', town: 'Barstow', attention: 'no_source' });
    });

    it('adds the page only after the first', () => {
        expect(choicesQuery(choices, 1)).not.toHaveProperty('page');
        expect(choicesQuery(choices, 3)).toMatchObject({ page: '3' });
    });
});
