import { Field, selectClass, Tick } from '@/components/arts/shared';
import { HistoryPanel } from '@/components/collections/history-panel';
import { PrivateNotes } from '@/components/collections/private-notes';
import { ReviewPanel } from '@/components/collections/review-panel';
import { Flash } from '@/components/groups/flash';
import { FormSection, SaveBar } from '@/components/layout/form-section';
import { PageHeader } from '@/components/layout/page';
import { Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type HistoryLine, type ReviewProps } from '@/lib/collections';
import { toggleId, type HelpOptions, type HelpRecord, type HelpValues } from '@/lib/find-help-admin';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

type TextKey = { [K in keyof HelpValues]: HelpValues[K] extends string ? K : never }[keyof HelpValues];

const EVIDENCE: Record<string, Record<string, string>> = {
    source: { returned: 'The source page loaded.', failed: 'The source page did not load.', not_checked: 'The source page was not checked.' },
    link: { returned: 'The provider link loaded.', failed: 'The provider link did not load.', not_checked: 'The provider link was not checked.' },
    phone: { match: 'The phone number appears in the source text.', no_match: 'The phone number does not appear in the source text.' },
    address: { match: 'The street address appears in the source text.', no_match: 'The street address does not appear in the source text.' },
};

export default function FindHelpAdminEdit({
    resource,
    values,
    options,
    review,
    history,
}: {
    resource: HelpRecord | null;
    values: HelpValues;
    options: HelpOptions;
    review: ReviewProps;
    history?: HistoryLine[];
}) {
    const form = useForm<HelpValues>({ ...values, version: resource?.version ?? '' });
    const { data, setData, processing } = form;
    const errors = form.errors as Record<string, string>;

    const save = (e: FormEvent) => {
        e.preventDefault();
        if (resource) form.put(route('findhelp.manage.update', resource.id), { preserveState: 'errors' });
        else form.post(route('findhelp.manage.store'), { preserveState: 'errors' });
    };

    const text = (key: TextKey, label: string, extra: { rows?: number; help?: string; type?: string } = {}) => (
        <Field id={key} label={label} value={data[key]} onChange={(v) => setData(key, v)} error={errors[key]} {...extra} />
    );

    const choose = (
        key: 'type' | 'scope' | 'status' | 'priority' | 'confirmed_method',
        label: string,
        choices: Record<string, string>,
        help?: string,
        blank?: string,
    ) => (
        <div className="grid gap-2">
            <Label htmlFor={key}>{label}</Label>
            <select id={key} className={selectClass} value={data[key]} onChange={(e) => setData(key, e.target.value)}>
                {blank !== undefined && <option value="">{blank}</option>}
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

    const title = resource ? resource.name : 'Add a record';
    const found = resource ? Object.entries(resource.evidence).filter(([, v]) => v) : [];
    const categoryError = errors.categories ?? Object.entries(errors).find(([k]) => k.startsWith('categories.'))?.[1];

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Find Help', href: '/manage/find-help' },
                { title, href: resource ? `/manage/find-help/${resource.id}` : '/manage/find-help/create' },
            ]}
        >
            <Head title={title} />
            <div className="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
                <PageHeader title={title}>
                    {resource?.onPage && (
                        <Button type="button" size="sm" variant="outline" asChild>
                            <a href={route('findhelp.show', resource.slug)} target="_blank" rel="noopener">
                                View the page
                            </a>
                        </Button>
                    )}
                    {resource && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => router.post(route('findhelp.manage.checked', resource.id), {}, { preserveState: 'errors' })}
                        >
                            Mark as checked today
                        </Button>
                    )}
                </PageHeader>
                <Flash />
                {resource?.saved && <p className="text-muted-foreground text-sm">{resource.saved}</p>}
                {resource ? (
                    <p className="text-muted-foreground text-xs">
                        Record {resource.source_id}.{' '}
                        {resource.onPage ? `On the page now: /find-help/${resource.slug}.` : 'Not on the public page now.'}
                        {resource.confirmed_by ? ` Confirmation recorded by ${resource.confirmed_by}.` : ''}
                    </p>
                ) : (
                    <p className="text-muted-foreground text-xs">
                        A new record starts In progress and is not on the page. Fill it in, then mark it Complete so an administrator can review it.
                    </p>
                )}

                {resource && <ReviewPanel review={review} record={resource} routeName="findhelp.manage.review" />}

                <form onSubmit={save} className="flex flex-col gap-6">
                    <FormSection title="Who it is">
                        {text('name', 'Name')}
                        {text('organization', 'Organization')}
                        <div className="grid gap-3 sm:grid-cols-2">
                            {choose('type', 'What it is', options.types)}
                            {choose('scope', 'How wide it reaches', options.scopes)}
                        </div>
                        <fieldset className="grid gap-2">
                            <legend className="text-sm font-medium">Areas it serves</legend>
                            <div className="grid gap-1 sm:grid-cols-2">
                                {Object.entries(options.areas).map(([id, name]) => (
                                    <Tick
                                        key={id}
                                        id={`area-${id}`}
                                        label={name}
                                        checked={data.areas.includes(id)}
                                        onChange={(v) => setData('areas', toggleId(data.areas, id, v))}
                                    />
                                ))}
                            </div>
                            {errors.areas && <p className="text-destructive text-sm">{errors.areas}</p>}
                        </fieldset>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {choose('priority', 'Priority to confirm', options.priorities)}
                            <div className="self-end">
                                <Tick
                                    id="urgent"
                                    label="Show in the urgent block at the top of the page"
                                    checked={data.urgent}
                                    onChange={(v) => setData('urgent', v)}
                                />
                            </div>
                        </div>
                    </FormSection>

                    <FormSection title="Kinds of help" description="The needs a visitor can pick. Choose every kind that fits.">
                        {options.needs.map((need) => (
                            <fieldset key={need.id} className="grid gap-1">
                                <legend className="text-sm font-medium">{need.label}</legend>
                                <div className="grid gap-1 sm:grid-cols-2">
                                    <Tick
                                        id={`cat-${need.id}`}
                                        label={`${need.label}, in general`}
                                        checked={data.categories.includes(need.id)}
                                        onChange={(v) => setData('categories', toggleId(data.categories, need.id, v))}
                                    />
                                    {need.children.map((kind) => (
                                        <Tick
                                            key={kind.id}
                                            id={`cat-${kind.id}`}
                                            label={kind.label}
                                            checked={data.categories.includes(kind.id)}
                                            onChange={(v) => setData('categories', toggleId(data.categories, kind.id, v))}
                                        />
                                    ))}
                                </div>
                            </fieldset>
                        ))}
                        {categoryError && <p className="text-destructive text-sm">{categoryError}</p>}
                    </FormSection>

                    <FormSection title="About">
                        {text('description', 'What it offers', {
                            rows: 3,
                            help: 'One or two sentences, up to 1,000 characters. Do not say a service is free unless the cost box says so.',
                        })}
                        {text('intake', 'How to start', { rows: 2 })}
                        {text('eligibility', 'Who it is for', { rows: 2 })}
                        <div className="grid gap-3 sm:grid-cols-2">
                            {text('cost', 'Cost', { help: 'Only what the provider publishes.' })}
                            {text('languages', 'Languages')}
                        </div>
                        {text('hours', 'Listed hours', {
                            rows: 2,
                            help: 'As the provider lists them. They may describe an office or a distribution.',
                        })}
                        {text('audience', 'Listed for', {
                            help: 'Groups the provider names, separated by commas, such as older adults, veterans. Not an eligibility rule.',
                        })}
                    </FormSection>

                    <FormSection title="Contact">
                        {text('phone', 'Phone', { help: 'Check whether it reaches intake or only an office.' })}
                        <div className="grid gap-3 sm:grid-cols-2">
                            {text('email', 'Email')}
                            <div className="self-end">
                                <Tick
                                    id="show_email"
                                    label="Show the email on the public page"
                                    checked={data.show_email}
                                    onChange={(v) => setData('show_email', v)}
                                />
                            </div>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {text('address', 'Street address')}
                            <div className="self-end">
                                <Tick
                                    id="show_address"
                                    label="Show the address on the public page"
                                    checked={data.show_address}
                                    onChange={(v) => setData('show_address', v)}
                                />
                            </div>
                        </div>
                        <p className="text-muted-foreground text-xs">
                            Untick an email that names a person, or an address you cannot confirm is the provider&rsquo;s own office. A record with a
                            shelter or a survivor service should be asked about before its address is confirmed.
                        </p>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {text('cta_url', 'Provider web address')}
                            <div className="self-end">
                                <Tick
                                    id="cta_directory"
                                    label="This link is a directory of other providers"
                                    checked={data.cta_directory}
                                    onChange={(v) => setData('cta_directory', v)}
                                />
                            </div>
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
                        {text('checked_on', 'Last looked at', { type: 'date' })}
                        {found.length > 0 && (
                            <div className="text-sm">
                                <p className="font-medium">What the research&rsquo;s lookup found (read only)</p>
                                <ul className="text-muted-foreground mt-1 list-disc pl-5">
                                    {found.map(([k, v]) => (
                                        <li key={k}>{EVIDENCE[k]?.[v] ?? `${k}: ${v}`}</li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </FormSection>

                    <Panel tone="tools" title="Confirmation and status">
                        <div className="grid gap-4">
                            {choose(
                                'status',
                                'Status',
                                options.statuses,
                                'Confirmed needs the date and the way below. Only confirmed records show on the page once the site is public.',
                            )}
                            <div className="grid gap-3 sm:grid-cols-2">
                                {text('confirmed_on', 'Confirmed with the provider on', { type: 'date' })}
                                {choose('confirmed_method', 'How it was confirmed', options.methods, undefined, 'Not confirmed')}
                            </div>
                            {text('closed_until', 'Closed until', { type: 'date', help: 'For a record closed for a time.' })}
                        </div>
                    </Panel>

                    <PrivateNotes
                        value={data.internal_notes}
                        onChange={(v) => setData('internal_notes', v)}
                        error={errors.internal_notes}
                        notes={review.notes}
                    />

                    <FormSection
                        title="The research notes and related records"
                        description="Read only."
                        collapsible
                        errors={errors}
                        open={false}
                        summary="The research notes and related records"
                    >
                        {resource?.editorial_note && (
                            <div className="text-sm">
                                <p className="font-medium">The research notes (read only)</p>
                                <p className="text-muted-foreground mt-1 break-words whitespace-pre-line">{resource.editorial_note}</p>
                            </div>
                        )}
                        {resource && resource.related.length > 0 && (
                            <div className="text-sm">
                                <p className="font-medium">Records the research says may be the same or related</p>
                                <ul className="mt-1 list-disc pl-5">
                                    {resource.related.map((r) => (
                                        <li key={r.source_id}>
                                            {r.id ? (
                                                <Link href={route('findhelp.manage.edit', r.id)} className="underline underline-offset-4">
                                                    {r.name}
                                                </Link>
                                            ) : (
                                                r.name
                                            )}{' '}
                                            ({r.source_id}): <span className="text-muted-foreground">{r.reason}</span>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </FormSection>

                    <SaveBar problem={Object.keys(errors).length > 0 ? 'Not saved. Correct the answers marked above.' : undefined}>
                        <Button type="submit" disabled={processing}>
                            {resource ? 'Save' : 'Add the record'}
                        </Button>
                    </SaveBar>
                </form>

                {resource && <HistoryPanel history={history ?? []} />}
            </div>
        </AppLayout>
    );
}
