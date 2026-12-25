import { Field, selectClass, Tick } from '@/components/arts/shared';
import { HistoryPanel } from '@/components/collections/history-panel';
import { PrivateNotes } from '@/components/collections/private-notes';
import { ReviewPanel } from '@/components/collections/review-panel';
import { Flash } from '@/components/groups/flash';
import { FormSection, SaveBar } from '@/components/layout/form-section';
import { PageHeader } from '@/components/layout/page';
import PictureEditor from '@/components/museums/picture-editor';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type HistoryLine, type ReviewProps } from '@/lib/collections';
import type { GalleryOptions, GalleryParent, GalleryRecord, GalleryValues } from '@/lib/galleries-admin';
import { type PictureRow } from '@/lib/museums-admin';
import { GALLERY_PICTURES } from '@/lib/place-pictures';
import { Head, router, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

type TextKey = { [K in keyof GalleryValues]: GalleryValues[K] extends string ? K : never }[keyof GalleryValues];

export default function GalleriesAdminEdit({
    gallery,
    values,
    options,
    parents,
    review,
    history,
    pictures = [],
}: {
    gallery: GalleryRecord | null;
    values: GalleryValues;
    options: GalleryOptions;
    parents: GalleryParent[];
    review: ReviewProps;
    history?: HistoryLine[];
    pictures?: PictureRow[];
}) {
    const form = useForm<GalleryValues>({ ...values, version: gallery?.version ?? '' });
    const { data, setData, processing } = form;
    const errors = form.errors as Record<string, string>;

    const save = (e: FormEvent) => {
        e.preventDefault();
        if (gallery) form.put(route('galleries.manage.update', gallery.id), { preserveState: 'errors' });
        else form.post(route('galleries.manage.store'), { preserveState: 'errors' });
    };

    const text = (key: TextKey, label: string, extra: { rows?: number; help?: string; type?: string; list?: string } = {}) => (
        <Field id={key} label={label} value={data[key]} onChange={(v) => setData(key, v)} error={errors[key]} {...extra} />
    );

    const choose = (key: 'type' | 'visit', label: string, choices: Record<string, string>, help?: string) => (
        <div className="grid gap-2">
            <Label htmlFor={key}>{label}</Label>
            <select id={key} className={selectClass} value={data[key]} onChange={(e) => setData(key, e.target.value)}>
                {Object.entries(choices).map(([value, name]) => (
                    <option key={value} value={value}>
                        {name}
                    </option>
                ))}
            </select>
            {help && <p className="text-muted-foreground text-xs">{help}</p>}
            {errors[key] && <p className="text-destructive text-sm">{errors[key]}</p>}
        </div>
    );

    const setSource = (i: number, part: 'label' | 'url', v: string) =>
        setData(
            'sources',
            data.sources.map((r, j) => (j === i ? { ...r, [part]: v } : r)),
        );

    const title = gallery ? gallery.name : 'Add a record';

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Art galleries', href: '/manage/galleries' },
                { title, href: gallery ? `/manage/galleries/${gallery.id}` : '/manage/galleries/create' },
            ]}
        >
            <Head title={title} />
            <div className="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
                <PageHeader title={title}>
                    {gallery?.onPage && (
                        <Button type="button" size="sm" variant="outline" asChild>
                            <a href={route('galleries.show', gallery.slug)} target="_blank" rel="noopener">
                                View the page
                            </a>
                        </Button>
                    )}
                    {gallery && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => router.post(route('galleries.manage.checked', gallery.id), {}, { preserveState: 'errors' })}
                        >
                            Mark as checked today
                        </Button>
                    )}
                </PageHeader>
                <Flash />
                {gallery?.saved && <p className="text-muted-foreground text-sm">{gallery.saved}</p>}
                {gallery ? (
                    <p className="text-muted-foreground text-xs">
                        Record {gallery.source_id}.{' '}
                        {gallery.parts > 0 ? `${gallery.parts} ${gallery.parts === 1 ? 'record is' : 'records are'} inside it. ` : ''}
                        {gallery.onPage ? `Page address: /galleries/${gallery.slug}.` : 'It is not on the public page.'}
                    </p>
                ) : (
                    <p className="text-muted-foreground text-xs">
                        A new record starts In progress and is not on the page. Fill it in, then mark it Complete so an administrator can review it.
                    </p>
                )}

                {gallery && <ReviewPanel review={review} record={gallery} routeName="galleries.manage.review" />}

                <form onSubmit={save} className="flex flex-col gap-6">
                    <FormSection title="Who and where">
                        {text('name', 'Name')}
                        <div className="grid gap-3 sm:grid-cols-2">
                            {text('city', 'Town', { list: 'gallery-cities' })}
                            {text('area', 'Area (the filter on the page)', { list: 'gallery-areas' })}
                        </div>
                        <datalist id="gallery-cities">
                            {options.cities.map((c) => (
                                <option key={c} value={c} />
                            ))}
                        </datalist>
                        <datalist id="gallery-areas">
                            {options.areas.map((c) => (
                                <option key={c} value={c} />
                            ))}
                        </datalist>
                        {choose(
                            'type',
                            'What it is',
                            options.types,
                            'Only a gallery, a studio, garden or workshop, or an art group or program can be shown.',
                        )}
                        {text('venue_type', 'Kind of place', { help: 'For example "Nonprofit gallery / arts center".' })}
                        {text('location', 'Street address', { help: 'Leave empty for a group that has no public address.' })}
                        <div className="grid gap-2">
                            <Label htmlFor="parent_id">Inside another place</Label>
                            <select
                                id="parent_id"
                                className={selectClass}
                                value={data.parent_id}
                                onChange={(e) => setData('parent_id', e.target.value)}
                            >
                                <option value="">None</option>
                                {parents.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name} ({p.city})
                                    </option>
                                ))}
                            </select>
                            {errors.parent_id && <p className="text-destructive text-sm">{errors.parent_id}</p>}
                        </div>
                    </FormSection>

                    <FormSection title="About">
                        {text('focus', 'What it shows or offers', {
                            help: 'A short phrase from the research, shown on the card when there is no visitor wording.',
                        })}
                        {text('summary', 'Visitor wording', { rows: 3, help: 'One or two sentences in our own words, up to 500 characters.' })}
                    </FormSection>

                    <FormSection title="Visiting">
                        {text('hours_note', 'Posted hours', {
                            rows: 2,
                            help: 'As the place posts them. The page labels them as not confirmed by us.',
                        })}
                        {choose(
                            'visit',
                            'How far to trust the hours',
                            options.visit,
                            'A notice shows on the card for "Check before you go" and "By appointment".',
                        )}
                        <div className="grid gap-3 sm:grid-cols-2">
                            {text('phone', 'Phone')}
                            {text('email', 'Email')}
                        </div>
                        <Tick
                            id="show_contact"
                            label="Show the phone and email on the public page"
                            checked={data.show_contact}
                            onChange={(v) => setData('show_contact', v)}
                        />
                        <p className="text-muted-foreground text-xs">
                            Untick it for a personal address or number. An address on a personal mail service starts unticked.
                        </p>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="elsewhere_kind">Also on another page</Label>
                                <select
                                    id="elsewhere_kind"
                                    className={selectClass}
                                    value={data.elsewhere_kind}
                                    onChange={(e) => setData('elsewhere_kind', e.target.value)}
                                >
                                    <option value="">No</option>
                                    <option value="museum">The Museums page</option>
                                </select>
                                {errors.elsewhere_kind && <p className="text-destructive text-sm">{errors.elsewhere_kind}</p>}
                            </div>
                            {data.elsewhere_kind === 'museum' &&
                                text('elsewhere_slug', 'Its museum page address', { help: 'The part after /museums/.' })}
                        </div>
                    </FormSection>

                    <FormSection title="Where this comes from">
                        {data.sources.map((row, i) => (
                            <div key={i} className="grid gap-3 sm:grid-cols-[1fr_1fr_auto]">
                                <Field
                                    id={`source-label-${i}`}
                                    label="Name"
                                    value={row.label}
                                    error={errors[`sources.${i}.label`]}
                                    onChange={(v) => setSource(i, 'label', v)}
                                />
                                <Field
                                    id={`source-url-${i}`}
                                    label="Web address"
                                    inputMode="url"
                                    value={row.url}
                                    error={errors[`sources.${i}.url`]}
                                    onChange={(v) => setSource(i, 'url', v)}
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="self-end"
                                    onClick={() =>
                                        setData(
                                            'sources',
                                            data.sources.filter((_, j) => j !== i),
                                        )
                                    }
                                >
                                    Remove
                                </Button>
                            </div>
                        ))}
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="w-fit"
                            onClick={() => setData('sources', [...data.sources, { label: '', url: '' }])}
                        >
                            Add a source page
                        </Button>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {text('confirmed_on', 'Details confirmed on', {
                                type: 'date',
                                help: 'The day the details on this page were confirmed with the source.',
                            })}
                            <div className="grid gap-2">
                                <Label htmlFor="confirmed_method">How they were confirmed</Label>
                                <select
                                    id="confirmed_method"
                                    className={selectClass}
                                    value={data.confirmed_method}
                                    onChange={(e) => setData('confirmed_method', e.target.value)}
                                >
                                    <option value="">Not confirmed</option>
                                    {Object.entries(options.confirm_methods).map(([value, name]) => (
                                        <option key={value} value={value}>
                                            {name}
                                        </option>
                                    ))}
                                </select>
                                {errors.confirmed_method && <p className="text-destructive text-sm">{errors.confirmed_method}</p>}
                            </div>
                        </div>
                        {text('checked_on', 'Researched or checked on', { type: 'date' })}
                    </FormSection>
                    <PrivateNotes
                        value={data.internal_notes}
                        onChange={(v) => setData('internal_notes', v)}
                        error={errors.internal_notes}
                        notes={review.notes}
                    />

                    <SaveBar problem={Object.keys(errors).length > 0 ? 'Not saved. Correct the answers marked above.' : undefined}>
                        <Button type="submit" disabled={processing}>
                            {gallery ? 'Save' : 'Add the record'}
                        </Button>
                    </SaveBar>
                </form>

                {gallery && <PictureEditor pictures={pictures} ownerId={gallery.id} setup={GALLERY_PICTURES} />}

                {gallery && <HistoryPanel history={history ?? []} />}
            </div>
        </AppLayout>
    );
}
