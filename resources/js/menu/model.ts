// The header menu as the editor holds it and as the public header receives it. The server checks and cleans what is
// saved (app/Support/Content/MenuData.php); these are the same shapes and the pure steps between them.

import { flatPages, isGroup, pageById, SITE_NAV, type NavItem, type NavPage } from '@/components/mrv/navigation';

/** What an administrator or editor edits and the server stores. */
export type MenuItem =
    | { id: string; kind: 'page'; page: string; label: string; hidden: boolean }
    | { id: string; kind: 'made'; page: number; label: string; hidden: boolean }
    | { id: string; kind: 'link'; url: string; label: string; hidden: boolean }
    | { id: string; kind: 'group'; label: string; hidden: boolean; children: LeafItem[] };

export type LeafItem = Exclude<MenuItem, { kind: 'group' }>;

export interface Menu {
    items: MenuItem[];
}

/** What the server gives every public page once a menu is saved: hidden, unpublished and empty entries already left out. */
export type ResolvedItem =
    | { id: string; kind: 'page'; page: string; label: string }
    | { id: string; kind: 'link'; href: string; label: string }
    | { id: string; kind: 'group'; label: string; children: ResolvedItem[] };

/** The header built into the code, as a menu to edit. A page production keeps out of the header (Data Explorer) starts hidden. */
export function builtInMenu(nav: NavItem[] = SITE_NAV): Menu {
    const leaf = (page: NavPage): LeafItem => ({ id: page.id, kind: 'page', page: page.id, label: page.label, hidden: !!page.footerOnly });

    return {
        items: nav
            .map((item): MenuItem | null =>
                isGroup(item)
                    ? { id: item.id, kind: 'group', label: item.label, hidden: false, children: item.children.filter((p) => p.ready).map(leaf) }
                    : item.ready
                      ? leaf(item)
                      : null,
            )
            .filter((item): item is MenuItem => item !== null),
    };
}

/** The navigation the header draws from what the server resolved. A page that is not ready is dropped: the menu never links to one. */
export function menuToNav(items: ResolvedItem[], base: NavItem[] = SITE_NAV): NavItem[] {
    const one = (item: ResolvedItem): NavPage | null => {
        if (item.kind === 'link') return { id: item.id, label: item.label, ready: true, href: item.href };
        if (item.kind !== 'page') return null;
        const page = pageById(base, item.page);

        // `footerOnly` is cleared: a page the menu names is shown in the header.
        // The id stays the page's own, the one a page passes as the current page, however the item was added to the menu.
        return page?.ready ? { ...page, label: item.label, footerOnly: false } : null;
    };

    const out: NavItem[] = [];
    for (const item of items) {
        if (item.kind !== 'group') {
            const page = one(item);
            if (page) out.push(page);
            continue;
        }
        const children = item.children.map(one).filter((page): page is NavPage => page !== null);
        if (children.length > 0) out.push({ id: item.id, label: item.label, children });
    }

    return out;
}

/** The pages the code serves that are not in the menu yet, with the label the code gives them. */
export function unusedBuiltIn(menu: Menu, nav: NavItem[] = SITE_NAV): NavPage[] {
    const used = new Set(allLeaves(menu).flatMap((item) => (item.kind === 'page' ? [item.page] : [])));

    return flatPages(nav).filter((page) => page.ready && !used.has(page.id));
}

export const allLeaves = (menu: Menu): LeafItem[] => menu.items.flatMap((item) => (item.kind === 'group' ? item.children : [item]));

/** An identifier for a new item, not used in the menu. */
export function newId(menu: Menu, prefix: string): string {
    const used = new Set(menu.items.flatMap((item) => (item.kind === 'group' ? [item.id, ...item.children.map((c) => c.id)] : [item.id])));
    for (let n = 1; ; n++) if (!used.has(`${prefix}-${n}`)) return `${prefix}-${n}`;
}

/** Where an item is: at the top (`null`) or in a group. */
export type Place = string | null;

const listOf = (menu: Menu, place: Place): MenuItem[] | LeafItem[] =>
    place === null
        ? menu.items
        : ((menu.items.find((item) => item.id === place && item.kind === 'group') as Extract<MenuItem, { kind: 'group' }> | undefined)?.children ??
          []);

/** The place of the item with this id. */
export function placeOf(menu: Menu, id: string): Place | undefined {
    if (menu.items.some((item) => item.id === id)) return null;
    return menu.items.find((item) => item.kind === 'group' && item.children.some((c) => c.id === id))?.id;
}

const clone = (menu: Menu): Menu => structuredClone(menu);

/** Moves the item one place up (-1) or down (1) in its list. */
export function shift(menu: Menu, id: string, by: -1 | 1): Menu {
    const place = placeOf(menu, id);
    if (place === undefined) return menu;
    const next = clone(menu);
    const list = listOf(next, place) as unknown[] as { id: string }[];
    const at = list.findIndex((item) => item.id === id);
    const to = at + by;
    if (to < 0 || to >= list.length) return menu;
    [list[at], list[to]] = [list[to], list[at]];

    return next;
}

/** Moves an item to the end of the top level (`null`) or of a group. A group goes only to the top level. */
export function moveTo(menu: Menu, id: string, destination: Place): Menu {
    const from = placeOf(menu, id);
    if (from === undefined || from === destination) return menu;
    const next = clone(menu);
    const source = listOf(next, from) as { id: string }[];
    const at = source.findIndex((item) => item.id === id);
    const [item] = source.splice(at, 1) as MenuItem[];
    if (destination !== null && item.kind === 'group') return menu;
    (listOf(next, destination) as MenuItem[]).push(item);

    return next;
}

export function remove(menu: Menu, id: string): Menu {
    return {
        items: menu.items
            .filter((item) => item.id !== id)
            .map((item) => (item.kind === 'group' ? { ...item, children: item.children.filter((c) => c.id !== id) } : item)),
    };
}

export function update(menu: Menu, id: string, change: Partial<{ label: string; hidden: boolean; url: string }>): Menu {
    const apply = <T extends MenuItem>(item: T): T => (item.id === id ? ({ ...item, ...change } as T) : item);

    return { items: menu.items.map((item) => (item.kind === 'group' ? { ...apply(item), children: item.children.map(apply) } : apply(item))) };
}

export function add(menu: Menu, item: MenuItem, place: Place = null): Menu {
    const next = clone(menu);
    (listOf(next, place) as MenuItem[]).push(item);

    return next;
}

/** The sentence a screen reader or the outline reads for one item: what it is and where it goes. */
export function describe(item: MenuItem, madeName: (id: number) => string | undefined, nav: NavItem[] = SITE_NAV): string {
    switch (item.kind) {
        case 'page':
            return `Page: ${pageById(nav, item.page)?.label ?? item.page}`;
        case 'made':
            return `Page you made: ${madeName(item.page) ?? `number ${item.page}`}`;
        case 'link':
            return `Link: ${item.url}`;
        case 'group':
            return `Group of ${item.children.length}`;
    }
}

// ---- The footer. The same item lists as the header menu (without groups), and the words and addresses around them.

export interface FooterSettings {
    tagline: string;
    /** One entry per network the footer has icons for; an empty address leaves the icon out. */
    social: { name: string; url: string }[];
    explore: { heading: string; items: LeafItem[] };
    subscribe: { show: boolean; heading: string; text: string };
}

/** What the server gives every public page once a footer is saved: hidden links and empty icons already left out. */
export interface ResolvedFooter {
    tagline: string;
    social: { name: string; url: string }[];
    explore: { heading: string; items: ResolvedItem[] };
    subscribe: { show: boolean; heading: string; text: string };
}

/** The words of the footer built into the code; the footer draws them until one is saved. */
export const FOOTER_WORDS = {
    tagline: 'Celebrating the beauty, history, and people of the Mojave High Desert region.',
    exploreHeading: 'Explore',
    subscribeHeading: 'Subscribe',
    subscribeText: 'Stay in the know about local events and resources.',
};

/**
 * The footer built into the code, as settings to edit. Its social icons have no real address yet (they link to
 * nothing), so they start empty; a page the site does not have yet ("coming soon" in the built-in list) is left out.
 */
export function builtInFooter(networks: string[], nav: NavItem[] = SITE_NAV): FooterSettings {
    return {
        tagline: FOOTER_WORDS.tagline,
        social: networks.map((name) => ({ name, url: '' })),
        explore: {
            heading: FOOTER_WORDS.exploreHeading,
            items: flatPages(nav)
                .filter((page) => page.ready)
                .map((page): LeafItem => ({ id: page.id, kind: 'page', page: page.id, label: page.label, hidden: false })),
        },
        subscribe: { show: true, heading: FOOTER_WORDS.subscribeHeading, text: FOOTER_WORDS.subscribeText },
    };
}
