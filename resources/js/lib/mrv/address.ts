import { router } from '@inertiajs/react';

/**
 * Puts a query string in the address bar without a visit to the server, for pages that keep their choices there.
 *
 * It goes through Inertia's client-side visit because Inertia keeps its own copy of the address: with
 * history.replaceState alone, the next scroll writes Inertia's old address back. The call waits one tick because on a
 * page's first render it would run before Inertia's router has started. Returns a function that cancels the change.
 */
export function replaceSearch(search: string): () => void {
    const path = window.location.pathname;
    const timer = setTimeout(() => {
        const { pathname, search: current, hash } = window.location;
        const query = search === '' || search.startsWith('?') ? search : `?${search}`;
        // Nothing to do if the address already says it, or the visitor has moved to another page meanwhile.
        if (pathname !== path || query === current) return;
        router.replace({ url: path + query + hash, preserveState: true, preserveScroll: true });
    }, 0);

    return () => clearTimeout(timer);
}
