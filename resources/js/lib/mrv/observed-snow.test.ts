import { beforeEach, describe, expect, it } from 'vitest';
import { readGolden } from './golden';
import { loadObservedSnow, observedSnowCards, resetObservedSnow, snowSeasonsChart, type ObservedSnow } from './observed-snow';

const snow = readGolden<{ snow: ObservedSnow }>('phase6-inputs.json.gz').snow;

describe('measured snow at Big Bear Lake', () => {
    beforeEach(resetObservedSnow);

    it('draws one bar per winter, lighter for an incomplete record', () => {
        const colors = snowSeasonsChart(snow).data.datasets[0].backgroundColor as string[];
        expect(colors).toHaveLength(snow.seasons.length);
        expect(colors.at(-1)).toBe('#2A6FB066');
        expect(colors[0]).toBe('#2A6FB0');
    });

    it('names the snowiest of the complete winters', () => {
        const complete = snow.seasons.filter((s) => s.complete);
        const most = Math.max(...complete.map((s) => s.snowfall_in));
        const [snowiest, average] = observedSnowCards(snow);
        expect(snowiest.value).toBe(`${most.toFixed(0)} in`);
        expect(average.sub).toContain(`${complete.length} winters`);
    });

    it('is fetched once, and again after a failure', async () => {
        let calls = 0;
        const answer = (ok: boolean) => async () => {
            calls++;
            return { ok, status: ok ? 200 : 503, json: async () => snow };
        };
        await expect(loadObservedSnow(answer(false))).rejects.toThrow('503');
        await loadObservedSnow(answer(true));
        await loadObservedSnow(answer(true));
        expect(calls).toBe(2);
    });
});
