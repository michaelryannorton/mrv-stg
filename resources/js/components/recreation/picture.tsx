import { type Picture } from '@/content/recreation';
import { classes } from '@/lib/mrv/classes';

/** A picture with its credit line, or, until there is one, a labelled box saying what belongs there. */
export default function PictureSlot({ picture, shape = 'wide' }: { picture: Picture; shape?: 'wide' | 'photo' }) {
    if (!picture.src) {
        return (
            <div className={classes('picture-slot', shape)} role="img" aria-label={`Picture to come: ${picture.wanted}`}>
                <span className="picture-slot-label">Picture to come</span>
                <span>{picture.wanted}</span>
            </div>
        );
    }

    return (
        <figure className="picture-figure">
            <img
                src={picture.src}
                srcSet={picture.srcSet}
                sizes={picture.srcSet ? '(min-width: 1100px) 1100px, 100vw' : undefined}
                alt={picture.alt ?? ''}
                width={picture.width}
                height={picture.height}
            />
            {picture.credit || picture.creditLink ? (
                <figcaption>
                    {picture.credit}
                    {picture.creditLink ? (
                        <>
                            {' '}
                            <a href={picture.creditLink.href} target="_blank" rel="noopener noreferrer">
                                {picture.creditLink.label}
                            </a>
                        </>
                    ) : null}
                </figcaption>
            ) : null}
        </figure>
    );
}
