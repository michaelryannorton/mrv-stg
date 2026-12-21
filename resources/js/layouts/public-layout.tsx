import { LIMITED_NAV, SITE_NAV, type NavItem } from '@/components/mrv/navigation';
import SiteFooter, { type DataStatus } from '@/components/mrv/site-footer';
import SiteHeader from '@/components/mrv/site-header';
import SiteNotice from '@/components/mrv/site-notice';
import { menuToNav } from '@/menu/model';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { type PropsWithChildren } from 'react';

export type Season = 'winter' | 'spring' | 'summer' | 'fall';

interface PublicLayoutProps {
    /** The id of the current page in the navigation (components/mrv/navigation.ts). */
    activeId?: string;
    /** Sets the seasonal color theme (production: City Explorer's season buttons). Unset is the native summer-desert palette. */
    season?: Season;
    dataStatus?: DataStatus | null;
    /** `route66` adds the Route 66 section's stylesheet (resources/css/mrv-route66.css), which production loads on those pages only. */
    section?: 'route66';
    /** Component sheet only: production's navigation without the account link. */
    pages?: NavItem[];
    account?: boolean;
}

/**
 * The layout of every public page: the production design system (resources/css/mrv.css, scoped to `.mrv-site`),
 * the sticky header, the page content, the footer. Admin, editor, settings and sign-in pages do not use it; screens for residents and curators wrap it in MemberLayout.
 * Page content goes straight between header and footer, as on production; a page brings its own sections.
 */
export default function PublicLayout({
    children,
    activeId,
    season,
    dataStatus,
    section,
    pages = SITE_NAV,
    account = true,
}: PropsWithChildren<PublicLayoutProps>) {
    // The header menu saved in the admin replaces the built-in one, except where a page passes its own navigation
    // (the component sheet's production header). The footer is replaced in the same way by the one saved in the admin.
    const { auth, site_menu: saved, site_footer: savedFooter } = usePage<SharedData>().props;
    // An account limited to Groups is shown no link it cannot follow.
    const shown = auth.user && auth.limited ? LIMITED_NAV : pages;
    const headerPages = shown === SITE_NAV && saved ? menuToNav(saved) : shown;

    return (
        <div className={`mrv-site min-h-screen${section ? ` mrv-${section}` : ''}`} data-season={season}>
            <SiteNotice />
            <SiteHeader pages={headerPages} activeId={activeId} account={account} />
            {/* `contents`: production has no <main> box, and a sticky bar (Route 66's filter bar) must stay stuck down to the footer, which only works when its containing block is the wrapper, not <main>. */}
            <main className="contents">{children}</main>
            <SiteFooter pages={shown} activeId={activeId} dataStatus={dataStatus} footer={shown === SITE_NAV ? savedFooter : null} />
        </div>
    );
}
