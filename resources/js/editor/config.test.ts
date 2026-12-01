import { describe, expect, it } from 'vitest';
import definitions from '../../content/blocks.json';
import { config } from './config';

type Declared = Record<string, { fields: Record<string, { type: string; options?: string[] }> }>;
const declared = definitions as unknown as Declared;

describe('the editor and the block definitions', () => {
    it('offer the same block types', () => {
        expect(Object.keys(config.components).sort()).toEqual(Object.keys(declared).sort());
    });

    it('never saves a setting the server would refuse', () => {
        for (const [type, block] of Object.entries(config.components)) {
            const known = Object.keys(declared[type].fields);
            const used = [...Object.keys(block.fields ?? {}), ...Object.keys(block.defaultProps ?? {})];
            expect(
                used.filter((name) => !known.includes(name)),
                type,
            ).toEqual([]);
        }
    });

    it('offers only choices the server accepts', () => {
        for (const [type, block] of Object.entries(config.components)) {
            for (const [name, field] of Object.entries(block.fields ?? {})) {
                if (field.type !== 'select') continue;
                for (const option of (field as unknown as { options: { value: string }[] }).options) {
                    expect(declared[type].fields[name].options, `${type}.${name}`).toContain(option.value);
                }
            }
        }
    });
});
