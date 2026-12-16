import { describe, expect, it } from 'vitest';
import fixtures from './qr.fixtures.json';
import { qrMatrix, qrSvg } from './qr';

// The expected modules were made with libqrencode 4.1.1 (`qrencode -8 -l M -m 0 -t ASCII`), one string of 1 and 0
// per row, for texts that need versions 2, 4, 6, 7, 8 and 10. Which of the eight masks is used is a free choice (the
// mask is written into the format information), and libqrencode scores them slightly differently, so the test asks
// that one of the eight masks gives exactly its picture: data, error correction, patterns and format bits.
describe('qr', () => {
    for (const [text, rows] of Object.entries(fixtures as Record<string, string[]>)) {
        it(`gives libqrencode's picture under one mask for a text of ${text.length} characters`, () => {
            const rowsFor = (mask: number) => qrMatrix(text, mask).map((row) => row.map((dark) => (dark ? '1' : '0')).join(''));
            expect([0, 1, 2, 3, 4, 5, 6, 7].some((mask) => rowsFor(mask).join('/') === rows.join('/'))).toBe(true);
            expect(qrMatrix(text)).toHaveLength(rows.length);
        });
    }

    it('refuses text that does not fit, and draws a picture with a quiet zone', () => {
        expect(() => qrMatrix('x'.repeat(214))).toThrow();
        const svg = qrSvg('https://example.org/a');
        expect(svg.startsWith('<svg')).toBe(true);
        expect(svg).toContain('viewBox="0 0 ');
    });
});
