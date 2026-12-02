import { DirectoryHero } from '@/components/mrv/directory-hero';
import { pageById, SITE_NAV } from '@/components/mrv/navigation';
import { pageHref } from '@/components/mrv/site-header';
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

/** A link to a page of the site by its id in the navigation. In the editor it does not open; a page not on the site yet shows `soon` instead. */
function SiteLink({
    id,
    className,
    editing,
    soon,
    children,
}: {
    id: string;
    className?: string;
    editing: boolean;
    soon: ReactNode;
    children: ReactNode;
}) {
    const page = pageById(SITE_NAV, id);
    if (!page || !page.ready) return <>{soon}</>;
    if (editing) return <a className={className}>{children}</a>;
    return (
        <Link href={pageHref(page)} className={className}>
            {children}
        </Link>
    );
}

interface PictureProps {
    src: string;
    srcSet?: string;
    alt: string;
    width: number;
    height: number;
}

/** The front page's photo beside its opening words, with its caption and credit. */
export function HeroPhoto({ src, srcSet, alt, caption, credit, width, height, puck }: Props<PictureProps & { caption: string; credit: string }>) {
    return (
        <figure ref={puck.dragRef} className="topo-hero-photo">
            {src ? (
                <img
                    src={src}
                    srcSet={srcSet || undefined}
                    sizes={srcSet ? '(min-width: 1100px) 600px, 100vw' : undefined}
                    alt={alt}
                    width={width || undefined}
                    height={height || undefined}
                />
            ) : null}
            <figcaption>{[caption, credit].filter(Boolean).join(' \u00b7 ')}</figcaption>
        </figure>
    );
}

/** One of the front page's "ways in": a heading, a sentence and links to pages of the site. */
export function DoorwayCard({ kicker, title, text, links, puck }: Props<{ kicker: string; title: string; text: string; links: { page: string }[] }>) {
    return (
        <div ref={puck.dragRef} className="doorway-card">
            <div className="doorway-kicker">{kicker}</div>
            <h3>{title}</h3>
            <p>{text}</p>
            <div className="doorway-links">
                {links.map((link, i) => {
                    const label = pageById(SITE_NAV, link.page)?.label ?? link.page;
                    return (
                        <SiteLink key={i} id={link.page} editing={puck.isEditing} soon={<span className="doorway-soon">{label}</span>}>
                            {label}
                        </SiteLink>
                    );
                })}
            </div>
        </div>
    );
}

const LOOKS: Record<string, string> = {
    photo: '',
    art: 'spotlight-plain spotlight-art',
    garden: 'spotlight-plain spotlight-garden',
    quake: 'spotlight-plain spotlight-quake',
};

/** A card that links to a page of the site, with a picture or a plain tinted look. */
export function SpotlightCard({
    page,
    tag,
    title,
    text,
    look,
    src,
    srcSet,
    alt,
    width,
    height,
    puck,
}: Props<PictureProps & { page: string; tag: string; title: string; text: string; look: string }>) {
    const body = (
        <>
            {src ? (
                <img
                    src={src}
                    srcSet={srcSet || undefined}
                    sizes={srcSet ? '(min-width: 1100px) 300px, (min-width: 700px) 50vw, 100vw' : undefined}
                    alt={alt}
                    width={width || undefined}
                    height={height || undefined}
                />
            ) : null}
            <div className="spotlight-body">
                <div className="spotlight-tag">{tag}</div>
                <h3>{title}</h3>
                <p>{text}</p>
            </div>
        </>
    );
    const target = pageById(SITE_NAV, page);
    if (!target || !target.ready) {
        return (
            <div ref={puck.dragRef} className={classes('spotlight-card', 'spotlight-soon', LOOKS[look])}>
                {body}
            </div>
        );
    }
    if (puck.isEditing) {
        return (
            <a ref={puck.dragRef} className={classes('spotlight-card', LOOKS[look])}>
                {body}
            </a>
        );
    }
    return (
        <Link href={pageHref(target)} className={classes('spotlight-card', LOOKS[look])}>
            {body}
        </Link>
    );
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
    HeroPhoto,
    DoorwayCard,
    SpotlightCard,
};
