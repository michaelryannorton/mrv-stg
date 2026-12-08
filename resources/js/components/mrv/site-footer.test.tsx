import { builtInFooter, type ResolvedFooter } from '@/menu/model';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it, vi } from 'vitest';
import footerNetworks from '../../../content/footer-social.json';
import SiteFooter from './site-footer';
import { SOCIAL_LINKS } from './social-links';

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, className, children }: { href: string; className?: string; children: unknown }) =>
        createElement('a', { href, className }, children as never),
    usePage: () => ({ props: { public_channels: true, auth: { user: null } } }),
}));

// Set now, not in beforeAll: the footers below are drawn while the tests are being collected.
(globalThis as unknown as { route: (name: string) => string }).route = (name) => `/${name}`;

const html = (footer: ResolvedFooter | null) => renderToStaticMarkup(createElement(SiteFooter, { footer }));

describe('the footer networks', () => {
    it('are the icons the footer has, in the same order as the list the server checks addresses against', () => {
        expect(SOCIAL_LINKS.map((link) => link.name)).toEqual(footerNetworks);
        expect(builtInFooter(footerNetworks).social.map((s) => s.name)).toEqual(footerNetworks);
    });
});

describe('the footer built into the code', () => {
    const built = html(null);

    it('has the tagline, nine icons, the link list and the Subscribe area', () => {
        expect(built).toContain('Celebrating the beauty, history, and people of the Mojave High Desert region.');
        expect(built.match(/class="social-icon"/g)).toHaveLength(9);
        expect(built).toContain('<h4>Explore</h4>');
        expect(built).toContain('<h4>Subscribe</h4>');
        expect(built).toContain('mojaverivervalley.us16.list-manage.com');
        expect(built).toContain('Weather data from Open-Meteo and the National Weather Service.');
    });
});

describe('a saved footer', () => {
    const saved: ResolvedFooter = {
        tagline: 'Our valley.',
        social: [{ name: 'YouTube', url: 'https://example.org/yt' }],
        explore: {
            heading: 'Go to',
            items: [
                { id: 'a', kind: 'page', page: 'overview', label: 'The overview' },
                { id: 'b', kind: 'link', href: '/hiking', label: 'Hiking' },
            ],
        },
        subscribe: { show: false, heading: 'Subscribe', text: '' },
    };
    const out = html(saved);

    it('draws its own words, the icons that have an address (linking there), and its own links', () => {
        expect(out).toContain('Our valley.');
        expect(out).not.toContain('Celebrating the beauty');
        expect(out.match(/class="social-icon"/g)).toHaveLength(1);
        expect(out).toContain('href="https://example.org/yt"');
        expect(out).toContain('<h4>Go to</h4>');
        expect(out).toContain('>The overview<');
        expect(out).toContain('href="/hiking"');
        expect(out).not.toContain('>Data Explorer<');
    });

    it('leaves out the Subscribe area when it is turned off, but not the data attribution', () => {
        expect(out).not.toContain('<h4>Subscribe</h4>');
        expect(out).not.toContain('list-manage.com');
        expect(out).toContain('Weather data from Open-Meteo and the National Weather Service.');
    });

    it('leaves out the icons row when no icon has an address, and the tagline when it is empty', () => {
        const bare = html({ ...saved, tagline: '', social: [] });
        expect(bare).not.toContain('social-icons');
        expect(bare).not.toContain('card-note');
    });
});
