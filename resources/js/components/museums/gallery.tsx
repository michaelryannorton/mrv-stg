import PictureCredit from '@/components/museums/picture-credit';
import { classes } from '@/lib/mrv/classes';
import { type MuseumPicture } from '@/lib/museums';
import { useState } from 'react';

/**
 * The pictures of a museum: one large with its caption and credit, and a row of small ones to choose from. A picture of
 * the area or a historic photograph says so in words, so it is not read as the museum itself.
 */
export default function MuseumGallery({ pictures, name }: { pictures: MuseumPicture[]; name: string }) {
    const [current, setCurrent] = useState(0);
    if (pictures.length === 0) return null;
    const shown = pictures[Math.min(current, pictures.length - 1)];

    return (
        <section className="museum-gallery" aria-label={`Pictures of ${name}`}>
            <figure className="museum-gallery-main">
                <img
                    key={shown.src}
                    src={shown.src}
                    srcSet={shown.src_set}
                    sizes="(min-width: 1100px) 1100px, 100vw"
                    alt={shown.alt}
                    width={shown.width}
                    height={shown.height}
                    fetchPriority={current === 0 ? 'high' : undefined}
                />
                <figcaption>
                    {shown.label ? <span className="museum-picture-label">{shown.label}</span> : null}
                    {shown.caption ? <span className="museum-picture-caption">{shown.caption}</span> : null}
                    <span className="museum-picture-credit">
                        <PictureCredit picture={shown} />
                    </span>
                </figcaption>
            </figure>
            {pictures.length > 1 ? (
                <ul className="museum-gallery-thumbs">
                    {pictures.map((picture, i) => (
                        <li key={picture.src}>
                            <button
                                type="button"
                                className={classes('museum-thumb', i === current && 'current')}
                                aria-pressed={i === current}
                                aria-label={`Show picture ${i + 1} of ${pictures.length}: ${picture.caption || picture.alt}`}
                                onClick={() => setCurrent(i)}
                            >
                                <img src={picture.src} srcSet={picture.src_set} sizes="120px" alt="" loading="lazy" />
                            </button>
                        </li>
                    ))}
                </ul>
            ) : null}
        </section>
    );
}
