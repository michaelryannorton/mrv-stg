import { Flash } from '@/components/arts/shared';
import { HolidayFields } from '@/components/holiday/fields';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { toValues, type HolidayOptions } from '@/lib/mrv/holiday-form';
import { Head, router, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Submission {
    id: number;
    kind: 'display' | 'event' | 'change' | 'question';
    status: 'waiting' | 'published' | 'closed';
    contact_name: string;
    contact_email: string;
    data: Record<string, unknown>;
    latitude: number | null;
    longitude: number | null;
}

const STATUS = { waiting: 'Waiting', published: 'Published', closed: 'Closed' } as const;

export default function HolidayReviewEdit({ submission, options }: { submission: Submission; options: HolidayOptions }) {
    const listing = submission.kind === 'display' || submission.kind === 'event';
    const values = toValues(submission.data);
    const { data, setData, put, post, processing, errors } = useForm({
        ...values,
        latitude: submission.latitude === null ? '' : String(submission.latitude),
        longitude: submission.longitude === null ? '' : String(submission.longitude),
    });

    const save = (e: FormEvent) => {
        e.preventDefault();
        put(route('holiday.manage.update', submission.id), { preserveScroll: true });
    };
    const publish = () => post(route('holiday.manage.publish', submission.id));
    const close = () => router.post(route('holiday.manage.close', submission.id));
    const remove = () => {
        if (window.confirm('Delete this for good? It cannot be undone.')) router.delete(route('holiday.manage.destroy', submission.id));
    };

    const closeLabel = !listing ? 'Mark as done' : submission.status === 'published' ? 'Take off the map' : 'Decline';
    const text = (key: string) => String(submission.data[key] ?? '');

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Holiday Lights', href: '/manage/holiday' },
                { title: options.kinds[submission.kind], href: `/manage/holiday/${submission.id}` },
            ]}
        >
            <Head title="Holiday Lights submission" />
            <div className="holiday-review mx-auto flex w-full max-w-3xl flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-xl font-semibold">{options.kinds[submission.kind]}</h1>
                    <Badge variant="secondary">{STATUS[submission.status]}</Badge>
                </div>
                <Flash />
                <p className="text-sm">
                    From {submission.contact_name},{' '}
                    <a className="underline" href={`mailto:${submission.contact_email}`}>
                        {submission.contact_email}
                    </a>
                    . Not shown to the public.
                </p>

                {listing ? (
                    <form onSubmit={save} className="flex flex-col gap-4">
                        <HolidayFields
                            kind={submission.kind}
                            options={options}
                            values={data}
                            errors={errors}
                            set={(key, value) => setData((current) => ({ ...current, [key]: value }))}
                        />
                        <section className="form-section">
                            <h2>Map pin</h2>
                            <p className="card-note">Leave both empty and publishing looks up the address.</p>
                            <div className="form-pair">
                                <div className="form-field">
                                    <Label htmlFor="latitude">Latitude</Label>
                                    <Input
                                        id="latitude"
                                        inputMode="decimal"
                                        value={data.latitude}
                                        onChange={(e) => setData('latitude', e.target.value)}
                                    />
                                    <InputError message={errors.latitude} />
                                </div>
                                <div className="form-field">
                                    <Label htmlFor="longitude">Longitude</Label>
                                    <Input
                                        id="longitude"
                                        inputMode="decimal"
                                        value={data.longitude}
                                        onChange={(e) => setData('longitude', e.target.value)}
                                    />
                                    <InputError message={errors.longitude} />
                                </div>
                            </div>
                        </section>
                        <div className="flex flex-wrap gap-2">
                            {submission.status !== 'published' && (
                                <Button type="button" onClick={publish} disabled={processing}>
                                    Publish
                                </Button>
                            )}
                            <Button type="submit" variant={submission.status === 'published' ? 'default' : 'outline'} disabled={processing}>
                                Save
                            </Button>
                        </div>
                    </form>
                ) : (
                    <dl className="grid gap-2 rounded-md border p-4 text-sm">
                        {submission.kind === 'change' && (
                            <>
                                <dt className="font-medium">Request</dt>
                                <dd>{options.changes[text('change_action')]}</dd>
                                <dt className="font-medium">Listing address</dt>
                                <dd>{[text('address'), text('town') === 'Other' ? text('town_other') : text('town'), text('state')].join(', ')}</dd>
                            </>
                        )}
                        <dt className="font-medium">Message</dt>
                        <dd className="break-words whitespace-pre-line">{text('message')}</dd>
                        {submission.kind === 'question' && (
                            <>
                                <dt className="font-medium">Wants a reply</dt>
                                <dd>{values.wants_reply ? 'Yes' : 'No'}</dd>
                            </>
                        )}
                    </dl>
                )}

                <div className="flex flex-wrap gap-2 border-t pt-4">
                    {submission.status !== 'closed' && (
                        <Button type="button" variant="outline" onClick={close}>
                            {closeLabel}
                        </Button>
                    )}
                    <Button type="button" variant="ghost" onClick={remove}>
                        Delete
                    </Button>
                </div>
            </div>
        </AppLayout>
    );
}
