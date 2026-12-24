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
import { POINT_SOURCES, type MuseumOptions, type MuseumRecord, type MuseumValues, type PictureRow } from '@/lib/museums-admin';
import { Head, router, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

type TextKey = { [K in keyof MuseumValues]: MuseumValues[K] extends string ? K : never }[keyof MuseumValues];

export default function MuseumEdit({
    museum,
    values,
    options,
    pictures,
    review,
    history,
}: {
    museum: MuseumRecord | null;
    values: MuseumValues;
    options: MuseumOptions;
    pictures: PictureRow[];
    review: ReviewProps;
    history?: HistoryLine[];
}) {
    const form = useForm<MuseumValues>({ ...values, version: museum?.version ?? '' });
    const { data, setData, processing } = form;
    const errors = form.errors as Record<string, string>;

    const save = (e: FormEvent) => {
        e.preventDefault();
        // A saved form is drawn again from the stored record, so a looked-up map point shows.
        const visit = { preserveState: 'errors' as const };
        if (museum) form.put(route('museums.manage.update', museum.id), visit);
        else form.post(route('museums.manage.store'), visit);
    };

    const text = (key: TextKey, label: string, extra: { rows?: number; help?: string; type?: string; list?: string; inputMode?: 'decimal' } = {}) => (
        <Field id={key} label={label} value={data[key]} onChange={(v) => setData(key, v)} error={errors[key]} {...extra} />
    );

    const title = museum ? museum.name : 'Add a museum';
    const rowError = (path: string) => errors[path];

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Museums', href: '/manage/museums' },
                { title, href: museum ? `/manage/museums/${museum.id}` : '/manage/museums/create' },
            ]}
        >
            <Head title={title} />
            <div className="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
                <PageHeader title={title}>
                    {museum && (
                        <>
                            {museum.state === 'public' && (
                                <Button type="button" size="sm" variant="outline" asChild>
                                    <a href={route('museums.show', museum.slug)} target="_blank" rel="noopener">
                                        View the page
                                    </a>
                                </Button>
                            )}
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => router.post(route('museums.manage.checked', museum.id), {}, { preserveState: 'errors' })}
                            >
                                Mark as checked today
                            </Button>
                        </>
                    )}
                </PageHeader>
                <Flash />
                {museum?.saved && <p className="text-muted-foreground text-sm">{museum.saved}</p>}
                {!museum && (
                    <p className="text-muted-foreground text-xs">
                        A new record starts In progress and is not on the page. Fill it in, then mark it Complete so an administrator can review it.
                    </p>
                )}

                {museum && <ReviewPanel review={review} record={museum} routeName="museums.manage.review" />}

                <form onSubmit={save} className="flex flex-col gap-6">
                    <FormSection title="Who and where">
                        {text('name', 'Name')}
                        <div className="grid gap-3 sm:grid-cols-2">
                            {text('community', 'Town', { list: 'museum-towns' })}
                            {text('category', 'Kind of place', { help: 'For example "Local history museum".' })}
                        </div>
                        <datalist id="museum-towns">
                            {options.communities.map((c) => (
                                <option key={c} value={c} />
                            ))}
                        </datalist>
                        <div className="grid gap-2">
                            <Label htmlFor="topic">Subject (the filter on the page)</Label>
                            <select id="topic" className={selectClass} value={data.topic} onChange={(e) => setData('topic', e.target.value)}>
                                <option value="">None</option>
                                {Object.entries(options.topics).map(([key, label]) => (
                                    <option key={key} value={key}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        {text('operator', 'Run by')}
                        {text('alternate_names', 'Also called', { rows: 2, help: 'One name on each line.' })}
                        {museum && (
                            <p className="text-muted-foreground text-xs">
                                Page address: /museums/{museum.slug} (it stays the same if the name changes).
                            </p>
                        )}
                    </FormSection>

                    <FormSection title="About">
                        {text('summary', 'Summary', { rows: 3, help: 'One or two sentences, up to 500 characters. Shown on the card and the page.' })}
                        {text('highlights', 'On view or on offer', {
                            rows: 2,
                            help: 'A short phrase; the page puts "On view or on offer:" before it.',
                        })}
                    </FormSection>

                    <FormSection title="Visiting">
                        <div className="grid gap-2">
                            <Label htmlFor="visit_mode">How a visitor can get in</Label>
                            <select
                                id="visit_mode"
                                className={selectClass}
                                value={data.visit_mode}
                                onChange={(e) => setData('visit_mode', e.target.value)}
                            >
                                {Object.entries(options.visitModes).map(([key, label]) => (
                                    <option key={key} value={key}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                            <p className="text-muted-foreground text-xs">
                                A map point and a map link are offered only where a visitor can walk in (walk-in, with conditions, inside a park,
                                seasonal, volunteer staffed).
                            </p>
                        </div>
                        {text('hours', 'Hours', { rows: 2, help: 'Times written 16:00 show as 4 p.m.' })}
                        {text('street_address', 'Street address', {
                            help: 'Not the town. When this changes and no map point is typed, the point is looked up again.',
                        })}
                        <div className="grid gap-3 sm:grid-cols-2">
                            {text('phone', 'Phone')}
                            {text('email', 'Email')}
                        </div>
                    </FormSection>

                    <FormSection title="Admission">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="admission_kind">Admission</Label>
                                <select
                                    id="admission_kind"
                                    className={selectClass}
                                    value={data.admission_kind}
                                    onChange={(e) => setData('admission_kind', e.target.value)}
                                >
                                    {Object.entries(options.admissionKinds).map(([key, label]) => (
                                        <option key={key} value={key}>
                                            {label}
                                        </option>
                                    ))}
                                </select>
                                <p className="text-muted-foreground text-xs">A blank or unknown price shows "Not confirmed", never "Free".</p>
                            </div>
                            {text('adult_usd', 'Adult price (dollars)', { inputMode: 'decimal' })}
                        </div>
                        {data.admission.map((row, i) => (
                            <div key={i} className="grid gap-3 rounded-lg border p-3 sm:grid-cols-[1fr_7rem_1fr_auto]">
                                <Field
                                    id={`admission-who-${i}`}
                                    label="Who"
                                    value={row.who}
                                    error={rowError(`admission.${i}.who`)}
                                    onChange={(v) =>
                                        setData(
                                            'admission',
                                            data.admission.map((r, j) => (j === i ? { ...r, who: v } : r)),
                                        )
                                    }
                                />
                                <Field
                                    id={`admission-usd-${i}`}
                                    label="Dollars"
                                    inputMode="decimal"
                                    value={row.usd}
                                    error={rowError(`admission.${i}.usd`)}
                                    onChange={(v) =>
                                        setData(
                                            'admission',
                                            data.admission.map((r, j) => (j === i ? { ...r, usd: v } : r)),
                                        )
                                    }
                                />
                                <Field
                                    id={`admission-note-${i}`}
                                    label="Note"
                                    value={row.note}
                                    error={rowError(`admission.${i}.note`)}
                                    onChange={(v) =>
                                        setData(
                                            'admission',
                                            data.admission.map((r, j) => (j === i ? { ...r, note: v } : r)),
                                        )
                                    }
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="self-end"
                                    onClick={() =>
                                        setData(
                                            'admission',
                                            data.admission.filter((_, j) => j !== i),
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
                            onClick={() => setData('admission', [...data.admission, { who: '', usd: '', note: '' }])}
                        >
                            Add an admission price
                        </Button>
                    </FormSection>

                    <FormSection title="Notes for a visitor">
                        {text('visit_notes', 'Notes', {
                            rows: 5,
                            help: 'Shown under "Notes for your visit", labeled as research of published sources.',
                        })}
                        {data.extras.map((row, i) => (
                            <div key={i} className="grid gap-3 rounded-lg border p-3">
                                <Field
                                    id={`extra-label-${i}`}
                                    label="Heading"
                                    value={row.label}
                                    error={rowError(`extras.${i}.label`)}
                                    onChange={(v) =>
                                        setData(
                                            'extras',
                                            data.extras.map((r, j) => (j === i ? { ...r, label: v } : r)),
                                        )
                                    }
                                />
                                <Field
                                    id={`extra-text-${i}`}
                                    label="Text"
                                    rows={2}
                                    value={row.text}
                                    error={rowError(`extras.${i}.text`)}
                                    onChange={(v) =>
                                        setData(
                                            'extras',
                                            data.extras.map((r, j) => (j === i ? { ...r, text: v } : r)),
                                        )
                                    }
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="w-fit"
                                    onClick={() =>
                                        setData(
                                            'extras',
                                            data.extras.filter((_, j) => j !== i),
                                        )
                                    }
                                >
                                    Remove this note
                                </Button>
                            </div>
                        ))}
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="w-fit"
                            onClick={() => setData('extras', [...data.extras, { label: '', text: '' }])}
                        >
                            Add a note with a heading
                        </Button>
                    </FormSection>

                    <FormSection title="Where it comes from">
                        {data.sources.map((row, i) => (
                            <div key={i} className="grid gap-3 rounded-lg border p-3 sm:grid-cols-[1fr_1fr_auto]">
                                <Field
                                    id={`source-label-${i}`}
                                    label="Name"
                                    value={row.label}
                                    error={rowError(`sources.${i}.label`)}
                                    onChange={(v) =>
                                        setData(
                                            'sources',
                                            data.sources.map((r, j) => (j === i ? { ...r, label: v } : r)),
                                        )
                                    }
                                />
                                <Field
                                    id={`source-url-${i}`}
                                    label="Web address"
                                    inputMode="url"
                                    value={row.url}
                                    error={rowError(`sources.${i}.url`)}
                                    onChange={(v) =>
                                        setData(
                                            'sources',
                                            data.sources.map((r, j) => (j === i ? { ...r, url: v } : r)),
                                        )
                                    }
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
                        <Tick
                            id="needs_check"
                            label="Details not confirmed (the card and page say so)"
                            checked={data.needs_check}
                            onChange={(v) => setData('needs_check', v)}
                        />
                        {text('checked_on', 'Researched or checked on', { type: 'date' })}
                    </FormSection>

                    <FormSection
                        title="Map point"
                        collapsible
                        errors={errors}
                        open={data.latitude !== '' || errors.latitude !== undefined || errors.longitude !== undefined}
                        summary={museum ? (museum.onMap ? 'On the map' : 'Not on the map') : 'Optional'}
                    >
                        <p className="text-muted-foreground text-sm">
                            {museum && data.latitude !== ''
                                ? `The point is ${POINT_SOURCES[museum.coordinateSource] ?? 'of unknown origin'}. `
                                : 'There is no point yet. '}
                            Leave both boxes empty to have the point looked up from the street address when you save. A point is shown on the public
                            map only for a place a visitor can walk into.
                        </p>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {text('latitude', 'Latitude', { inputMode: 'decimal' })}
                            {text('longitude', 'Longitude', { inputMode: 'decimal' })}
                        </div>
                    </FormSection>

                    <PrivateNotes
                        value={data.internal_notes}
                        onChange={(v) => setData('internal_notes', v)}
                        error={errors.internal_notes}
                        notes={review.notes}
                    />

                    {museum && Object.keys(museum.research).length > 0 && (
                        <FormSection title="The research record" description="Read only. Never shown to the public.">
                            <dl className="grid gap-1 text-sm">
                                {Object.entries(museum.research).map(([key, value]) => (
                                    <div key={key} className="grid gap-0.5 sm:grid-cols-[12rem_1fr]">
                                        <dt className="text-muted-foreground">{key.replace(/_/g, ' ')}</dt>
                                        <dd className="break-words">{typeof value === 'string' ? value : JSON.stringify(value)}</dd>
                                    </div>
                                ))}
                            </dl>
                        </FormSection>
                    )}

                    <SaveBar problem={Object.keys(errors).length > 0 ? 'Not saved. Correct the answers marked above.' : undefined}>
                        <Button type="submit" disabled={processing}>
                            {museum ? 'Save' : 'Add the museum'}
                        </Button>
                    </SaveBar>
                </form>

                {museum ? (
                    <PictureEditor pictures={pictures} museumId={museum.id} />
                ) : (
                    <p className="text-muted-foreground text-sm">Pictures can be added after the museum is saved.</p>
                )}

                {museum && <HistoryPanel history={history ?? []} />}
            </div>
        </AppLayout>
    );
}
