import { readdirSync, readFileSync } from 'node:fs';
import path from 'node:path';
import { describe, expect, it } from 'vitest';

// The color tokens of the signed-in screens, checked against WCAG 2.2 AA: 4.5:1 for text, 3:1 for what marks out a
// control (a field's border) and for the focus ring. The values are read from the stylesheet itself.
const css = readFileSync(path.resolve(__dirname, '../../css/app.css'), 'utf8');

function tokens(selector: string): Record<string, string> {
    const block = css.match(new RegExp(`^${selector.replace('.', '\\.')} \\{\\n([\\s\\S]*?)^\\}`, 'm'))?.[1] ?? '';

    return Object.fromEntries([...block.matchAll(/--([\w-]+):\s*(#[0-9a-f]{6});/g)].map((m) => [m[1], m[2]]));
}

function luminance(hex: string): number {
    const [r, g, b] = [1, 3, 5].map((i) => {
        const c = parseInt(hex.slice(i, i + 2), 16) / 255;

        return c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });

    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

const ratio = (a: string, b: string) => {
    const [high, low] = [luminance(a), luminance(b)].sort((x, y) => y - x);

    return (high + 0.05) / (low + 0.05);
};

const surfaces = ['background', 'card', 'muted', 'tools', 'attention', 'caution', 'danger'];
const on = (text: string, backs: string[]): [string, string][] => backs.map((back) => [text, back]);

const text: [string, string][] = [
    ...on('foreground', [...surfaces, 'secondary', 'accent', 'popover']),
    ...on('muted-foreground', [...surfaces, 'popover']),
    ...on('brand', ['background', 'card', 'muted', 'tools', 'attention', 'accent']),
    ...on('destructive', ['background', 'card', 'muted', 'danger']),
    ...on('success', surfaces),
    ...on('warning', surfaces),
    ['card-foreground', 'card'],
    ['popover-foreground', 'popover'],
    ['primary-foreground', 'primary'],
    ['secondary-foreground', 'secondary'],
    ['accent-foreground', 'accent'],
    ['brand-foreground', 'brand'],
    ['destructive-foreground', 'destructive'],
    ['sidebar-foreground', 'sidebar-background'],
    ['sidebar-accent-foreground', 'sidebar-accent'],
    ['sidebar-primary-foreground', 'sidebar-primary'],
];

const marks: [string, string][] = [...on('input', surfaces), ...on('ring', [...surfaces, 'sidebar-background'])];

describe.each([
    ['light', ':root'],
    ['dark', '.dark'],
])('the %s colors', (_name, selector) => {
    const color = tokens(selector);
    const measured = (pairs: [string, string][]) =>
        pairs.map(([front, back]) => {
            const value = color[front] && color[back] ? ratio(color[front], color[back]) : 0;

            // Rounded down, so that a shown 4.5 is never a failing 4.497.
            return [front, back, Math.floor(value * 100) / 100] as const;
        });

    it.each(measured(text))('text %s on %s is %s:1, at least 4.5', (_front, _back, value) => {
        expect(value).toBeGreaterThanOrEqual(4.5);
    });

    it.each(measured(marks))('mark %s on %s is %s:1, at least 3', (_front, _back, value) => {
        expect(value).toBeGreaterThanOrEqual(3);
    });

    // A banner or badge: the status color on a 10% tint of itself (`text-success bg-success/10`).
    const tinted = ['success', 'warning', 'destructive'].flatMap((tone) =>
        ['background', 'card'].map((back) => {
            const mix = (i: number) => Math.round(0.1 * parseInt(color[tone].slice(i, i + 2), 16) + 0.9 * parseInt(color[back].slice(i, i + 2), 16));
            const tint = `#${[1, 3, 5].map((i) => mix(i).toString(16).padStart(2, '0')).join('')}`;

            return [tone, back, Math.floor(ratio(color[tone], tint) * 100) / 100] as const;
        }),
    );

    it.each(tinted)('text %s on its own tint over %s is %s:1, at least 4.5', (_front, _back, value) => {
        expect(value).toBeGreaterThanOrEqual(4.5);
    });
});

// A color written straight into a screen is not measured above and does not follow dark mode: status colors come from
// the tokens. The one exception shows the public notice banner as visitors see it.
describe('the screens', () => {
    const root = path.resolve(__dirname, '..');
    const allowed = ['pages/content/settings.tsx'];
    const screens = (readdirSync(root, { recursive: true }) as string[]).filter((file) => file.endsWith('.tsx') && !file.includes('.test.'));
    const written = screens
        .filter((file) => !allowed.includes(file))
        .filter((file) => /(text|bg|border)-(red|green|amber|yellow|orange|emerald|rose)-\d/.test(readFileSync(path.join(root, file), 'utf8')));

    it('take status colors from the tokens', () => {
        expect(screens.length).toBeGreaterThan(100);
        expect(written).toEqual([]);
    });
});
