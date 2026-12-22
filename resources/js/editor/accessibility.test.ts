import { describe, expect, it, vi } from 'vitest';
import { makeOperable, nameZoomList, type Touchable } from './accessibility';

const fake = (attributes: Record<string, string> = {}) => {
    const keys: Array<(event: { key: string; preventDefault(): void }) => void> = [];
    const click = vi.fn();
    const element: Touchable & { attributes: Record<string, string>; press: (key: string) => boolean } = {
        attributes,
        getAttribute: (name) => attributes[name] ?? null,
        setAttribute: (name, value) => {
            attributes[name] = value;
        },
        addEventListener: (_type, listener) => {
            keys.push(listener);
        },
        click,
        press: (key) => {
            let prevented = false;
            keys.forEach((listener) => listener({ key, preventDefault: () => (prevented = true) }));
            return prevented;
        },
    };

    return { element, click };
};

describe('the editor library made usable', () => {
    it('names the zoom list without replacing a name it already has', () => {
        const bare = fake();
        nameZoomList(bare.element);
        expect(bare.element.attributes['aria-label']).toBe('Zoom');

        const named = fake({ 'aria-label': 'Scale' });
        nameZoomList(named.element);
        expect(named.element.attributes['aria-label']).toBe('Scale');
    });

    it('turns a left-edge entry into a button that Enter and Space press', () => {
        const { element, click } = fake();
        makeOperable(element, true);

        expect(element.attributes).toMatchObject({ role: 'button', tabindex: '0', 'aria-pressed': 'true' });
        expect(element.press('Enter')).toBe(true);
        expect(element.press(' ')).toBe(true);
        expect(click).toHaveBeenCalledTimes(2);
        expect(element.press('a')).toBe(false);
        expect(click).toHaveBeenCalledTimes(2);
    });

    it('adds the key handler once however often it runs, and keeps the pressed state current', () => {
        const { element, click } = fake();
        makeOperable(element, true);
        makeOperable(element, false);
        makeOperable(element, false);

        expect(element.attributes['aria-pressed']).toBe('false');
        element.press('Enter');
        expect(click).toHaveBeenCalledTimes(1);
    });
});
