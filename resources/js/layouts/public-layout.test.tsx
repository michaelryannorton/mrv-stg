import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it, vi } from 'vitest';
import PublicLayout from './public-layout';

const props: Record<string, unknown> = {};

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, className, children }: { href: string; className?: string; children: unknown }) =>
        createElement('a', { href, className }, children as never),
    usePage: () => ({ props }),
}));

(globalThis as unknown as { route: (name: string) => string }).route = (name) => `/${name}`;

const html = (user: object | null, limited: boolean) => {
    Object.assign(props, { auth: { user, limited }, public_channels: true, public_groups: true, site_menu: null, site_footer: null });

    return renderToStaticMarkup(createElement(PublicLayout, {}, 'page'));
};

describe('the public header and footer', () => {
    it('link a visitor to Groups and the rest of the site', () => {
        const out = html(null, false);

        expect(out).toContain('href="/groups.index"');
        expect(out).toContain('href="/events.index"');
        expect(out).toContain('href="/login"');
    });

    it('show an account limited to Groups no link it cannot follow', () => {
        const out = html({ id: 1 }, true);

        expect(out).toContain('href="/groups.index"');
        expect(out).toContain('href="/settings/profile"');
        expect(out).not.toContain('href="/events.index"');
        expect(out).not.toContain('href="/manual"');
        expect(out).not.toContain('href="/dashboard"');
    });
});
