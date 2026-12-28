import { describe, expect, it } from 'vitest';
import { findNearestCity, haversineMiles } from './nearest';

describe('the nearest town', () => {
    it('measures miles between two points', () => {
        expect(haversineMiles(34.5, -117.3, 34.5, -117.3)).toBe(0);
        expect(haversineMiles(34.5, -117.3, 35.5, -117.3)).toBeCloseTo(69.0941, 3);
    });

    it('finds the nearest city and skips a city without coordinates', () => {
        const cities: Record<string, { lat: number | null; lon: number | null }> = {
            A: { lat: 34, lon: -117 },
            B: { lat: 35, lon: -117 },
            C: { lat: null, lon: null },
        };
        const get = (n: string) => cities[n];
        expect(findNearestCity(34.9, -117, ['A', 'B', 'C'], get)?.name).toBe('B');
        expect(findNearestCity(34.1, -117, ['A', 'B', 'C'], get)?.name).toBe('A');
        expect(findNearestCity(34, -117, ['C'], get)).toBeNull();
        expect(findNearestCity(34, -117, [], get)).toBeNull();
        // two cities the same distance away: the first one listed wins
        const twins = { X: { lat: 34, lon: -117 }, Y: { lat: 34, lon: -117 } } as Record<string, { lat: number; lon: number }>;
        expect(findNearestCity(35, -117, ['X', 'Y'], (n) => twins[n])?.name).toBe('X');
    });
});
