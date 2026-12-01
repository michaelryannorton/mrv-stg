import { ACTIVITIES_PAGE, DRAFT_NOTE, GEOCACHING_PAGE } from '@/content/recreation';
import { describe, expect, it } from 'vitest';
import activities from '../../content/pages/activities.json';
import geocaching from '../../content/pages/geocaching.json';

// Until a page is published in the editor, visitors see the words in content/recreation.ts, and the editor starts from
// resources/content/pages/. This fails if the words in the code change and the starting copy does not.

const strings = (value: unknown): string[] => {
    if (typeof value === 'string') return [value];
    if (value && typeof value === 'object') return Object.values(value).flatMap(strings);
    return [];
};

const missing = (words: unknown, copy: unknown) => {
    const have = strings(copy).join('\n');
    return strings(words).filter((text) => !have.includes(text));
};

describe('the starting copies of the editable pages', () => {
    it('hold the words of the Geocaching page', () => {
        expect(missing([GEOCACHING_PAGE, DRAFT_NOTE], geocaching)).toEqual([]);
    });

    it('hold the words of the Activities page', () => {
        // "Coming soon" belongs to the activity list, which reads it from the code.
        const { soon, ...words } = ACTIVITIES_PAGE;
        expect(soon).toBeTruthy();
        expect(missing([words, DRAFT_NOTE], activities)).toEqual([]);
    });
});
