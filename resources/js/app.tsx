import '../css/app.css';

import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { route as routeFn } from 'ziggy-js';
import { initializeTheme } from './hooks/use-appearance';
import { PAGE_TITLE as HOLIDAY_TITLE } from './lib/mrv/holiday';

declare global {
    const route: typeof routeFn;
}

// Not taken from the build machine's settings: the build is made on a developer's computer and committed.
const siteName = 'Mojave River Valley';

createInertiaApp({
    // The public pages carry production's own titles ("Data Explorer — Mojave River Valley"); every other page gets the site name added.
    // The Holiday Lights page keeps its title exactly as the organizer wrote it.
    title: (title) => (title.endsWith(siteName) || title === HOLIDAY_TITLE ? title : `${title} — ${siteName}`),
    resolve: (name) => resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob('./pages/**/*.tsx')),
    setup({ el, App, props }) {
        const root = createRoot(el);

        root.render(<App {...props} />);
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();
