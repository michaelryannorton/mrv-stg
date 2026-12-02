import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { beforeAll, describe, expect, it } from 'vitest';
import { BLOCKS } from './blocks';
import { renderBlocks } from './renderer';
import { BLOCK_TYPES, SLOTS, type BlockData } from './types';

const html = (items: BlockData[]) => renderToStaticMarkup(createElement('main', null, renderBlocks(items)));
const block = (type: string, props: Record<string, unknown> = {}): BlockData => ({ type, props: { id: `${type}-1`, ...props } });

beforeAll(() => {
    (globalThis as unknown as { route: (name: string) => string }).route = (name) => `/${name}`;
});

describe('the page renderer', () => {
    it('has a component for each block type the server accepts, and no others', () => {
        expect(Object.keys(BLOCKS).sort()).toEqual([...BLOCK_TYPES].sort());
    });

    it('reads which settings hold blocks from the same definitions', () => {
        expect(SLOTS.Section).toEqual(['content']);
        expect(SLOTS.Group).toEqual(['content']);
        expect(SLOTS.Note).toEqual([]);
    });

    it('draws nested blocks with the public markup and no wrappers of its own', () => {
        const page = block('Section', {
            background: 'hero',
            container: 'recreation-split',
            hidden: 'no',
            content: [block('Group', { style: '', content: [block('Intro', { eyebrow: 'Recreation', title: 'A title', lede: 'A lede' })] })],
        });
        expect(html([page])).toBe(
            '<main><section class="hero"><div class="mrv-container recreation-split"><div><div class="eyebrow">Recreation</div><h1>A title</h1><p class="lede">A lede</p></div></div></section></main>',
        );
    });

    it('writes prepared text as elements and never as typed HTML', () => {
        const tree = [
            { t: 'h2', children: [{ t: 'text', v: 'Heading' }] },
            { t: 'p', children: [{ t: 'text', v: '<script>x</script>' }, { t: 'br' }] },
            { t: 'p', children: [{ t: 'a', href: 'https://example.org', external: true, children: [{ t: 'text', v: 'out' }] }] },
        ];
        expect(html([block('RichText', { tree })])).toBe(
            '<main><h2>Heading</h2><p>&lt;script&gt;x&lt;/script&gt;<br/></p><p><a href="https://example.org" target="_blank" rel="noopener noreferrer">out</a></p></main>',
        );
    });

    it('draws a library picture with its smaller copies and credit', () => {
        const out = html([
            block('Picture', {
                src: '/storage/media/abc/960.webp',
                srcSet: '/storage/media/abc/480.webp 480w, /storage/media/abc/960.webp 960w',
                alt: 'A trail',
                credit: 'Someone (CC BY)',
                width: 960,
                height: 640,
                shape: 'wide',
                wanted: '',
            }),
        ]);
        expect(out).toContain('srcSet="/storage/media/abc/480.webp 480w, /storage/media/abc/960.webp 960w"');
        expect(out).toContain('alt="A trail"');
        expect(out).toContain('<figcaption>Someone (CC BY)</figcaption>');
    });

    it('draws the other block types', () => {
        const items = [{ title: 'One', text: 'First' }];
        const out = html([
            block('Button', { label: 'Go', href: 'https://example.org' }),
            block('SectionHeading', { title: 'Kinds', intro: 'Intro' }),
            block('Notice', { text: 'Draft' }),
            block('Steps', { items }),
            block('Cards', { items }),
            block('Points', { items }),
            block('Note', { text: 'Small print' }),
        ]);
        for (const part of [
            'btn-primary',
            'section-heading',
            'draft-note',
            'recreation-steps',
            'recreation-cards grid',
            'recreation-points',
            'Small print',
        ]) {
            expect(out).toContain(part);
        }
    });

    it('draws the front page cards with links to the site, a library picture and a tinted look', () => {
        const out = html([
            block('HeroPhoto', {
                src: '/a.jpg',
                srcSet: '/a-480.webp 480w',
                alt: 'Crater',
                caption: 'Amboy',
                credit: 'Photo: X',
                width: 480,
                height: 320,
            }),
            block('DoorwayCard', { kicker: 'Where', title: 'Attractions', text: 'Murals.', links: [{ page: 'art' }, { page: 'compare' }] }),
            block('SpotlightCard', { page: 'art', look: 'art', tag: 'Public Art', title: 'Murals', text: 'A directory.', src: '', alt: '' }),
            block('SpotlightCard', { page: 'route66', look: 'photo', tag: 'T', title: 'U', text: 'V', src: '/b.jpg', alt: 'B' }),
        ]);
        expect(out).toContain('<figure class="topo-hero-photo"><img src="/a.jpg" srcSet="/a-480.webp 480w"');
        expect(out).toContain('<figcaption>Amboy \u00b7 Photo: X</figcaption>');
        expect(out).toContain('<div class="doorway-links"><a href="/art.index">Public Art</a><span class="doorway-soon">Compare Cities</span></div>');
        expect(out).toContain('<a class="spotlight-card spotlight-plain spotlight-art" href="/art.index">');
        expect(out).toContain('<a class="spotlight-card" href="/route66.index"><img src="/b.jpg" alt="B"/>');
    });

    it('leaves out a block type it does not know', () => {
        expect(html([block('Nothing')])).toBe('<main></main>');
    });
});
