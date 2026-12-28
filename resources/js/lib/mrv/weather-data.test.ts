/* eslint-disable @typescript-eslint/no-explicit-any -- the golden files are untyped JSON made by the legacy code */
import { describe, expect, it } from 'vitest';
import { runScenarios } from './__golden__/scenarios.mjs';
import { asJson, readGolden } from './golden';
import { CACHE_KEY, createWeatherData } from './weather-data';

/**
 * The port against the legacy public_html/js/data.js: the same scenarios (fresh load, cached, expired, network down,
 * bad response, refused cache write, on-demand fetches...) were run through the legacy code to make the golden file;
 * the port must request the same addresses, write the same cache string, warn the same way and return the same data.
 * The two intended differences are taken out before comparing: `temps=corrected` on the daily weather, and the newer cache key.
 */
const OLD_KEY = 'mrv_weather_cache_v4';
const asked: string[] = [];
const legacyAddress = (url: string) => {
    asked.push(url);
    return url.replace('&temps=corrected', '');
};
const legacyKey = (key: string) => (key === CACHE_KEY ? OLD_KEY : key);
const legacyStorage = (storage: () => Storage) => () => {
    const inner = storage();
    return {
        getItem: (key: string) => inner.getItem(legacyKey(key)),
        setItem: (key: string, value: string) => inner.setItem(legacyKey(key), value),
    };
};

const inputs = readGolden('data-inputs.json.gz');
const golden = readGolden<Record<string, unknown>>('data-golden.json.gz');

describe('weather data layer (port of data.js)', async () => {
    const actual = asJson(
        await runScenarios(
            (env: any) =>
                createWeatherData({
                    fetch: (url: any, init: any) => env.fetch(legacyAddress(url), init),
                    storage: legacyStorage(env.storage),
                    now: env.now,
                    warn: env.warn,
                    apiBase: 'https://data.mojaverivervalley.org/v1',
                }),
            inputs,
        ),
    );

    it('covers every scenario in the golden file', () => {
        expect(Object.keys(actual)).toEqual(Object.keys(golden));
        expect(Object.keys(golden).length).toBeGreaterThanOrEqual(14);
    });

    for (const name of Object.keys(golden)) {
        it(`scenario "${name}" matches the legacy code`, () => {
            expect(actual[name]).toEqual(golden[name]);
        });
    }

    it('asks for corrected temperatures wherever it asks for daily weather, and nowhere else', () => {
        expect(asked.some((url) => url.includes('table=weather_daily'))).toBe(true);
        for (const url of asked) expect(url.includes('temps=corrected')).toBe(url.includes('table=weather_daily'));
        expect(CACHE_KEY).not.toBe(OLD_KEY);
    });

    it('writes the cache under one key in the legacy compact form', () => {
        const fresh = (actual as any).fresh;
        expect(fresh.writes).toHaveLength(1);
        expect(fresh.writes[0][0]).toBe(OLD_KEY);
        const compact = JSON.parse(fresh.writes[0][1]);
        expect(Object.keys(compact)).toEqual(['fetchedAt', 'weatherCodes', 'cities']);
        expect(Array.isArray(compact.cities['Victorville'].rows[0])).toBe(true);
        expect(compact.cities['Victorville'].rows[0]).toHaveLength(8);
    });

    it('keeps the legacy quota-failure behavior: a refused cache write only warns', () => {
        const refused = (actual as any).cacheWriteRefused;
        expect(refused.result.ok).toBe(true);
        expect(refused.warnings).toHaveLength(1);
        expect(refused.warnings[0]).toContain('cache write failed');
    });
});
