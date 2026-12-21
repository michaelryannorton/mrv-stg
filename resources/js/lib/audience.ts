import { type Auth } from '@/types';

/**
 * Site staff: the accounts whose screens are the staff shell (sidebar, dark mode). Everyone else is in the public
 * shell (decisions/2026-12-20-shell-by-audience.md).
 */
export const isStaff = (auth: Auth): boolean => auth.roles.includes('administrator') || auth.roles.includes('editor');
