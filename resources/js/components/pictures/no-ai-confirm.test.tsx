import { NO_AI_EXPLANATION, NO_AI_LABEL } from '@/lib/pictures';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { NoAiConfirm } from './no-ai-confirm';

const html = (props: { checked?: boolean; error?: string } = {}) =>
    renderToStaticMarkup(createElement(NoAiConfirm, { id: 'x', checked: props.checked ?? false, onChange: () => undefined, error: props.error }));

describe('the box on every image upload', () => {
    it('carries the wording and a small information button that is closed until it is pressed', () => {
        const out = html();

        expect(out).toContain(NO_AI_LABEL);
        expect(out).toContain('aria-label="What this means and why it matters"');
        expect(out).toContain('aria-expanded="false"');
        // The explanation is not drawn until the button is pressed.
        expect(out).not.toContain(NO_AI_EXPLANATION[0].slice(0, 30));
    });

    it('says what is meant, that ordinary editing is fine, and why it matters', () => {
        const text = NO_AI_EXPLANATION.join(' ');

        expect(text).toContain('not created by AI tools');
        expect(text).toContain('cropping, color correction and small adjustments');
        expect(text).toContain('Why it matters');
    });

    it('shows the server message under the box', () => {
        expect(html({ error: 'Tick the box to confirm the image was not created or altered by AI tools.' })).toContain('Tick the box');
    });
});
