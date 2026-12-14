import { renderNodes, type TextNode } from '@/blocks/rich-text';

/** A group's description, welcome message or rules: Markdown turned into elements on the server. */
export function GroupText({ nodes }: { nodes: TextNode[] }) {
    return (
        <div className="space-y-3 text-sm leading-relaxed break-words [&_a]:underline [&_a]:underline-offset-4 [&_h2]:font-semibold [&_h3]:font-semibold [&_li]:mt-1 [&_ol]:list-decimal [&_ol]:pl-5 [&_ul]:list-disc [&_ul]:pl-5">
            {renderNodes(nodes)}
        </div>
    );
}
