import { ArtsPage, Field, Pictures, selectClass, Tick, type PictureRow } from '@/components/arts/shared';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Link, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

type Values = {
    title: string;
    type: string;
    town: string;
    status: string;
    subtype: string;
    venue: string;
    address: string;
    latitude: string;
    longitude: string;
    precision: string;
    access: string;
    access_notes: string;
    setting: string;
    year: string;
    materials: string;
    dimensions: string;
    description: string;
    themes: string;
    credit: string;
    program: string;
    commissioned_by: string;
    hosted_by: string;
    funded_by: string;
    sources: string;
    route66: boolean;
    is_hidden: boolean;
    is_withheld: boolean;
    artist_ids: number[];
};

const BLANK: Values = {
    title: '',
    type: 'Mural',
    town: '',
    status: 'current',
    subtype: '',
    venue: '',
    address: '',
    latitude: '',
    longitude: '',
    precision: '',
    access: '',
    access_notes: '',
    setting: '',
    year: '',
    materials: '',
    dimensions: '',
    description: '',
    themes: '',
    credit: '',
    program: '',
    commissioned_by: '',
    hosted_by: '',
    funded_by: '',
    sources: '',
    route66: false,
    is_hidden: false,
    is_withheld: false,
    artist_ids: [],
};

const PRECISION_LABELS: Record<string, string> = {
    recorded: 'The exact spot',
    address: 'Found from the street address',
    approximate: 'Only the ZIP code area',
};

interface Props {
    artwork: (Values & { id: number; code: string }) | null;
    pictures: PictureRow[];
    artists: { id: number; name: string }[];
    types: string[];
    statuses: Record<string, string>;
    towns: string[];
}

export default function EditArtwork({ artwork, pictures, artists, types, statuses, towns }: Props) {
    const { data, setData, post, put, processing, errors, transform } = useForm<Values>(
        artwork ? (Object.fromEntries(Object.keys(BLANK).map((key) => [key, artwork[key as keyof Values]])) as Values) : BLANK,
    );
    const name = (id: number) => artists.find((a) => a.id === id)?.name ?? `Artist ${id}`;
    const text = (key: keyof Values) => ({ id: key, value: data[key] as string, onChange: (v: string) => setData(key, v), error: errors[key] });

    const save = (e: FormEvent) => {
        e.preventDefault();
        transform((values) => ({ ...values, precision: values.precision || null }));
        if (artwork) put(route('arts.artworks.update', artwork.id), { preserveScroll: true });
        else post(route('arts.artworks.store'));
    };

    return (
        <ArtsPage
            title={artwork ? artwork.title : 'Add artwork'}
            crumbs={[
                { title: 'Artworks', href: '/manage/arts/artworks' },
                { title: artwork ? artwork.code : 'Add', href: '#' },
            ]}
            action={
                artwork ? (
                    <Button size="sm" variant="outline" asChild>
                        <a href={route('art.show', artwork.code)} target="_blank" rel="noopener">
                            View the public page
                        </a>
                    </Button>
                ) : undefined
            }
        >
            <form onSubmit={save} className="flex flex-col gap-4">
                <Field label="Title" {...text('title')} required />
                <div className="grid gap-4 sm:grid-cols-3">
                    <div className="grid content-start gap-2">
                        <Label htmlFor="type">Type</Label>
                        <select id="type" className={selectClass} value={data.type} onChange={(e) => setData('type', e.target.value)}>
                            {types.map((type) => (
                                <option key={type}>{type}</option>
                            ))}
                        </select>
                        <InputError message={errors.type} />
                    </div>
                    <Field label="Town" list="towns" {...text('town')} required />
                    <datalist id="towns">
                        {towns.map((town) => (
                            <option key={town} value={town} />
                        ))}
                    </datalist>
                    <div className="grid content-start gap-2">
                        <Label htmlFor="status">Is it there?</Label>
                        <select id="status" className={selectClass} value={data.status} onChange={(e) => setData('status', e.target.value)}>
                            {Object.entries(statuses).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </select>
                    </div>
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="add-artist">Artists</Label>
                    <div className="flex flex-wrap gap-2">
                        {data.artist_ids.map((id) => (
                            <Button
                                key={id}
                                type="button"
                                size="sm"
                                variant="secondary"
                                onClick={() =>
                                    setData(
                                        'artist_ids',
                                        data.artist_ids.filter((a) => a !== id),
                                    )
                                }
                            >
                                {name(id)} &times;
                            </Button>
                        ))}
                    </div>
                    <select
                        id="add-artist"
                        className={selectClass}
                        value=""
                        onChange={(e) => e.target.value && setData('artist_ids', [...data.artist_ids, Number(e.target.value)])}
                    >
                        <option value="">Add an artist…</option>
                        {artists
                            .filter((a) => !data.artist_ids.includes(a.id))
                            .map((a) => (
                                <option key={a.id} value={a.id}>
                                    {a.name}
                                </option>
                            ))}
                    </select>
                    <p className="text-muted-foreground text-xs">
                        Not listed?{' '}
                        <Link href={route('arts.artists.create')} className="underline">
                            Add the artist
                        </Link>{' '}
                        first.
                    </p>
                    <InputError message={errors.artist_ids} />
                </div>
                <Field label="Credit in words" help="Used when no artist is chosen above, for example a school or a group." {...text('credit')} />

                <Field label="Description" rows={5} {...text('description')} />
                <Field label="Subjects" help="Separated by commas." {...text('themes')} />

                <h2 className="text-lg font-semibold">Where it is</h2>
                <Field label="Venue or site" {...text('venue')} />
                <Field label="Street address" {...text('address')} />
                <div className="grid gap-4 sm:grid-cols-3">
                    <Field label="Latitude" inputMode="decimal" {...text('latitude')} />
                    <Field label="Longitude" inputMode="decimal" {...text('longitude')} />
                    <div className="grid content-start gap-2">
                        <Label htmlFor="precision">How good is the point?</Label>
                        <select id="precision" className={selectClass} value={data.precision} onChange={(e) => setData('precision', e.target.value)}>
                            <option value="">The exact spot (default)</option>
                            {Object.entries(PRECISION_LABELS).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </select>
                    </div>
                </div>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Access" {...text('access')} />
                    <Field label="Indoors or outdoors" {...text('setting')} />
                </div>
                <Field label="Good to know for a visit" rows={2} {...text('access_notes')} />

                <h2 className="text-lg font-semibold">Details</h2>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Year" {...text('year')} />
                    <Field label="Kind" {...text('subtype')} />
                    <Field label="Materials" {...text('materials')} />
                    <Field label="Size" {...text('dimensions')} />
                    <Field label="Part of (program or collection)" {...text('program')} />
                    <Field label="Commissioned by" {...text('commissioned_by')} />
                    <Field label="Hosted by" {...text('hosted_by')} />
                    <Field label="Funded by" {...text('funded_by')} />
                </div>
                <Field label="Sources" rows={4} help="One to a line: title | web address." {...text('sources')} />

                <Tick id="route66" label="On the Route 66 corridor" checked={data.route66} onChange={(v) => setData('route66', v)} />
                <Tick
                    id="withheld"
                    label="Withhold: do not show this once the site is public"
                    checked={data.is_withheld}
                    onChange={(v) => setData('is_withheld', v)}
                />
                <Tick id="hidden" label="Hide: do not show this now" checked={data.is_hidden} onChange={(v) => setData('is_hidden', v)} />

                <Button type="submit" className="w-fit" disabled={processing}>
                    {artwork ? 'Save artwork' : 'Add artwork'}
                </Button>
                {Object.keys(errors).length > 0 && <InputError message="Not saved. Check the boxes marked above." />}
            </form>

            {artwork && <Pictures pictures={pictures} owner={{ artwork_id: artwork.id }} />}
        </ArtsPage>
    );
}
