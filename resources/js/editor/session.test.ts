import { describe, expect, it } from 'vitest';
import { fingerprint } from './session';

describe('telling whether the page changed', () => {
    const data = (props: Record<string, unknown>) => ({ root: { props: { title: 'T', description: '' } }, content: [{ type: 'Note', props }] });

    it('does not count the order of settings as a change', () => {
        expect(fingerprint(data({ id: 'a', text: 'x' }))).toBe(fingerprint(data({ text: 'x', id: 'a' })));
    });

    it('counts a changed word, title or order of blocks', () => {
        const base = fingerprint(data({ id: 'a', text: 'x' }));
        expect(fingerprint(data({ id: 'a', text: 'y' }))).not.toBe(base);
        expect(fingerprint({ ...data({ id: 'a', text: 'x' }), root: { props: { title: 'U', description: '' } } })).not.toBe(base);
        const two = [
            { type: 'Note', props: { id: 'a' } },
            { type: 'Note', props: { id: 'b' } },
        ];
        expect(fingerprint({ content: two })).not.toBe(fingerprint({ content: [...two].reverse() }));
    });
});
