import { createElement, type ReactNode } from 'react';

// Rich text reaches the browser as a list of nodes made on the server from Markdown (App\Support\Content\MarkdownTree).
// React writes the elements, so no HTML string is inserted and no wrapper element is needed.

export type TextNode =
    | { t: 'text'; v: string }
    | { t: 'br' }
    | { t: 'hr' }
    | { t: 'img'; src: string; alt: string }
    | { t: 'a'; href: string; external: boolean; children: TextNode[] }
    | { t: string; children: TextNode[] };

export function renderNodes(nodes: TextNode[]): ReactNode {
    return nodes.map((node, i) => {
        if (node.t === 'text') return (node as { v: string }).v;
        if (node.t === 'br' || node.t === 'hr') return createElement(node.t, { key: i });
        if (node.t === 'img') {
            const image = node as { src: string; alt: string };
            return <img key={i} src={image.src} alt={image.alt} loading="lazy" />;
        }
        const { children } = node as { children: TextNode[] };
        if (node.t === 'a') {
            const link = node as { href: string; external: boolean };
            const outside = link.external ? { target: '_blank', rel: 'noopener noreferrer' } : {};
            return (
                <a key={i} href={link.href} {...outside}>
                    {renderNodes(children)}
                </a>
            );
        }
        return createElement(node.t, { key: i }, renderNodes(children));
    });
}
