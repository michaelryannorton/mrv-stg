import { createElement, type ReactNode } from 'react';

// Rich text reaches the browser as a list of nodes made on the server from Markdown (App\Support\Content\MarkdownTree).
// React writes the elements, so no HTML string is inserted and no wrapper element is needed.

/** A picture from the library carries its smaller copies and its credit. */
export interface ImageNode {
    t: 'img';
    src: string;
    alt: string;
    srcSet?: string;
    width?: number;
    height?: number;
    credit?: string;
    creditHref?: string;
}

export type TextNode =
    | { t: 'text'; v: string }
    | { t: 'br' }
    | { t: 'hr' }
    | ImageNode
    | { t: 'a'; href: string; external: boolean; children: TextNode[] }
    | { t: string; children: TextNode[] };

function TextPicture({ image }: { image: ImageNode }) {
    return (
        <>
            <img
                className="text-picture"
                src={image.src}
                srcSet={image.srcSet}
                sizes={image.srcSet ? '(min-width: 800px) 720px, 100vw' : undefined}
                alt={image.alt}
                width={image.width}
                height={image.height}
                loading="lazy"
            />
            {image.credit ? (
                <span className="text-picture-credit">
                    {image.credit}
                    {image.creditHref ? (
                        <>
                            {' '}
                            <a href={image.creditHref} target="_blank" rel="noopener noreferrer">
                                Source
                            </a>
                        </>
                    ) : null}
                </span>
            ) : null}
        </>
    );
}

export function renderNodes(nodes: TextNode[]): ReactNode {
    return nodes.map((node, i) => {
        if (node.t === 'text') return (node as { v: string }).v;
        if (node.t === 'br' || node.t === 'hr') return createElement(node.t, { key: i });
        if (node.t === 'img') return <TextPicture key={i} image={node as ImageNode} />;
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
