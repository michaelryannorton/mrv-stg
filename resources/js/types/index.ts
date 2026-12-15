import { type ResolvedFooter, type ResolvedItem } from '@/menu/model';
import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
    roles: string[];
    permissions: string[];
    /** Shown the Groups section only, while the site is private. */
    limited: boolean;
    /** May open the Groups section. */
    groups: boolean;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

/** Entries of the sidebar that belong together; the first group has no label. */
export interface NavGroup {
    label?: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
    /** Open with a full page load rather than inside the app. */
    reload?: boolean;
    /** How much waits behind this entry. */
    count?: number;
    /** The entry is also marked for addresses under this one; its own address is used if it has none. */
    under?: string;
}

export interface SiteNotice {
    tone: 'info' | 'warning';
    text: string;
    link: { label: string; url: string } | null;
    dismissible: boolean;
    /** Changes with the text, so a new notice shows again to people who dismissed the old one. */
    key: string;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    /** The manual section for the signed-in screen being shown, or null where it has none. */
    screen_help: string | null;
    flash: { success?: string; error?: string };
    /** True once at least one channel is active; the public header shows its Channels link only then. */
    public_channels: boolean;
    /** True when the viewer may open Groups or a group is listed; the Groups link shows only then. */
    public_groups: boolean;
    /** The header menu saved in the admin, already resolved for visitors; null while the header built into the code is used. */
    site_menu: ResolvedItem[] | null;
    /** The footer saved in the admin, already resolved for visitors; null while the footer built into the code is used. */
    site_footer: ResolvedFooter | null;
    /** The site's name and the notice banner showing now (Site settings). */
    site_settings: { name: string; notice: SiteNotice | null };
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}
