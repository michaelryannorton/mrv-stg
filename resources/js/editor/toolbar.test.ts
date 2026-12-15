import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';

// The editor library draws its Button as a plain <span> unless it is given a type (or an href): a span cannot be
// reached with Tab, so nobody without a mouse could save or publish.
describe('the editor toolbar', () => {
    it('gives every library button a type', () => {
        const source = readFileSync(join(__dirname, 'toolbar.tsx'), 'utf8');
        const buttons = source.match(/<Button\b/g) ?? [];

        expect(buttons.length).toBeGreaterThan(0);
        expect(source.match(/<Button\s+type="button"/g)).toHaveLength(buttons.length);
    });
});
