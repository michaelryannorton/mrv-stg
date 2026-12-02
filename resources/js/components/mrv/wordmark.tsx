import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

/** The site's name before anyone changes it in Site settings. */
export const BUILT_IN_SITE_NAME = 'Mojave River Valley';

/** The site's name: the one saved in Site settings, else the built-in one. */
export function useSiteName(): string {
    return usePage<SharedData>().props.site_settings?.name ?? BUILT_IN_SITE_NAME;
}

/** The name as the header and footer draw it: the last word in the accent color (a one-word name has none). */
export function Wordmark({ name }: { name: string }) {
    const at = name.lastIndexOf(' ');
    if (at < 0) return <span>{name}</span>;

    return (
        <span>
            {name.slice(0, at)} <span className="wordmark-accent">{name.slice(at + 1)}</span>
        </span>
    );
}
