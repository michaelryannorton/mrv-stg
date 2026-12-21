import { type MuseumPicture } from '@/lib/museums';
import { Fragment } from 'react';

/**
 * The credit a picture must carry: who made it, where it is from and under what license, with each part linked where
 * the corpus gave an address. The files are resized and redrawn by the site, which the credit says.
 */
export default function PictureCredit({ picture }: { picture: MuseumPicture }) {
    const parts = [
        picture.creator ? <span key="creator">{picture.creator}</span> : null,
        picture.provider ? (
            picture.source_url ? (
                <a key="provider" href={picture.source_url} target="_blank" rel="noopener noreferrer">
                    {picture.provider}
                </a>
            ) : (
                <span key="provider">{picture.provider}</span>
            )
        ) : null,
        picture.license ? (
            picture.license_url ? (
                <a key="license" href={picture.license_url} target="_blank" rel="noopener noreferrer">
                    {picture.license}
                </a>
            ) : (
                <span key="license">{picture.license}</span>
            )
        ) : null,
        <span key="resized">resized</span>,
    ].filter(Boolean);

    return (
        <>
            Photo:{' '}
            {parts.map((part, i) => (
                // A fragment, not a span: a link stays a direct part of the sentence, which is what makes it an inline link.
                <Fragment key={i}>
                    {i > 0 ? ', ' : ''}
                    {part}
                </Fragment>
            ))}
            .
        </>
    );
}
