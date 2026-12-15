import { ConfirmButton } from '@/components/confirm-button';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it, vi } from 'vitest';

describe('ConfirmButton', () => {
    const markup = () =>
        renderToStaticMarkup(
            <ConfirmButton title="Delete this show?" description="It cannot be undone." confirmLabel="Delete it" onConfirm={vi.fn()}>
                Delete show
            </ConfirmButton>,
        );

    it('is a plain button, so that inside a form it asks instead of saving the form', () => {
        expect(markup()).toMatch(/^<button[^>]* type="button"/);
    });

    it('shows the question only once pressed', () => {
        expect(markup()).toContain('Delete show');
        expect(markup()).not.toContain('It cannot be undone.');
    });
});
