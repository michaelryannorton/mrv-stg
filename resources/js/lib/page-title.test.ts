import { describe, expect, it } from 'vitest';
import { pageTitle } from './page-title';

const BUILT_IN = 'Mojave River Valley';

describe('the browser title of a page', () => {
    it('is unchanged while the site has its built-in name', () => {
        expect(pageTitle('Data Explorer — Mojave River Valley', BUILT_IN, BUILT_IN)).toBe('Data Explorer — Mojave River Valley');
        expect(pageTitle('Mojave River Valley', BUILT_IN, BUILT_IN)).toBe('Mojave River Valley');
        expect(pageTitle('Users', BUILT_IN, BUILT_IN)).toBe('Users — Mojave River Valley');
    });

    it('takes the name saved in Site settings in place of the built-in one', () => {
        expect(pageTitle('Data Explorer — Mojave River Valley', 'Desert Hub', BUILT_IN)).toBe('Data Explorer — Desert Hub');
        expect(pageTitle('Mojave River Valley', 'Desert Hub', BUILT_IN)).toBe('Desert Hub');
        expect(pageTitle('Hiking', 'Desert Hub', BUILT_IN)).toBe('Hiking — Desert Hub');
        expect(pageTitle('Hiking — Desert Hub', 'Desert Hub', BUILT_IN)).toBe('Hiking — Desert Hub');
    });
});
