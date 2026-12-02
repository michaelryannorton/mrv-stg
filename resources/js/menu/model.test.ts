import { flatPages, isGroup, pageById, SITE_NAV } from '@/components/mrv/navigation';
import { describe, expect, it } from 'vitest';
import menuPages from '../../content/menu-pages.json';
import {
    add,
    builtInMenu,
    describe as describeItem,
    menuToNav,
    moveTo,
    newId,
    placeOf,
    remove,
    shift,
    unusedBuiltIn,
    update,
    type Menu,
    type ResolvedItem,
} from './model';

// The header menu an administrator or editor saves replaces the built-in header, so an unchanged menu must draw the same header.

const resolveAll = (menu: Menu): ResolvedItem[] =>
    menu.items.flatMap((item): ResolvedItem[] => {
        if (item.hidden) return [];
        if (item.kind === 'page') return [{ id: item.id, kind: 'page', page: item.page, label: item.label }];
        if (item.kind === 'group') {
            const children = item.children
                .filter((c) => !c.hidden)
                .flatMap((c) => (c.kind === 'page' ? [{ id: c.id, kind: 'page' as const, page: c.page, label: c.label }] : []));

            return children.length ? [{ id: item.id, kind: 'group', label: item.label, children }] : [];
        }
        return [];
    });

describe('the pages a menu may link to', () => {
    it('are the ready pages of the site navigation, as the server lists them', () => {
        const ready = flatPages(SITE_NAV)
            .filter((page) => page.ready)
            .map((page) => page.id)
            .sort();

        expect([...menuPages].sort()).toEqual(ready);
    });
});

describe('the built-in menu', () => {
    it('draws the header that is built into the code', () => {
        const header = menuToNav(resolveAll(builtInMenu()));
        const expected = SITE_NAV.filter((item) => isGroup(item) || !item.footerOnly).map((item) =>
            isGroup(item) ? { ...item, children: item.children.filter((c) => c.ready) } : item,
        );

        expect(header.map((item) => item.id)).toEqual(expected.map((item) => item.id));
        for (const [at, item] of header.entries()) {
            if (isGroup(item))
                expect(item.children.map((c) => [c.id, c.label, c.route])).toEqual(
                    (expected[at] as typeof item).children.map((c) => [c.id, c.label, c.route]),
                );
            else
                expect([item.id, item.label, item.route]).toEqual([
                    expected[at].id,
                    (expected[at] as typeof item).label,
                    (expected[at] as typeof item).route,
                ]);
        }
    });

    it('starts with the page production keeps out of the header hidden, and leaves out pages that are not ready', () => {
        const menu = builtInMenu();
        expect(menu.items.find((i) => i.id === 'data')?.hidden).toBe(true);
        const ids = JSON.stringify(menu);
        expect(ids).not.toContain('compare');
        expect(ids).not.toContain('trends');
    });

    it('offers no page twice: every ready page is in it', () => {
        expect(unusedBuiltIn(builtInMenu())).toEqual([]);
    });
});

describe('what the header draws from a saved menu', () => {
    it('relabels a page and shows a page the header built into the code hides', () => {
        const nav = menuToNav([
            { id: 'a', kind: 'page', page: 'geocaching', label: 'Treasure hunts' },
            { id: 'b', kind: 'page', page: 'data', label: 'Data' },
        ]);
        expect(nav).toHaveLength(2);
        expect(nav[0]).toMatchObject({ id: 'geocaching', label: 'Treasure hunts', route: 'activities.geocaching', ready: true });
        expect(nav[1]).toMatchObject({ route: 'data.index', footerOnly: false });
    });

    it("keeps the page's own id, so the header marks the current page however the item was added", () => {
        expect(menuToNav([{ id: 'overview-1', kind: 'page', page: 'overview', label: 'Overview' }])[0]).toMatchObject({ id: 'overview' });
    });

    it('draws a link by its literal address, and keeps the rule that hides Channels until one is public', () => {
        const nav = menuToNav([
            { id: 'l', kind: 'link', href: '/hiking', label: 'Hiking' },
            { id: 'c', kind: 'page', page: 'channels', label: 'Channels' },
        ]);
        expect(nav[0]).toMatchObject({ href: '/hiking', ready: true });
        expect(nav[1]).toMatchObject({ requires: 'public_channels' });
    });

    it('drops a page the code does not serve, and a group left empty', () => {
        expect(menuToNav([{ id: 'x', kind: 'page', page: 'nope', label: 'X' }])).toEqual([]);
        expect(menuToNav([{ id: 'g', kind: 'group', label: 'G', children: [{ id: 'x', kind: 'page', page: 'nope', label: 'X' }] }])).toEqual([]);
        expect(pageById(SITE_NAV, 'nope')).toBeUndefined();
    });
});

describe('editing', () => {
    const menu = builtInMenu();

    it('moves an item up and down in its list and stops at the ends', () => {
        const down = shift(menu, 'home', 1);
        expect(down.items[0].id).toBe('geography');
        expect(down.items[1].id).toBe('home');
        expect(shift(menu, 'home', -1)).toBe(menu);
        expect(menu.items[0].id).toBe('home');
    });

    it('moves an item into a group and out again, and never a group into a group', () => {
        const inGroup = moveTo(menu, 'home', 'attractions');
        expect(placeOf(inGroup, 'home')).toBe('attractions');
        expect(inGroup.items.some((i) => i.id === 'home')).toBe(false);
        expect(placeOf(moveTo(inGroup, 'home', null), 'home')).toBeNull();
        expect(moveTo(menu, 'attractions', 'geography')).toBe(menu);
    });

    it('removes, relabels, hides and adds', () => {
        expect(
            remove(menu, 'art')
                .items.flatMap((i) => (i.kind === 'group' ? i.children : [i]))
                .some((i) => i.id === 'art'),
        ).toBe(false);
        expect(update(menu, 'home', { label: 'Start', hidden: true }).items[0]).toMatchObject({ label: 'Start', hidden: true });
        const added = add(menu, { id: newId(menu, 'link'), kind: 'link', url: '/hiking', label: 'Hiking', hidden: false });
        expect(added.items.at(-1)).toMatchObject({ id: 'link-1', url: '/hiking' });
        expect(newId(added, 'link')).toBe('link-2');
        expect(unusedBuiltIn(remove(menu, 'art')).map((p) => p.id)).toEqual(['art']);
    });

    it('describes an item for a screen reader', () => {
        expect(describeItem({ id: 'a', kind: 'page', page: 'route66', label: 'x', hidden: false }, () => undefined)).toBe('Page: Route 66');
        expect(describeItem({ id: 'a', kind: 'made', page: 3, label: 'x', hidden: false }, () => 'Hiking')).toBe('Page you made: Hiking');
        expect(describeItem({ id: 'a', kind: 'link', url: '/x', label: 'x', hidden: false }, () => undefined)).toBe('Link: /x');
    });
});
