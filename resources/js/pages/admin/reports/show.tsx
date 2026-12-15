import { ConfirmDialog } from '@/components/confirm-dialog';
import { Flash } from '@/components/groups/flash';
import { PageBody, PageHeader } from '@/components/layout/page';
import { DangerZone, Inset, Panel, Row } from '@/components/layout/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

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

type Action = 'suspend' | 'remove' | 'ban' | 'archive' | 'remove_post' | 'remove_message' | 'remove_picture' | 'clear_profile';

/** What each action is called and what it does. Those that can be undone come first. */
const ACTIONS: Record<Action, { label: string; does: string }> = {
    suspend: {
        label: 'Suspend their account',
        does: 'They are signed out and cannot sign in until it is lifted under Users. Nothing of theirs is deleted. The note above is kept with the account as the reason.',
    },
    remove: { label: 'Remove from the group', does: 'Their membership of the group ends. They can appeal, or be invited again.' },
    ban: {
        label: 'Ban from the group',
        does: 'Their membership ends and they cannot join again until the ban is lifted on the group’s Members page. They can appeal.',
    },
    archive: {
        label: 'Archive the group',
        does: 'Members can read it but not post. An administrator can change the status back under Manage groups.',
    },
    remove_post: { label: 'Remove the post or photo', does: 'It is no longer shown. Its author can appeal.' },
    remove_message: {
        label: 'Remove the message',
        does: 'It can no longer be read, and email of it not yet sent is dropped. It cannot be put back.',
    },
    remove_picture: {
        label: 'Remove the event’s picture',
        does: 'The picture is taken off this event and its later dates. It cannot be put back.',
    },
    clear_profile: { label: 'Remove their picture and description', does: 'Both are taken off their profile. They cannot be put back here.' },
};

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
    const [asking, setAsking] = useState<Action | null>(null);
    const can: Record<Action, boolean> = {
        suspend: canSuspend,
        remove: canRemove,
        ban: canRemove,
        archive: canArchive,
        remove_post: canRemovePost,
        remove_message: canRemoveMessage,
        remove_picture: canRemovePicture,
        clear_profile: canClearProfile,
    };
    const actions = (Object.keys(ACTIONS) as Action[]).filter((action) => can[action]);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Reports', href: '/admin/reports' },
        { title: `Report ${report.id}`, href: `/admin/reports/${report.id}` },
    ];

    // The status box starts again from what was stored: an action changes it on the server.
    const send = (action: Action | '') => {
        form.transform((data) => ({ ...data, action }));
        form.put(route('admin.reports.update', report.id), {
            preserveScroll: true,
            onSuccess: (page) => form.setData({ status: (page.props.report as ShowProps['report']).status, note: '', action: '' }),
        });
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        send('');
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Report ${report.id}`} />
            <PageBody>
                <Flash />
                <PageHeader
                    title={report.category}
                    facts={report.made}
                    badge={
                        <>
                            {report.urgent && <Badge variant="destructive">Urgent</Badge>}
                            <Badge variant="outline">{statuses[report.status] ?? report.status}</Badge>
                        </>
                    }
                />

                <Panel title="The report" description={report.about}>
                    <dl className="grid gap-x-4 gap-y-2 text-sm sm:grid-cols-[9rem_minmax(0,1fr)]">
                        <dt className="text-muted-foreground">Reported by</dt>
                        <dd className="break-words">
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
                                <dd className="break-words">{person(report.subject)}</dd>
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
                        <dd className="break-words whitespace-pre-line">{report.description ?? 'Nothing'}</dd>
                    </dl>
                </Panel>

                <Panel title="As it was when reported">
                    <div className="flex flex-col gap-3">
                        {picture && <img src={picture} alt="The reported photo" className="max-h-96 self-start rounded-md" />}
                        <Inset>
                            <dl className="grid gap-x-4 gap-y-2 text-sm sm:grid-cols-[9rem_minmax(0,1fr)]">
                                {report.snapshot.map((row) => (
                                    <div key={row.label} className="contents">
                                        <dt className="text-muted-foreground">{row.label}</dt>
                                        <dd className="break-words whitespace-pre-line">
                                            {row.value.startsWith('/storage/profiles/') || row.value.startsWith('/storage/group-events/') ? (
                                                <img
                                                    src={row.value}
                                                    alt="The picture as it was when reported"
                                                    className="size-32 rounded-md object-cover"
                                                />
                                            ) : (
                                                row.value
                                            )}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        </Inset>
                    </div>
                </Panel>

                <Panel title="Status and note">
                    <form onSubmit={submit} className="flex flex-col gap-3">
                        <div className="grid gap-2 sm:max-w-60">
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
                            <Label htmlFor="report-note">Note</Label>
                            <textarea
                                id="report-note"
                                rows={3}
                                maxLength={1000}
                                className="border-input bg-card rounded-md border px-3 py-2 text-sm"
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
                </Panel>

                {history.length > 0 && (
                    <Panel title="History">
                        <ul className="flex flex-col gap-1 text-sm">
                            {history.map((entry) => (
                                <li key={entry.id} className="break-words">
                                    <span className="text-muted-foreground">{entry.when}</span> {entry.who ?? 'Someone'}: {entry.what}
                                    {entry.note ? `. ${entry.note}` : ''}
                                </li>
                            ))}
                        </ul>
                    </Panel>
                )}

                {actions.length > 0 && (
                    <DangerZone title="Act on this report" description="Each asks you to confirm, marks the report as acted on and keeps your note.">
                        {actions.map((action) => (
                            <Row key={action} title={ACTIONS[action].label} description={ACTIONS[action].does}>
                                <Button type="button" variant="destructiveOutline" disabled={form.processing} onClick={() => setAsking(action)}>
                                    {ACTIONS[action].label}
                                </Button>
                            </Row>
                        ))}
                    </DangerZone>
                )}
            </PageBody>

            <ConfirmDialog
                open={asking !== null}
                title={asking ? `${ACTIONS[asking].label}?` : ''}
                description={asking ? ACTIONS[asking].does : ''}
                confirmLabel={asking ? ACTIONS[asking].label : 'Confirm'}
                destructive
                onConfirm={() => {
                    if (asking) send(asking);
                    setAsking(null);
                }}
                onCancel={() => setAsking(null)}
            />
        </AppLayout>
    );
}
