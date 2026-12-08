import { describe, expect, it } from 'vitest';
import { fingerprint, statusLine } from './session';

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

describe('the status line', () => {
    const note = { text: 'Draft saved.', about: 'a' };

    it('shows a report while the page is as it was reported', () => {
        expect(statusLine(note, 'a', 'a', 'Published today')).toBe('Draft saved.');
        // A refused save leaves changes unsaved and must still be read.
        expect(statusLine({ text: 'Give the page a title.', about: 'b' }, 'b', 'a', '')).toBe('Give the page a title.');
    });

    it('drops the report at the next change', () => {
        expect(statusLine(note, 'b', 'a', 'Published today')).toBe('Changes not saved');
        expect(statusLine(note, 'b', 'b', 'Published today')).toBe('Published today');
        expect(statusLine(null, 'a', 'a', 'Published today')).toBe('Published today');
    });
});
