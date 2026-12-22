import { describe, expect, it } from 'vitest';
import { ACTIVITIES, ACTIVITY_PAUSED } from './recreation';

describe('the activity entries', () => {
    it('list DV8 Artwalk as paused, with its Instagram address and no page of its own', () => {
        const walk = ACTIVITIES.find((activity) => activity.id === 'dv8-artwalk');

        expect(walk?.paused).toBe(true);
        expect(walk?.route).toBeUndefined();
        expect(walk?.links?.map((link) => link.href)).toEqual(['https://www.instagram.com/dv8artwalk/']);
        expect(ACTIVITY_PAUSED).toBeTruthy();
    });

    it('send people only to web addresses outside the site that start with https', () => {
        for (const activity of ACTIVITIES) {
            for (const link of activity.links ?? []) {
                expect(link.href.startsWith('https://')).toBe(true);
            }
        }
    });
});
