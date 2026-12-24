import { Field, selectClass } from '@/components/arts/shared';
import { HistoryPanel } from '@/components/collections/history-panel';
import { PrivateNotes } from '@/components/collections/private-notes';
import { ReviewPanel } from '@/components/collections/review-panel';
import { Flash } from '@/components/groups/flash';
import { FormSection, SaveBar } from '@/components/layout/form-section';
import { PageHeader } from '@/components/layout/page';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type HistoryLine, type ReviewProps } from '@/lib/collections';
import { type GuideOptions, type GuideRecord, type GuideValues } from '@/lib/lead-a-group-admin';
import { Head, router, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

type TextKey = 'title' | 'summary' | 'body' | 'reviewed_on' | 'internal_notes';

export default function LeadAGroupAdminEdit({
    guide,
    values,
    options,
    review,
    history,
}: {
    guide: GuideRecord | null;
    values: GuideValues;
    options: GuideOptions;
    review: ReviewProps;
    history?: HistoryLine[];
}) {
    const form = useForm<GuideValues>({ ...values, version: guide?.version ?? '' });
    const { data, setData, processing } = form;
    const errors = form.errors as Record<string, string>;

    const save = (e: FormEvent) => {
        e.preventDefault();
        if (guide) form.put(route('lead.manage.update', guide.id), { preserveState: 'errors' });
        else form.post(route('lead.manage.store'), { preserveState: 'errors' });
    };

    const text = (key: TextKey, label: string, extra: { rows?: number; help?: string; type?: string } = {}) => (
        <Field id={key} label={label} value={data[key]} onChange={(v) => setData(key, v)} error={errors[key]} {...extra} />
    );

    const choose = (key: 'stage' | 'tool' | 'status', label: string, choices: Record<string, string>, help?: string, blank?: string) => (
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

    const title = guide ? guide.title : 'Add a guide';

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Lead a Group', href: '/manage/lead-a-group' },
                { title, href: guide ? `/manage/lead-a-group/${guide.id}` : '/manage/lead-a-group/create' },
            ]}
        >
            <Head title={title} />
            <div className="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
                <PageHeader title={title}>
                    {guide?.onPage && (
                        <Button type="button" size="sm" variant="outline" asChild>
                            <a href={route('lead.show', guide.slug)} target="_blank" rel="noopener">
                                View the page
                            </a>
                        </Button>
                    )}
                    {guide && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => router.post(route('lead.manage.checked', guide.id), {}, { preserveState: 'errors' })}
                        >
                            Mark as checked today
                        </Button>
                    )}
                </PageHeader>
                <Flash />
                {guide?.saved && <p className="text-muted-foreground text-sm">{guide.saved}</p>}
                {guide ? (
                    <p className="text-muted-foreground text-xs">
                        {guide.onPage ? `On the page now: /lead-a-group/${guide.slug}.` : 'Not on the public page now.'}
                        {guide.reviewed_by ? ` Review recorded by ${guide.reviewed_by}.` : ''}
                    </p>
                ) : (
                    <p className="text-muted-foreground text-xs">
                        A new record starts In progress and is not on the page. Fill it in, then mark it Complete so an administrator can review it.
                    </p>
                )}

                {guide && <ReviewPanel review={review} record={guide} routeName="lead.manage.review" />}

                <form onSubmit={save} className="flex flex-col gap-6">
                    <FormSection title="The guide">
                        {text('title', 'Title')}
                        {text('summary', 'Summary for the list', { rows: 2, help: 'One or two sentences, up to 400 characters.' })}
                        <div className="grid gap-3 sm:grid-cols-2">
                            {choose('stage', 'Stage of a group’s life', options.stages)}
                            <div className="grid gap-2">
                                <Label htmlFor="position">Order within the stage</Label>
                                <input
                                    id="position"
                                    type="number"
                                    min={0}
                                    max={99}
                                    className={selectClass}
                                    value={data.position}
                                    onChange={(e) => setData('position', Number(e.target.value))}
                                />
                                {errors.position && <p className="text-destructive text-sm">{errors.position}</p>}
                            </div>
                        </div>
                        {choose('tool', 'Checklist under the text', options.tools, 'The ticks stay in the visitor’s browser.', 'None')}
                        {text('body', 'Text', {
                            rows: 22,
                            help: 'Markdown: ## for a heading, - for a list, [words](/page) for a link to a page on this site. Do not start with a title; the page shows it.',
                        })}
                    </FormSection>

                    <FormSection title="Review and visibility">
                        {choose(
                            'status',
                            'Status',
                            options.statuses,
                            'Mark a guide Reviewed only after you have read it and checked the facts it states about this site.',
                        )}
                        {text('reviewed_on', 'Date of the review', { type: 'date' })}
                    </FormSection>
                    <PrivateNotes
                        value={data.internal_notes}
                        onChange={(v) => setData('internal_notes', v)}
                        error={errors.internal_notes}
                        notes={review.notes}
                    />

                    <SaveBar problem={Object.keys(errors).length > 0 ? 'Not saved. Correct the answers marked above.' : undefined}>
                        <Button type="submit" disabled={processing}>
                            {guide ? 'Save' : 'Add the guide'}
                        </Button>
                    </SaveBar>
                </form>

                {guide && <HistoryPanel history={history ?? []} />}
            </div>
        </AppLayout>
    );
}
