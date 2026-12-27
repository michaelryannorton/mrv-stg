import { insertAt } from '@/lib/insert-at';
import { describe, expect, it } from 'vitest';
import { tidyNames } from './email-names';

describe('tidyNames', () => {
    it('takes the backslashes out of a {name} and leaves the others', () => {
        expect(tidyNames('See {report\\_list} and \\{group}, not a\\_b.')).toBe('See {report_list} and {group}, not a\\_b.');
    });
    it('leaves a link to a {name} as it is', () => {
        expect(tidyNames('[Stop it]({summary_link})')).toBe('[Stop it]({summary_link})');
    });
});

describe('insertAt', () => {
    it('puts a piece where the cursor is, over what is selected', () => {
        expect(insertAt('New: event', '{title}', 5, 10)).toEqual({ text: 'New: {title}', cursor: 12 });
    });
});
