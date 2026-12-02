import { type ResolvedFooter, type ResolvedItem } from '@/menu/model';
import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
    roles: string[];
    permissions: string[];
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    flash: { success?: string; error?: string };
    /** True once at least one channel is active; the public header shows its Channels link only then. */
    public_channels: boolean;
    /** The header menu saved in the admin, already resolved for visitors; null while the header built into the code is used. */
    site_menu: ResolvedItem[] | null;
    /** The footer saved in the admin, already resolved for visitors; null while the footer built into the code is used. */
    site_footer: ResolvedFooter | null;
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
