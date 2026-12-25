import { Field, selectClass } from '@/components/arts/shared';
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
import { type PictureRow } from '@/lib/museums-admin';
import type { OutingOptions, OutingParent, OutingRecord, OutingValues } from '@/lib/outdoors-admin';
import { OUTING_PICTURES } from '@/lib/place-pictures';
import { Head, router, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

type TextKey = { [K in keyof OutingValues]: OutingValues[K] extends string ? K : never }[keyof OutingValues];

export default function OutdoorsAdminEdit({
    outing,
    values,
    options,
    parents,
    review,
    history,
    pictures = [],
}: {
    outing: OutingRecord | null;
    values: OutingValues;
    options: OutingOptions;
    parents: OutingParent[];
    review: ReviewProps;
    history?: HistoryLine[];
    pictures?: PictureRow[];
}) {
    const form = useForm<OutingValues>({ ...values, version: outing?.version ?? '' });
    const { data, setData, processing } = form;
    const errors = form.errors as Record<string, string>;

    const save = (e: FormEvent) => {
        e.preventDefault();
        if (outing) form.put(route('outdoors.manage.update', outing.id), { preserveState: 'errors' });
        else form.post(route('outdoors.manage.store'), { preserveState: 'errors' });
    };

    const text = (
        key: TextKey,
        label: string,
        extra: { rows?: number; help?: string; type?: string; list?: string; inputMode?: 'decimal' | 'numeric' } = {},
    ) => <Field id={key} label={label} value={data[key]} onChange={(v) => setData(key, v)} error={errors[key]} {...extra} />;

    const choose = (key: 'reach' | 'access', label: string, choices: Record<string, string>) => (
        <div className="grid gap-2">
            <Label htmlFor={key}>{label}</Label>
            <select id={key} className={selectClass} value={data[key]} onChange={(e) => setData(key, e.target.value)}>
                {Object.entries(choices).map(([value, name]) => (
                    <option key={value} value={value}>
                        {name}
                    </option>
                ))}
            </select>
            {errors[key] && <p className="text-destructive text-sm">{errors[key]}</p>}
        </div>
    );

    const setSource = (i: number, part: 'label' | 'url', v: string) =>
        setData(
            'sources',
            data.sources.map((r, j) => (j === i ? { ...r, [part]: v } : r)),
        );

    const title = outing ? outing.name : 'Add a place';

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Outdoors', href: '/manage/outdoors' },
                { title, href: outing ? `/manage/outdoors/${outing.id}` : '/manage/outdoors/create' },
            ]}
        >
            <Head title={title} />
            <div className="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
                <PageHeader title={title}>
                    {outing?.onPage && (
                        <Button type="button" size="sm" variant="outline" asChild>
                            <a href={route('outdoors.show', outing.slug)} target="_blank" rel="noopener">
                                View the page
                            </a>
                        </Button>
                    )}
                    {outing && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => router.post(route('outdoors.manage.checked', outing.id), {}, { preserveState: 'errors' })}
                        >
                            Mark as checked today
                        </Button>
                    )}
                </PageHeader>
                <Flash />
                {outing?.saved && <p className="text-muted-foreground text-sm">{outing.saved}</p>}
                {outing ? (
                    <p className="text-muted-foreground text-xs">
                        Record {outing.source_id}.{' '}
                        {outing.parts > 0 ? `${outing.parts} ${outing.parts === 1 ? 'part is' : 'parts are'} shown inside it. ` : ''}
                        {outing.onPage ? `Page address: /outdoors/${outing.slug}.` : 'It is not on the public page.'}
                    </p>
                ) : (
                    <p className="text-muted-foreground text-xs">
                        A new record starts In progress and is not on the page. Fill it in, then mark it Complete so an administrator can review it.
                    </p>
                )}

                {outing && <ReviewPanel review={review} record={outing} routeName="outdoors.manage.review" />}

                <form onSubmit={save} className="flex flex-col gap-6">
                    <FormSection title="Who and where">
                        {text('name', 'Name')}
                        <div className="grid gap-3 sm:grid-cols-2">
                            {text('locality', 'Town or place', { list: 'outing-localities' })}
                            {text('kind', 'Kind of place', { list: 'outing-kinds', help: 'For example "Park" or "Trail".' })}
                        </div>
                        <datalist id="outing-localities">
                            {options.localities.map((c) => (
                                <option key={c} value={c} />
                            ))}
                        </datalist>
                        <datalist id="outing-kinds">
                            {options.kinds.map((c) => (
                                <option key={c} value={c} />
                            ))}
                        </datalist>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {text('region', 'Area (the filter on the page)', { list: 'outing-regions' })}
                            {choose('reach', 'Distance group', options.reach)}
                        </div>
                        <datalist id="outing-regions">
                            {options.regions.map((c) => (
                                <option key={c} value={c} />
                            ))}
                        </datalist>
                        <div className="grid gap-2">
                            <Label htmlFor="parent_id">Inside another place</Label>
                            <select
                                id="parent_id"
                                className={selectClass}
                                value={data.parent_id}
                                onChange={(e) => setData('parent_id', e.target.value)}
                            >
                                <option value="">None, a card of its own</option>
                                {parents.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name} ({p.locality})
                                    </option>
                                ))}
                            </select>
                            <p className="text-muted-foreground text-xs">
                                A trail, course or program inside a park is shown on the park's page and is not a card of its own.
                            </p>
                            {errors.parent_id && <p className="text-destructive text-sm">{errors.parent_id}</p>}
                        </div>
                        {text('activities', 'What people do here', {
                            rows: 3,
                            help: 'One activity on each line. Each is a choice in the Activity filter.',
                        })}
                    </FormSection>

                    <FormSection title="About">
                        {text('summary', 'Visitor wording', {
                            rows: 3,
                            help: 'One or two sentences in our own words, up to 500 characters. Until it is written the page shows the research note under "From our research".',
                        })}
                        {text('research_note', 'Research note', {
                            rows: 5,
                            help: 'Shown on the page under "From our research", not as the manager’s own statement.',
                        })}
                    </FormSection>

                    <FormSection title="Visiting">
                        {choose('access', 'Visiting status', options.access)}
                        <p className="text-muted-foreground text-xs">
                            None of these says a place is open today. A place on hold is never shown, even if it is not hidden.
                        </p>
                        {text('access_note', 'What to confirm before going', { rows: 3 })}
                        {text('access_detail', 'Access details', { rows: 3 })}
                        {text('how_to_participate', 'How to take part', { rows: 3 })}
                        {text('cost_note', 'Cost', { rows: 2 })}
                        {text('location_hint', 'Where to start', { help: 'An address or a short description, such as "Yates Road entrance".' })}
                        {text('map_search', 'Map search words', {
                            help: 'What the "Find on a map" link searches for, such as the name and town. Leave empty for no link.',
                        })}
                    </FormSection>

                    <FormSection
                        title="Length and effort"
                        collapsible
                        errors={errors}
                        open={data.miles !== '' || data.effort !== ''}
                        summary="For trails and routes"
                    >
                        <div className="grid gap-3 sm:grid-cols-2">
                            {text('miles', 'Length in miles', { inputMode: 'decimal' })}
                            {text('distance_basis', 'Length is for', { help: 'For example "loop" or "one way".' })}
                            {text('effort', 'Effort')}
                            {text('gain_ft', 'Climb in feet', { inputMode: 'numeric' })}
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
                            {outing ? 'Save' : 'Add the place'}
                        </Button>
                    </SaveBar>
                </form>

                {outing && <PictureEditor pictures={pictures} ownerId={outing.id} setup={OUTING_PICTURES} />}

                {outing && <HistoryPanel history={history ?? []} />}
            </div>
        </AppLayout>
    );
}
