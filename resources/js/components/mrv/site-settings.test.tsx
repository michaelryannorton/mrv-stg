import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import SiteFooter from './site-footer';
import SiteHeader from './site-header';
import SiteNotice from './site-notice';
import { Wordmark } from './wordmark';

let siteSettings: unknown = undefined;

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, className, children }: { href: string; className?: string; children: unknown }) =>
        createElement('a', { href, className }, children as never),
    usePage: () => ({ props: { public_channels: true, auth: { user: null }, site_settings: siteSettings } }),
}));

(globalThis as unknown as { route: (name: string) => string }).route = (name) => `/${name}`;

beforeEach(() => {
    siteSettings = undefined;
});

const notice = (over: Record<string, unknown> = {}) => ({
    tone: 'info',
    text: 'Smoke today.',
    link: { label: 'Air quality', url: '/air-quality' },
    dismissible: true,
    key: 'abc',
    ...over,
});

describe('the name in the header and footer', () => {
    it('draws the last word in the accent color', () => {
        expect(renderToStaticMarkup(createElement(Wordmark, { name: 'Mojave River Valley' }))).toBe(
            '<span>Mojave River <span class="wordmark-accent">Valley</span></span>',
        );
        expect(renderToStaticMarkup(createElement(Wordmark, { name: 'Desert' }))).toBe('<span>Desert</span>');
    });

    it('uses the name saved in Site settings in the header, the footer and the copyright line', () => {
        siteSettings = { name: 'Desert Hub Online', notice: null };
        const header = renderToStaticMarkup(createElement(SiteHeader));
        const footer = renderToStaticMarkup(createElement(SiteFooter));

        expect(header).toContain('Desert Hub <span class="wordmark-accent">Online</span>');
        expect(footer).toContain('Desert Hub <span class="wordmark-accent">Online</span>');
        expect(footer).toMatch(/© \d{4} Desert Hub Online\. Weather data from Open-Meteo and the National Weather Service\./);
    });

    it('keeps the built-in name when no settings arrive', () => {
        expect(renderToStaticMarkup(createElement(SiteHeader))).toContain('Mojave River <span class="wordmark-accent">Valley</span>');
    });
});

describe('the notice banner', () => {
    it('is not drawn when there is none', () => {
        siteSettings = { name: 'X', notice: null };
        expect(renderToStaticMarkup(createElement(SiteNotice))).toBe('');
    });

    it('has the text, a link, and a dismiss button named for what it does', () => {
        siteSettings = { name: 'X', notice: notice() };
        const html = renderToStaticMarkup(createElement(SiteNotice));

        expect(html).toContain('role="region"');
        expect(html).toContain('aria-label="Site notice"');
        expect(html).toContain('site-notice-info');
        expect(html).toContain('Smoke today.');
        expect(html).toContain('<a href="/air-quality">Air quality</a>');
        expect(html).toContain('aria-label="Dismiss this notice"');
    });

    it('has no dismiss button when it cannot be dismissed, no link when there is none, and the warning look', () => {
        siteSettings = { name: 'X', notice: notice({ dismissible: false, link: null, tone: 'warning' }) };
        const html = renderToStaticMarkup(createElement(SiteNotice));

        expect(html).not.toContain('Dismiss');
        expect(html).not.toContain('<a ');
        expect(html).toContain('site-notice-warning');
    });

    it('writes the text as text, never as markup', () => {
        siteSettings = { name: 'X', notice: notice({ text: '<script>alert(1)</script>' }) };

        expect(renderToStaticMarkup(createElement(SiteNotice))).toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
    });
});
