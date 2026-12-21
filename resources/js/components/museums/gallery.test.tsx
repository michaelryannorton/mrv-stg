import { type MuseumPicture } from '@/lib/museums';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import MuseumGallery from './gallery';

const picture = (over: Partial<MuseumPicture>): MuseumPicture => ({
    src: '/storage/media/a/960.webp',
    src_set: '/storage/media/a/480.webp 480w, /storage/media/a/960.webp 960w',
    width: 960,
    height: 640,
    alt: 'The front door',
    caption: 'The front door',
    label: null,
    creator: 'Sanfel',
    provider: 'Wikimedia Commons',
    license: 'CC BY-SA 4.0',
    license_url: 'https://creativecommons.org/licenses/by-sa/4.0',
    source_url: 'https://commons.wikimedia.org/wiki/File:X.jpg',
    ...over,
});

const html = (pictures: MuseumPicture[]) => renderToStaticMarkup(createElement(MuseumGallery, { pictures, name: 'Test Museum' }));

describe('the museum gallery', () => {
    it('draws nothing when there are no pictures', () => {
        expect(html([])).toBe('');
    });

    it('shows the first picture with its caption and a credit that links the source and the license', () => {
        const out = html([picture({})]);
        expect(out).toContain('alt="The front door"');
        expect(out).toContain('Photo:');
        expect(out).toContain('Sanfel');
        expect(out).toContain('href="https://commons.wikimedia.org/wiki/File:X.jpg"');
        expect(out).toContain('href="https://creativecommons.org/licenses/by-sa/4.0"');
        expect(out).toContain('resized');
        // One picture needs no row of small ones.
        expect(out).not.toContain('museum-gallery-thumbs');
    });

    it('offers a button for each picture when there are several, and labels a picture of the area', () => {
        const out = html([
            picture({}),
            picture({ src: '/storage/media/b/960.webp', alt: 'Desert', label: 'The area around it, not the museum itself' }),
        ]);
        expect(out.match(/class="museum-thumb/g)).toHaveLength(2);
        expect(out).toContain('aria-pressed="true"');
        // The label belongs to the picture shown large, which is the first one here.
        expect(out).not.toContain('not the museum itself</span>');
    });

    it('does not link a license that has no address', () => {
        const out = html([picture({ license_url: null, license: 'Public domain' })]);
        expect(out).toContain('Public domain');
        expect(out).not.toContain('creativecommons.org');
    });
});
