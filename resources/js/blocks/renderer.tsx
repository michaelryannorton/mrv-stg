import { type ComponentType, type ElementType } from 'react';
import { BLOCKS, type Slot } from './blocks';
import { SLOTS, type BlockData } from './types';

// Draws saved page data for visitors with our own block components: no Puck code, no added wrapper elements.

const PUBLIC = { isEditing: false, dragRef: null };

function slot(items: BlockData[]): Slot {
    return function SlotContent({ as, className } = {}) {
        const Element: ElementType = as ?? 'div';
        return <Element className={className}>{renderBlocks(items)}</Element>;
    };
}

export function renderBlocks(items: BlockData[]) {
    return items.map((item) => {
        const Block = BLOCKS[item.type as keyof typeof BLOCKS] as ComponentType<Record<string, unknown>> | undefined;
        if (!Block) return null;
        const props: Record<string, unknown> = { ...item.props, puck: PUBLIC };
        for (const name of SLOTS[item.type] ?? []) props[name] = slot((item.props[name] as BlockData[]) ?? []);
        return <Block key={item.props.id} {...props} />;
    });
}
