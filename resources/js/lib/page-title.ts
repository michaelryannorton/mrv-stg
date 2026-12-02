/**
 * The browser title of a page. The public pages carry production's own titles ("Data Explorer — Mojave River Valley"),
 * whose ending is the site's name, which Site settings can change; every other page gets the name added.
 */
export function pageTitle(title: string, siteName: string, builtInName: string): string {
    if (title === builtInName) return siteName;
    if (title.endsWith(` — ${builtInName}`)) return `${title.slice(0, -builtInName.length)}${siteName}`;

    return title.endsWith(siteName) ? title : `${title} — ${siteName}`;
}
