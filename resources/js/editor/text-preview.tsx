import * as blocks from '@/blocks/blocks';
import { type TextNode } from '@/blocks/rich-text';
import { useEffect, useState } from 'react';
import { send } from './api';

// The preview of a text block. The server turns the Markdown into elements, so there is one converter.

const cache = new Map<string, TextNode[]>();

export default function TextPreview({ markdown }: { markdown: string }) {
    const [tree, setTree] = useState<TextNode[]>(() => cache.get(markdown) ?? []);

    useEffect(() => {
        const known = cache.get(markdown);
        if (known) {
            setTree(known);
            return;
        }
        const timer = setTimeout(() => {
            send<{ tree: TextNode[] }>('POST', route('content.text'), { markdown })
                .then((answer) => {
                    cache.set(markdown, answer.tree);
                    setTree(answer.tree);
                })
                .catch(() => setTree([{ t: 'p', children: [{ t: 'text', v: 'Preview of this text is not available.' }] }]));
        }, 250);
        return () => clearTimeout(timer);
    }, [markdown]);

    return <blocks.RichText tree={tree} puck={{ isEditing: true, dragRef: null }} />;
}
