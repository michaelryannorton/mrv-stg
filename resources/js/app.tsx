import '../css/app.css';

import { createInertiaApp, router } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { route as routeFn } from 'ziggy-js';
import { initializeTheme } from './hooks/use-appearance';
import { PAGE_TITLE as HOLIDAY_TITLE } from './lib/mrv/holiday';
import { pageTitle } from './lib/page-title';

declare global {
    const route: typeof routeFn;
}

// Not taken from the build machine's settings: the build is made on a developer's computer and committed.
const builtInName = 'Mojave River Valley';

// The name saved in Site settings, taken from each page's shared props. A title is made while a page is drawn, which
// is after the props arrive, so this is current for every page.
let siteName = builtInName;
const rememberName = (page: { props: Record<string, unknown> }) => {
    const settings = page.props.site_settings as { name?: string } | undefined;
    siteName = settings?.name ?? builtInName;
};

createInertiaApp({
    // The public pages carry production's own titles ("Data Explorer — Mojave River Valley"): their ending is the
    // site's name, which Site settings can change. Every other page gets the name added. The Holiday Lights page keeps
    // its title exactly as the organizer wrote it.
    title: (title) => (title === HOLIDAY_TITLE ? title : pageTitle(title, siteName, builtInName)),
    resolve: (name) => resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob('./pages/**/*.tsx')),
    setup({ el, App, props }) {
        rememberName(props.initialPage);
        router.on('navigate', (event) => rememberName(event.detail.page));
        const root = createRoot(el);

        root.render(<App {...props} />);
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();
