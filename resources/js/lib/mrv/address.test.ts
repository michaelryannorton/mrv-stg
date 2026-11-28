import { readdirSync, readFileSync } from 'node:fs';
import path from 'node:path';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { replaceSearch } from './address';

const replace = vi.hoisted(() => vi.fn());
vi.mock('@inertiajs/react', () => ({ router: { replace } }));

describe('replaceSearch', () => {
    const location = { pathname: '/air-quality', search: '', hash: '' };

    beforeEach(() => {
        vi.useFakeTimers();
        Object.assign(location, { pathname: '/air-quality', search: '', hash: '' });
        vi.stubGlobal('window', { location });
        replace.mockClear();
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.unstubAllGlobals();
    });

    it('tells Inertia the new address, one tick later', () => {
        location.hash = '#uv';
        replaceSearch('city=Hesperia');
        expect(replace).not.toHaveBeenCalled();

        vi.runAllTimers();
        expect(replace).toHaveBeenCalledWith({ url: '/air-quality?city=Hesperia#uv', preserveState: true, preserveScroll: true });
    });

    it('does nothing when cancelled, when nothing changes, or when the page is another by then', () => {
        replaceSearch('?city=Hesperia')();
        location.search = '?city=Adelanto';
        replaceSearch('?city=Adelanto');
        vi.runAllTimers();

        replaceSearch('?city=Barstow');
        location.pathname = '/climate-projections';
        vi.runAllTimers();

        expect(replace).not.toHaveBeenCalled();
    });

    it('is the only way a page changes the address: history.replaceState alone is undone by the next scroll', () => {
        const root = path.resolve(__dirname, '../..');
        const offenders = readdirSync(root, { recursive: true, encoding: 'utf8' })
            .filter((file) => /\.(ts|tsx)$/.test(file) && !/\.test\./.test(file))
            .filter((file) => /history\.(replaceState|pushState)\s*\(/.test(readFileSync(path.join(root, file), 'utf8')));

        expect(offenders).toEqual([]);
    });
});
