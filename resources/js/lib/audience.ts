import { type Auth } from '@/types';

/**
 * Site staff: the accounts whose screens are the staff shell (sidebar, dark mode). Everyone else is in the public
 * shell (decisions/2026-12-20-shell-by-audience.md).
 */
export const isStaff = (auth: Auth): boolean =>
    auth.roles.includes('administrator') || auth.roles.includes('editor') || auth.roles.includes('collection_editor');

/** The accounts that edit the site's pages and pictures. A collection editor works on named collections only and is not one of them. */
export const editsSite = (auth: Auth): boolean => auth.roles.includes('administrator') || auth.roles.includes('editor');
