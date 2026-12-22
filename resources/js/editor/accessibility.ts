// The editor library draws two things that a keyboard or a screen reader cannot use: the zoom list has no name, and the
// Blocks and Outline entries on its left edge are plain boxes that only a click reaches. They are inside the library, so
// they are given a name, a role, a place in the Tab order and the Enter and Space keys here, once the library has drawn them.

/** What is used of an element, so the work can be tested without a browser. */
export interface Touchable {
    getAttribute(name: string): string | null;
    setAttribute(name: string, value: string): void;
    addEventListener(type: 'keydown', listener: (event: { key: string; preventDefault(): void }) => void): void;
    click(): void;
}

const MADE = 'data-mrv-operable';

/** Gives the zoom list a name. */
export function nameZoomList(select: Touchable): void {
    if (!select.getAttribute('aria-label')) select.setAttribute('aria-label', 'Zoom');
}

/** Makes one left-edge entry a button that Tab reaches and Enter or Space presses; `active` says whether it is the one open. */
export function makeOperable(entry: Touchable, active: boolean): void {
    entry.setAttribute('aria-pressed', active ? 'true' : 'false');
    if (entry.getAttribute(MADE)) return;
    entry.setAttribute(MADE, 'true');
    entry.setAttribute('role', 'button');
    entry.setAttribute('tabindex', '0');
    entry.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            entry.click();
        }
    });
}

/** Finds the library's zoom list and left-edge entries under `root` and makes each usable. Safe to run again. */
export function improveEditor(root: ParentNode): void {
    root.querySelectorAll<HTMLSelectElement>('select[class*="zoomSelect"]').forEach((select) => nameZoomList(select));
    root.querySelectorAll<HTMLElement>('nav li[class*="NavItem"]').forEach((item) => {
        const entry = item.querySelector<HTMLElement>('[class*="NavItem-link"]');
        if (entry) makeOperable(entry, /NavItem--active/.test(item.className));
    });
}
