import { readdirSync, readFileSync } from 'node:fs';
import path from 'node:path';
import { describe, expect, it } from 'vitest';

// The editor warns about unsaved changes when the browser leaves the document. An Inertia visit to it stays in the same
// document, so the Back button would then drop the changes with no warning. Links to the editor are plain anchors.

const root = path.resolve(__dirname, '..');
const sources = readdirSync(root, { recursive: true, encoding: 'utf8' }).filter((file) => /\.tsx?$/.test(file) && !/\.test\.tsx?$/.test(file));

describe('links to the page editor', () => {
    it('are plain anchors, so opening the editor is a full page load', () => {
        const uses = sources.flatMap((file) =>
            readFileSync(path.join(root, file), 'utf8')
                .split('\n')
                .filter((line) => line.includes("route('content.pages.edit'"))
                .map((line) => ({ file, line: line.trim() })),
        );

        expect(uses.length).toBeGreaterThan(0);
        expect(uses.filter(({ line }) => !line.startsWith("<a href={route('content.pages.edit'"))).toEqual([]);
    });
});

describe('screens that save without a draft', () => {
    it('ask before unsaved changes are left, and are opened from the sidebar with a full page load', () => {
        const sidebar = readFileSync(path.join(root, 'components/app-sidebar.tsx'), 'utf8');
        for (const screen of ['menu', 'footer', 'settings']) {
            expect(readFileSync(path.join(root, `pages/content/${screen}.tsx`), 'utf8')).toContain('useUnsavedWarning(dirty)');
            expect(sidebar).toMatch(new RegExp(`url: '/content/${screen}',[^}]*reload: true`));
        }
    });
});
