import { Flash } from '@/components/groups/flash';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

type Person = { name: string; email: string } | null;

interface ShowProps {
    report: {
        id: number;
        about: string;
        category: string;
        description: string | null;
        urgent: boolean;
        status: string;
        made: string;
        wantsContact: boolean;
        reporter: Person;
        /** Set where no account is on the report: a visitor, or an account since removed. */
        visitor: { email: string | null } | null;
        subject: Person;
        group: { name: string; slug: string; status: string } | null;
        snapshot: { label: string; value: string }[];
    };
    canRemove: boolean;
    canSuspend: boolean;
    canClearProfile: boolean;
    canRemoveMessage: boolean;
    canRemovePost: boolean;
    topicUrl: string | null;
    picture: string | null;
    eventUrl: string | null;
    canRemovePicture: boolean;
    canArchive: boolean;
    statuses: Record<string, string>;
    history: { id: number; what: string; note: string | null; who: string | null; when: string }[];
}

const person = (p: Person) => (p ? `${p.name} (${p.email})` : 'Account no longer exists');

export default function ShowReport({
    report,
    canRemove,
    canSuspend,
    canRemoveMessage,
    canRemovePost,
    topicUrl,
    picture,
    eventUrl,
    canRemovePicture,
    canClearProfile,
    canArchive,
    statuses,
    history,
}: ShowProps) {
    const form = useForm({ status: report.status, note: '', action: '' });

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Reports', href: '/admin/reports' },
        { title: `Report ${report.id}`, href: `/admin/reports/${report.id}` },
    ];

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((data) => ({ ...data, action: data.action === 'none' ? '' : data.action }));
        form.put(route('admin.reports.update', report.id), {
            preserveScroll: true,
            // The status box starts again from what was stored: an action changes it on the server.
            onSuccess: (page) => form.setData({ status: (page.props.report as ShowProps['report']).status, note: '', action: '' }),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Report ${report.id}`} />
            <div className="flex w-full max-w-3xl flex-col gap-6 p-4 text-sm">
                <Flash />
                <header className="flex flex-col gap-2">
                    <h1 className="flex flex-wrap items-center gap-2 text-xl font-semibold">
                        {report.urgent && <Badge variant="destructive">Urgent</Badge>}
                        {report.category}
                    </h1>
                    <p>{report.about}</p>
                    <p className="text-muted-foreground">{report.made}</p>
                </header>

                <dl className="grid gap-x-4 gap-y-2 sm:grid-cols-[9rem_minmax(0,1fr)]">
                    <dt className="text-muted-foreground">Reported by</dt>
                    <dd>
                        {report.visitor?.email
                            ? `A visitor (${report.visitor.email})`
                            : report.visitor
                              ? 'A visitor, or an account since removed'
                              : person(report.reporter)}
                        {report.wantsContact ? '. They may be contacted.' : '. They did not ask to be contacted.'}
                    </dd>
                    {report.subject && (
                        <>
                            <dt className="text-muted-foreground">About</dt>
                            <dd>{person(report.subject)}</dd>
                        </>
                    )}
                    <dt className="text-muted-foreground">Group</dt>
                    <dd>
                        {report.group ? (
                            <Link href={route('groups.show', report.group.slug)} className="underline underline-offset-4">
                                {report.group.name}
                            </Link>
                        ) : (
                            'No longer exists'
                        )}
                    </dd>
                    {eventUrl && (
                        <>
                            <dt className="text-muted-foreground">Event</dt>
                            <dd>
                                <Link href={eventUrl} className="underline underline-offset-4">
                                    Open the event
                                </Link>
                            </dd>
                        </>
                    )}
                    {topicUrl && (
                        <>
                            <dt className="text-muted-foreground">Conversation</dt>
                            <dd>
                                <Link href={topicUrl} className="underline underline-offset-4">
                                    Open the topic
                                </Link>
                            </dd>
                        </>
                    )}
                    <dt className="text-muted-foreground">What they wrote</dt>
                    <dd className="whitespace-pre-line">{report.description ?? 'Nothing'}</dd>
                </dl>

                <section className="flex flex-col gap-2">
                    <h2 className="text-base font-medium">As it was when reported</h2>
                    {picture && <img src={picture} alt="The reported photo" className="max-h-96 self-start rounded-md" />}
                    <dl className="border-sidebar-border/70 bg-muted/30 grid gap-x-4 gap-y-2 rounded-md border p-3 sm:grid-cols-[9rem_minmax(0,1fr)]">
                        {report.snapshot.map((row) => (
                            <div key={row.label} className="contents">
                                <dt className="text-muted-foreground">{row.label}</dt>
                                <dd className="whitespace-pre-line">
                                    {row.value.startsWith('/storage/profiles/') || row.value.startsWith('/storage/group-events/') ? (
                                        <img src={row.value} alt="The picture as it was when reported" className="size-32 rounded-md object-cover" />
                                    ) : (
                                        row.value
                                    )}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </section>

                <form onSubmit={submit} className="flex flex-col gap-3">
                    <h2 className="text-base font-medium">Respond</h2>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="report-status">Status</Label>
                            <Select value={form.data.status} onValueChange={(value) => form.setData('status', value)}>
                                <SelectTrigger id="report-status">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {Object.entries(statuses).map(([value, label]) => (
                                        <SelectItem key={value} value={value}>
                                            {label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="report-action">Action</Label>
                            <Select value={form.data.action || 'none'} onValueChange={(value) => form.setData('action', value)}>
                                <SelectTrigger id="report-action">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">None</SelectItem>
                                    {canRemove && <SelectItem value="remove">Remove from the group</SelectItem>}
                                    {canRemove && <SelectItem value="ban">Ban from the group</SelectItem>}
                                    {canSuspend && <SelectItem value="suspend">Suspend their account</SelectItem>}
                                    {canRemoveMessage && <SelectItem value="remove_message">Remove the message</SelectItem>}
                                    {canRemovePost && <SelectItem value="remove_post">Remove the post or photo</SelectItem>}
                                    {canRemovePicture && <SelectItem value="remove_picture">Remove the event’s picture</SelectItem>}
                                    {canClearProfile && <SelectItem value="clear_profile">Remove their picture and description</SelectItem>}
                                    {canArchive && <SelectItem value="archive">Archive the group</SelectItem>}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="report-note">Note</Label>
                        <textarea
                            id="report-note"
                            rows={3}
                            maxLength={1000}
                            className="border-input bg-background rounded-md border px-3 py-2 text-sm"
                            value={form.data.note}
                            onChange={(e) => form.setData('note', e.target.value)}
                        />
                    </div>
                    <div>
                        <Button type="submit" disabled={form.processing}>
                            Save
                        </Button>
                    </div>
                </form>

                {history.length > 0 && (
                    <section className="flex flex-col gap-2">
                        <h2 className="text-base font-medium">History</h2>
                        <ul className="flex flex-col gap-1">
                            {history.map((entry) => (
                                <li key={entry.id}>
                                    <span className="text-muted-foreground">{entry.when}</span> {entry.who ?? 'Someone'}: {entry.what}
                                    {entry.note ? `. ${entry.note}` : ''}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
