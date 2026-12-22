import { describe, expect, it } from 'vitest';
import { CHECKLISTS, progress, readTicks, storageKey, toggled } from './lead-a-group';

const store = (value: string | null) => ({ getItem: () => value });

describe('lead a group checklists', () => {
    it('has unique item ids inside each checklist', () => {
        for (const list of Object.values(CHECKLISTS)) {
            const ids = list.groups.flatMap((g) => g.items.map((i) => i.id));
            expect(new Set(ids).size).toBe(ids.length);
            expect(ids.length).toBeGreaterThan(5);
        }
    });

    it('stores each checklist under its own key', () => {
        expect(storageKey('readiness')).not.toBe(storageKey('first-gathering'));
    });

    it('reads only known ids and treats anything unreadable as nothing ticked', () => {
        expect(readTicks('readiness', store('["idea-sentence","nope",3]'))).toEqual(['idea-sentence']);
        expect(readTicks('readiness', store('not json'))).toEqual([]);
        expect(readTicks('readiness', store('{"a":1}'))).toEqual([]);
        expect(readTicks('readiness', store(null))).toEqual([]);
        expect(readTicks('readiness', null)).toEqual([]);
    });

    it('switches an item on and off without duplicates', () => {
        expect(toggled([], 'a')).toEqual(['a']);
        expect(toggled(['a', 'b'], 'a')).toEqual(['b']);
    });

    it('counts ticked items against the total', () => {
        expect(progress('readiness', [])).toEqual({ done: 0, total: 9 });
        expect(progress('readiness', ['idea-sentence', 'people-ask', 'unknown'])).toEqual({ done: 2, total: 9 });
    });
});
