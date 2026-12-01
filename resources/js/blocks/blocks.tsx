import { DirectoryHero } from '@/components/mrv/directory-hero';
import ActivityListView from '@/components/recreation/activity-list';
import PictureSlot from '@/components/recreation/picture';
import { classes } from '@/lib/mrv/classes';
import { Link } from '@inertiajs/react';
import { type ElementType, type ReactNode } from 'react';
import { renderNodes, type TextNode } from './rich-text';

// How each block is drawn. The same functions draw the public page (renderer.tsx) and, later, the editor preview.
// The markup and class names are those of pages/activities/geocaching.tsx. Nothing here may import an editor library.

export interface EditorContext {
    isEditing: boolean;
    dragRef: ((element: Element | null) => void) | null;
}

export type Slot = (props?: { as?: ElementType; className?: string }) => ReactNode;

type Props<T> = T & { id?: string; puck: EditorContext };

export function Section({
    background,
    container,
    hidden,
    content: Content,
    puck,
}: Props<{ background: string; container: string; hidden: string; content: Slot }>) {
    if (hidden === 'yes' && !puck.isEditing) return null;
    return (
        <section
            ref={puck.dragRef}
            className={classes(background !== 'plain' && background) || undefined}
            style={hidden === 'yes' ? { opacity: 0.35 } : undefined}
        >
            <Content as="div" className={classes('mrv-container', container)} />
        </section>
    );
}

export function Group({ style, content: Content }: Props<{ style: string; content: Slot }>) {
    return <Content as="div" className={style || undefined} />;
}

export function Intro({ eyebrow, title, lede }: Props<{ eyebrow: string; title: string; lede: string }>) {
    return (
        <>
            <div className="eyebrow">{eyebrow}</div>
            <h1>{title}</h1>
            <p className="lede">{lede}</p>
        </>
    );
}

export function Button({ label, href, puck }: Props<{ label: string; href: string }>) {
    return (
        <a ref={puck.dragRef} className="btn-primary" href={puck.isEditing ? undefined : href} target="_blank" rel="noopener noreferrer">
            {label}
        </a>
    );
}

export function Picture(
    props: Props<{
        src: string;
        srcSet?: string;
        alt: string;
        credit: string;
        creditLabel: string;
        creditHref: string;
        wanted: string;
        shape: 'wide' | 'photo';
        width: number;
        height: number;
    }>,
) {
    const { src, srcSet, alt, credit, creditLabel, creditHref, wanted, shape, width, height } = props;
    return (
        <PictureSlot
            shape={shape}
            picture={{
                wanted,
                src: src || undefined,
                srcSet: srcSet || undefined,
                alt,
                credit: credit || undefined,
                creditLink: creditLabel && creditHref ? { label: creditLabel, href: creditHref } : undefined,
                width: width || undefined,
                height: height || undefined,
            }}
        />
    );
}

export function SectionHeading({ title, intro, puck }: Props<{ title: string; intro: string }>) {
    return (
        <div ref={puck.dragRef} className="section-heading">
            <h2>{title}</h2>
            {intro ? <p>{intro}</p> : null}
        </div>
    );
}

/** A prepared page carries the elements the server made from the Markdown (App\Support\Content\MarkdownTree). */
export function RichText({ tree }: Props<{ tree?: TextNode[] }>) {
    return <>{renderNodes(tree ?? [])}</>;
}

export function Notice({ text, puck }: Props<{ text: string }>) {
    return (
        <p ref={puck.dragRef} className="draft-note">
            {text}
        </p>
    );
}

export function Steps({ items, puck }: Props<{ items: { title: string; text: string }[] }>) {
    return (
        <ol ref={puck.dragRef} className="recreation-steps">
            {items.map((step, i) => (
                <li key={i}>
                    <h3>{step.title}</h3>
                    <p>{step.text}</p>
                </li>
            ))}
        </ol>
    );
}

export function Cards({ items, puck }: Props<{ items: { title: string; text: string }[] }>) {
    return (
        <div ref={puck.dragRef} className="recreation-cards grid">
            {items.map((item, i) => (
                <div key={i} className="card">
                    <h3>{item.title}</h3>
                    <p className="card-note">{item.text}</p>
                </div>
            ))}
        </div>
    );
}

export function Points({ items, puck }: Props<{ items: { title: string; text: string }[] }>) {
    return (
        <ul ref={puck.dragRef} className="recreation-points">
            {items.map((point, i) => (
                <li key={i}>
                    <strong>{point.title}.</strong> {point.text}
                </li>
            ))}
        </ul>
    );
}

export function PageLinkLine({ label, to, puck }: Props<{ label: string; to: string }>) {
    return (
        <p ref={puck.dragRef} className="card-note recreation-back">
            {puck.isEditing ? <a>{label}</a> : <Link href={route(to)}>{label}</Link>}
        </p>
    );
}

export function Note({ text, puck }: Props<{ text: string }>) {
    return (
        <p ref={puck.dragRef} className="card-note">
            {text}
        </p>
    );
}

export function PageHero({ eyebrow, title, intro, hidden, puck }: Props<{ eyebrow: string; title: string; intro: string; hidden: string }>) {
    if (hidden === 'yes' && !puck.isEditing) return null;
    const hero = (
        <DirectoryHero eyebrow={eyebrow} title={title}>
            {intro}
        </DirectoryHero>
    );
    return puck.isEditing ? <div style={hidden === 'yes' ? { opacity: 0.35 } : undefined}>{hero}</div> : hero;
}

/** The activity entries stay in code until they become records. In the editor its links do not open. */
export function ActivityList({ puck }: Props<unknown>) {
    if (!puck.isEditing) return <ActivityListView />;
    return (
        <div
            onClickCapture={(event) => {
                if ((event.target as Element).closest('a')) event.preventDefault();
            }}
        >
            <ActivityListView keepInAddress={false} />
        </div>
    );
}

export const BLOCKS = {
    Section,
    Group,
    Intro,
    Button,
    Picture,
    SectionHeading,
    RichText,
    Notice,
    Steps,
    Cards,
    Points,
    PageLinkLine,
    Note,
    PageHero,
    ActivityList,
};
