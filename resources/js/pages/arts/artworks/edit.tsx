import { ArtistPicker } from '@/components/arts/artist-picker';
import { ArtsPage, Field, Pictures, selectClass, Tick, type PictureRow } from '@/components/arts/shared';
import { HistoryPanel } from '@/components/collections/history-panel';
import { PrivateNotes } from '@/components/collections/private-notes';
import { ReviewPanel } from '@/components/collections/review-panel';
import InputError from '@/components/input-error';
import { FormSection, SaveBar } from '@/components/layout/form-section';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { type HistoryLine, type ReviewProps, type ReviewRecord } from '@/lib/collections';
import { Link, router, useForm } from '@inertiajs/react';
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
    is_withheld: boolean;
    checked_on: string;
    internal_notes: string;
    version: string;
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
    is_withheld: false,
    checked_on: '',
    internal_notes: '',
    version: '',
    artist_ids: [],
};

const PRECISION_LABELS: Record<string, string> = {
    recorded: 'The exact spot',
    address: 'Found from the street address',
    approximate: 'Only the ZIP code area',
};

interface Props {
    artwork: (Values & ReviewRecord & { id: number; code: string; onPage: boolean }) | null;
    review: ReviewProps;
    history: HistoryLine[];
    canWithhold: boolean;
    pictures: PictureRow[];
    artists: { id: number; name: string }[];
    types: string[];
    statuses: Record<string, string>;
    towns: string[];
}

export default function EditArtwork({ artwork, pictures, artists, types, statuses, towns, review, history, canWithhold }: Props) {
    const { data, setData, post, put, processing, errors, transform } = useForm<Values>(
        artwork ? (Object.fromEntries(Object.keys(BLANK).map((key) => [key, artwork[key as keyof Values]])) as Values) : BLANK,
    );
    const text = (key: keyof Values) => ({ id: key, value: data[key] as string, onChange: (v: string) => setData(key, v), error: errors[key] });

    // The boxes in the closed section: it opens when one of them has something or was refused.
    const details = ['year', 'subtype', 'materials', 'dimensions', 'program', 'commissioned_by', 'hosted_by', 'funded_by', 'sources'] as const;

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
                    <>
                        {artwork.onPage && (
                            <Button size="sm" variant="outline" asChild>
                                <a href={route('art.show', artwork.code)} target="_blank" rel="noopener">
                                    View the public page
                                </a>
                            </Button>
                        )}
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => router.post(route('arts.artworks.checked', artwork.id), {}, { preserveState: 'errors' })}
                        >
                            Mark as checked today
                        </Button>
                    </>
                ) : undefined
            }
        >
            {artwork ? (
                <ReviewPanel review={review} record={artwork} routeName="arts.artworks.review" />
            ) : (
                <p className="text-muted-foreground text-xs">
                    A new record starts In progress and is not on the pages. Fill it in, then mark it Complete so an administrator can review it.
                </p>
            )}
            <form onSubmit={save} className="flex flex-col gap-6">
                <FormSection title="The work">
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
                    <ArtistPicker
                        artists={artists}
                        value={data.artist_ids}
                        onChange={(ids) => setData('artist_ids', ids)}
                        error={errors.artist_ids}
                        help={
                            <p className="text-muted-foreground text-xs">
                                Not listed?{' '}
                                <Link href={route('arts.artists.create')} className="underline underline-offset-4">
                                    Add the artist
                                </Link>{' '}
                                first.
                            </p>
                        }
                    />
                    <Field label="Credit in words" help="Used when no artist is chosen above, for example a school or a group." {...text('credit')} />

                    <Field label="Description" rows={5} {...text('description')} />
                    <Field label="Subjects" help="Separated by commas." {...text('themes')} />
                </FormSection>
                <FormSection title="Where it is">
                    <Field label="Venue or site" {...text('venue')} />
                    <Field label="Street address" {...text('address')} />
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field label="Latitude" inputMode="decimal" {...text('latitude')} />
                        <Field label="Longitude" inputMode="decimal" {...text('longitude')} />
                        <div className="grid content-start gap-2">
                            <Label htmlFor="precision">How good is the point?</Label>
                            <select
                                id="precision"
                                className={selectClass}
                                value={data.precision}
                                onChange={(e) => setData('precision', e.target.value)}
                            >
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
                    <Tick id="route66" label="On the Route 66 corridor" checked={data.route66} onChange={(v) => setData('route66', v)} />
                </FormSection>
                <FormSection
                    title="Details"
                    summary="Year, materials, size, who paid, sources"
                    collapsible
                    errors={errors}
                    open={details.some((key) => data[key] !== '' || errors[key] !== undefined)}
                >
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
                </FormSection>
                <FormSection title="Checked">
                    <Field label="Details last checked on" type="date" {...text('checked_on')} />
                </FormSection>
                {canWithhold && (
                    <FormSection title="While the site is private">
                        <Tick
                            id="withheld"
                            label="Withhold: do not show this once the site is public"
                            checked={data.is_withheld}
                            onChange={(v) => setData('is_withheld', v)}
                        />
                    </FormSection>
                )}
                <PrivateNotes
                    value={data.internal_notes}
                    onChange={(v) => setData('internal_notes', v)}
                    error={errors.internal_notes}
                    notes={review.notes}
                />
                <SaveBar problem={Object.keys(errors).length > 0 ? 'Not saved. Check the boxes marked above.' : undefined}>
                    <Button type="submit" disabled={processing}>
                        {artwork ? 'Save artwork' : 'Add artwork'}
                    </Button>
                </SaveBar>
            </form>

            {artwork && <Pictures pictures={pictures} owner={{ artwork_id: artwork.id }} />}
            {artwork && <HistoryPanel history={history} />}
        </ArtsPage>
    );
}
