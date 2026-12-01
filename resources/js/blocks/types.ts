// A page as saved: a list of blocks, each with its settings; a "slot" setting holds more blocks. The block types and
// their settings are listed in resources/content/blocks.json, which the server checks pages against.
import definitions from '../../content/blocks.json';

export interface BlockData {
    type: string;
    props: { id: string } & Record<string, unknown>;
}

export interface PageData {
    root: { props: Record<string, unknown> };
    content: BlockData[];
}

export const BLOCK_TYPES = Object.keys(definitions);

/** Which settings of which blocks hold further blocks. */
export const SLOTS: Record<string, string[]> = Object.fromEntries(
    Object.entries(definitions).map(([type, block]) => [
        type,
        Object.entries(block.fields as Record<string, { type: string }>)
            .filter(([, field]) => field.type === 'slot')
            .map(([name]) => name),
    ]),
);
