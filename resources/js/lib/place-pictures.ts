import type { PictureSetup } from '@/components/museums/picture-editor';

/** The pictures of an outdoor place, a gallery and a market: the routes and the kinds, which the server also lists (PlacePicture::KINDS). */
const setup = (prefix: 'outdoors' | 'galleries' | 'markets', kinds: Record<string, string>, page: string, intro: string): PictureSetup => ({
    kinds,
    defaultKind: Object.keys(kinds)[0],
    store: (id) => route(`${prefix}.manage.pictures.store`, id),
    update: (id) => route(`${prefix}.manage.pictures.update`, id),
    main: (id) => route(`${prefix}.manage.pictures.main`, id),
    move: (id) => route(`${prefix}.manage.pictures.move`, id),
    destroy: (id) => route(`${prefix}.manage.pictures.destroy`, id),
    page,
    intro,
});

export const OUTING_PICTURES = setup(
    'outdoors',
    {
        place: 'The place',
        trailhead: 'The trailhead or entrance',
        view: 'A view from it',
        activity: 'The activity',
        area: 'The area (not the place itself)',
        history: 'A historic photograph',
    },
    "this place's page",
    'The card shows the main picture. A place needs one picture that is ticked for the page and whose rights are cleared before it can be marked Complete or made Public. A part of a larger place (a trail in a park) may use the larger place’s picture, and the page says so.',
);

export const GALLERY_PICTURES = setup(
    'galleries',
    {
        venue: 'The gallery (its building)',
        inside: 'Inside',
        work: 'A work of art (only an administrator clears this)',
        area: 'The area (not the gallery itself)',
    },
    "this gallery's page",
    'The card shows the main picture. A gallery needs one picture that is ticked for the page and whose rights are cleared before it can be marked Complete or made Public. A photograph of a work of art carries the artist’s rights as well as the photographer’s, so only an administrator clears it. An art group or program needs no picture.',
);

export const MARKET_PICTURES = setup(
    'markets',
    { market: 'The market', stalls: 'Stalls or produce', setting: 'The setting' },
    "this market's page",
    'The card shows the main picture. A market needs one picture that is ticked for the page and whose rights are cleared before it can be marked Complete or made Public.',
);
