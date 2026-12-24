import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { describe, expect, it } from 'vitest';

/**
 * decisions/2026-12-20-shell-by-audience.md: the staff shell (AppLayout, sidebar and dark mode) is for site staff
 * screens. A screen that anyone else uses goes in MemberLayout, or in AccountLayout, which picks by role. A new page in
 * one of the staff folders below is allowed to import AppLayout; any other page that does fails here.
 */
const STAFF_FOLDERS = [
    'admin',
    'content',
    'markets-admin',
    'museums-admin',
    'outdoors-admin',
    'galleries-admin',
    'find-help-admin',
    'lead-a-group-admin',
];
const ROOT = join(__dirname, '..');

function files(dir: string): string[] {
    return readdirSync(dir).flatMap((name) => {
        const path = join(dir, name);

        return statSync(path).isDirectory() ? files(path) : [path];
    });
}

const imports = (path: string) => /from '@\/layouts\/app-layout'/.test(readFileSync(path, 'utf8'));

describe('the page shell follows the audience', () => {
    it('lets only staff screens import the staff shell', () => {
        const offenders = files(join(ROOT, 'pages'))
            .filter((path) => /\.tsx$/.test(path) && !/\.test\.tsx$/.test(path))
            .filter(imports)
            .map((path) => relative(join(ROOT, 'pages'), path))
            .filter((page) => !STAFF_FOLDERS.includes(page.split('/')[0]));

        expect(offenders).toEqual([]);
    });

    it('keeps the staff shell out of the components that frame screens for other people', () => {
        const offenders = files(join(ROOT, 'components'))
            .filter((path) => /\.tsx$/.test(path))
            .filter(imports)
            .map((path) => relative(ROOT, path));

        expect(offenders).toEqual([]);
    });

    it('has the staff folders named above', () => {
        for (const folder of STAFF_FOLDERS) {
            expect(statSync(join(ROOT, 'pages', folder)).isDirectory()).toBe(true);
        }
    });
});
