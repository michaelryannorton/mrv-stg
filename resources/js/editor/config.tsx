import * as blocks from '@/blocks/blocks';
import { type Config, type Fields } from '@puckeditor/core';
import { type ReactNode } from 'react';
import { useLibrary } from './library';
import MarkdownField from './markdown-field';
import PictureField from './picture-field';
import TextPreview from './text-preview';

// What the editor offers for each block: its name, its settings, its defaults and whether it needs a wrapper while
// editing. The settings must be ones resources/content/blocks.json declares; config.test.tsx checks that.

/* eslint-disable @typescript-eslint/no-explicit-any */
const text = (label: string) => ({ type: 'text' as const, label });
const long = (label: string) => ({ type: 'textarea' as const, label });
const choice = (label: string, options: [string, string][]) => ({
    type: 'select' as const,
    label,
    options: options.map(([value, name]) => ({ value, label: name })),
});
const list = (label: string) => ({
    type: 'array' as const,
    label,
    arrayFields: { title: text('Title'), text: long('Text') },
    defaultItemProps: { title: 'Title', text: 'Text' },
    getItemSummary: (item: { title?: string }) => item.title || 'Item',
});
const shown = choice('Visibility', [
    ['no', 'Shown'],
    ['yes', 'Hidden'],
]);

const block = (label: string, render: unknown, fields: Record<string, unknown>, defaultProps: Record<string, unknown>, inline = true) => ({
    label,
    render: render as any,
    fields: fields as Fields<any>,
    defaultProps,
    inline,
});

/** A library picture is drawn from the library's current details, as publishing will fill them in. */
function PicturePreview(props: any) {
    const { pictures } = useLibrary();
    const picture = pictures.find((candidate) => candidate.id === props.media);
    const filled = picture
        ? {
              src: picture.url,
              srcSet: picture.srcSet,
              width: picture.width,
              height: picture.height,
              alt: picture.alt,
              credit: picture.creditLine,
              creditLabel: picture.source_url ? 'Source' : '',
              creditHref: picture.source_url ?? '',
          }
        : {};
    return <blocks.Picture {...props} {...filled} />;
}

export const config: Config = {
    components: {
        Section: block(
            'Section',
            blocks.Section,
            {
                name: text('Name (shown in the section list)'),
                background: choice('Background', [
                    ['plain', 'Plain'],
                    ['alt', 'Shaded'],
                    ['hero', 'Hero'],
                ]),
                container: choice('Layout', [
                    ['', 'Full width'],
                    ['recreation-text', 'Text column'],
                    ['recreation-split', 'Two columns'],
                ]),
                hidden: shown,
                content: { type: 'slot' },
            },
            { name: '', background: 'plain', container: '', hidden: 'no', content: [] },
        ),
        Group: block(
            'Group',
            blocks.Group,
            {
                style: choice('Style', [
                    ['', 'Plain'],
                    ['recreation-text', 'Text column'],
                    ['recreation-split', 'Two columns'],
                ]),
                content: { type: 'slot' },
            },
            { style: '', content: [] },
            false,
        ),
        PageHero: block(
            'Page heading',
            blocks.PageHero,
            { eyebrow: text('Small heading'), title: text('Title'), intro: long('Introduction'), hidden: shown },
            { eyebrow: 'Section', title: 'Title', intro: 'Introduction', hidden: 'no' },
            false,
        ),
        Intro: block(
            'Heading and introduction',
            blocks.Intro,
            { eyebrow: text('Small heading'), title: text('Title'), lede: long('Introduction') },
            { eyebrow: 'Section', title: 'Title', lede: 'Introduction' },
            false,
        ),
        SectionHeading: block(
            'Section heading',
            blocks.SectionHeading,
            { title: text('Title'), intro: long('Introduction') },
            { title: 'Heading', intro: '' },
        ),
        RichText: block(
            'Text',
            (props: { markdown?: string }) => <TextPreview markdown={props.markdown ?? ''} />,
            {
                markdown: {
                    type: 'custom',
                    label: 'Text',
                    render: ({ value, onChange, id }: any): ReactNode => <MarkdownField key={id} value={value ?? ''} onChange={onChange} />,
                },
            },
            { markdown: 'New text' },
            false,
        ),
        Picture: block(
            'Picture',
            PicturePreview,
            {
                media: { type: 'custom', render: ({ value, onChange }: any): ReactNode => <PictureField value={value} onChange={onChange} /> },
                shape: choice('Shape', [
                    ['wide', 'Wide'],
                    ['photo', 'Photo'],
                ]),
                wanted: text('Picture wanted (shown while empty)'),
                src: text('Picture address (if not from the library)'),
                alt: text('Description (alt text)'),
                credit: long('Credit and license'),
                creditLabel: text('Credit link text'),
                creditHref: text('Credit link address'),
            },
            {
                media: null,
                shape: 'wide',
                wanted: 'A picture',
                src: '',
                alt: '',
                credit: '',
                creditLabel: '',
                creditHref: '',
                width: 0,
                height: 0,
            },
            false,
        ),
        Button: block(
            'Button',
            blocks.Button,
            { label: text('Label'), href: text('Address') },
            { label: 'Button', href: 'https://www.geocaching.com/play' },
        ),
        Notice: block('Notice box', blocks.Notice, { text: long('Text') }, { text: 'Notice' }),
        Steps: block('Numbered steps', blocks.Steps, { items: list('Steps') }, { items: [{ title: 'Step', text: 'What to do' }] }),
        Cards: block('Cards', blocks.Cards, { items: list('Cards') }, { items: [{ title: 'Card', text: 'Text' }] }),
        Points: block('Bulleted points', blocks.Points, { items: list('Points') }, { items: [{ title: 'Point', text: 'Text' }] }),
        ActivityList: block('Activity list', blocks.ActivityList, {}, {}, false),
        PageLinkLine: block(
            'Link to another page',
            blocks.PageLinkLine,
            {
                label: text('Label'),
                to: choice('Page', [
                    ['activities.index', 'All Activities'],
                    ['activities.geocaching', 'Geocaching'],
                ]),
            },
            { label: 'All activities', to: 'activities.index' },
        ),
        Note: block('Small print', blocks.Note, { text: long('Text') }, { text: 'Small print' }),
    },
    root: {
        fields: { title: text('Page title'), description: long('Search description') },
        // The preview needs the same wrapper the public layout gives the page. While editing, Puck puts a block that is
        // not `inline` inside a plain div, so a stylesheet rule for direct children needs a second form here.
        render: ({ children }: { children: ReactNode }) => (
            <div className="mrv-site">
                {/* The second rule stops the site's color fade, which showed the app's dark background through as the preview opened. */}
                <style>
                    {
                        'html, body { background: #fbf7ef !important; } .mrv-site .recreation-text > div > :is(h2, p) { max-width: 720px; } .mrv-site, .mrv-site * { transition: none !important; }'
                    }
                </style>
                <main className="contents">{children}</main>
            </div>
        ),
    },
};
