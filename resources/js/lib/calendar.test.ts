import { describe, expect, it } from 'vitest';
import { formatWeekRangeLabel } from './calendar';

describe('formatWeekRangeLabel', () => {
    it('names the month once within one month', () => {
        expect(formatWeekRangeLabel('2026-11-23', '2026-11-29')).toBe('Nov 23 – 29, 2026');
    });

    it('names both months across months and years', () => {
        expect(formatWeekRangeLabel('2026-11-30', '2026-12-06')).toBe('Nov 30 – Dec 6, 2026');
        expect(formatWeekRangeLabel('2026-12-28', '2027-01-03')).toBe('Dec 28 – Jan 3, 2027');
    });
});
