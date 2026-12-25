import PictureSlot from '@/components/recreation/picture';
import { type MuseumPicture } from '@/lib/museums';

/**
 * The picture at the top of a museum's card, or a blank placeholder when none has been found. The card's link carries
 * the name, so the picture has no text of its own; the credit is on the museum's page (and the list says so).
 */
export default function CardPicture({ picture, name, placeholder = true }: { picture: MuseumPicture | null; name: string; placeholder?: boolean }) {
    if (!picture) {
        // A collection whose records are listed only with a picture shows nothing here rather than an empty block.
        if (!placeholder) return null;

        return <PictureSlot picture={{ wanted: name }} shape="photo" />;
    }

    return (
        <div className="museum-card-picture">
            <img
                src={picture.src}
                srcSet={picture.src_set}
                sizes="(min-width: 700px) 320px, 100vw"
                alt=""
                loading="lazy"
                width={picture.width}
                height={picture.height}
            />
        </div>
    );
}
