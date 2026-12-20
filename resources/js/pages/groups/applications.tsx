import { Flash } from '@/components/groups/flash';
import { GroupFrame } from '@/components/groups/group-frame';
import { Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { send } from '@/editor/api';
import MemberLayout from '@/layouts/member-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface Request {
    id: number;
    name: string | null;
    sentAt: string;
    changedAt: string | null;
    note: string | null;
    rulesAgreed: boolean;
    answers: { question: string; answer: string }[];
    before: { status: 'left' | 'removed'; at: string | null } | null;
}

interface ApplicationsProps {
    slug: string;
    name: string;
    total: number;
    page: { current: number; last: number; from: number | null; to: number | null };
    /** Every waiting request, oldest first, so that a choice can reach past the page. */
    ids: number[];
    messageMost: number;
    batch: number;
    requests: Request[];
}

const day = (iso: string) => new Date(iso).toLocaleDateString('en-US', { dateStyle: 'long', timeZone: 'America/Los_Angeles' });

/**
 * The requests to join a group, oldest first, for those who decide on them. Any number can be chosen and decided
 * together: the screen sends them a batch at a time, one batch after another, and says how far it has come.
 */
export default function Applications({ slug, name, total, page, ids, messageMost, batch, requests }: ApplicationsProps) {
    const [chosen, setChosen] = useState<Set<number>>(new Set());
    const [message, setMessage] = useState('');
    const [working, setWorking] = useState<{ what: string; done: number; total: number } | null>(null);
    const [result, setResult] = useState<string | null>(null);
    const [failed, setFailed] = useState<string | null>(null);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: name, href: `/groups/${slug}` },
        { title: t('applications.breadcrumb'), href: `/groups/${slug}/applications` },
    ];
    const onPage = requests.map((request) => request.id);
    const pageChosen = onPage.length > 0 && onPage.every((id) => chosen.has(id));
    const everyChosen = chosen.size === ids.length && ids.length > 0;
    const busy = working !== null;

    const toggle = (id: number, on: boolean) => {
        const next = new Set(chosen);
        if (on) next.add(id);
        else next.delete(id);
        setChosen(next);
    };

    const decide = async (kind: 'approve' | 'decline') => {
        // In the order of the list, so that the oldest are decided first.
        const picked = ids.filter((id) => chosen.has(id));
        const what = t(kind === 'approve' ? 'applications.approved' : 'applications.declined');
        let done = 0;
        let skipped = 0;
        setResult(null);
        setFailed(null);
        setWorking({ what, done: 0, total: picked.length });
        try {
            for (let from = 0; from < picked.length; from += batch) {
                const slice = picked.slice(from, from + batch);
                const answer = await send<{ done: number; skipped: number }>(
                    'POST',
                    route(`groups.applications.${kind}`, slug),
                    kind === 'decline' ? { ids: slice, message } : { ids: slice },
                );
                done += answer.done;
                skipped += answer.skipped;
                setWorking({ what, done: from + slice.length, total: picked.length });
            }
        } catch (error) {
            setFailed(t('applications.failed', { done, total: picked.length, message: error instanceof Error ? error.message : '' }));
        }
        setResult(
            [t('applications.result', { what, done }), skipped > 0 ? t('applications.skipped', { count: skipped }) : ''].filter(Boolean).join(' '),
        );
        setWorking(null);
        setChosen(new Set());
        setMessage('');
        router.reload();
    };

    return (
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={t('applications.title', { group: name })} />
            <GroupFrame current="manage" above={<Flash />}>
                <Panel title={t('applications.breadcrumb')} description={t('applications.intro')}>
                    <div className="flex flex-col gap-4">
                        {result && (
                            <p role="status" className="text-sm">
                                {result}
                            </p>
                        )}
                        {failed && (
                            <p role="alert" className="text-destructive text-sm">
                                {failed}
                            </p>
                        )}
                        {working && (
                            <p role="status" aria-live="polite" className="text-sm font-medium">
                                {t('applications.working', { what: working.what, done: working.done, total: working.total })}
                            </p>
                        )}
                        {total === 0 && <p className="text-sm">{t('applications.none')}</p>}

                        {total > 0 && (
                            <div className="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                                <label className="flex items-center gap-2">
                                    <Checkbox
                                        checked={pageChosen}
                                        disabled={busy}
                                        onCheckedChange={(on) => {
                                            const next = new Set(chosen);
                                            onPage.forEach((id) => (on === true ? next.add(id) : next.delete(id)));
                                            setChosen(next);
                                        }}
                                    />
                                    {t('applications.selectPage', { count: onPage.length })}
                                </label>
                                {pageChosen && !everyChosen && total > onPage.length && (
                                    <button
                                        type="button"
                                        className="underline underline-offset-4"
                                        disabled={busy}
                                        onClick={() => setChosen(new Set(ids))}
                                    >
                                        {t('applications.selectAll', { count: total })}
                                    </button>
                                )}
                                {chosen.size > 0 && (
                                    <>
                                        <span aria-live="polite">{t('applications.selected', { count: chosen.size })}</span>
                                        <button
                                            type="button"
                                            className="underline underline-offset-4"
                                            disabled={busy}
                                            onClick={() => setChosen(new Set())}
                                        >
                                            {t('applications.clear')}
                                        </button>
                                    </>
                                )}
                            </div>
                        )}

                        {chosen.size > 0 && (
                            <div className="bg-muted flex flex-col gap-3 rounded-md p-3">
                                <div className="flex flex-col gap-1">
                                    <label htmlFor="decline-message" className="text-sm font-medium">
                                        {t('applications.messageLabel')}
                                    </label>
                                    <textarea
                                        id="decline-message"
                                        value={message}
                                        maxLength={messageMost}
                                        rows={2}
                                        disabled={busy}
                                        onChange={(event) => setMessage(event.target.value)}
                                        aria-describedby="decline-message-help"
                                        className="border-input bg-background rounded-md border px-3 py-2 text-sm"
                                    />
                                    <p id="decline-message-help" className="text-muted-foreground text-sm">
                                        {t('applications.messageHelp', { count: messageMost })}
                                    </p>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <Button size="sm" disabled={busy} onClick={() => decide('approve')}>
                                        {t('applications.approve')}
                                    </Button>
                                    <Button size="sm" variant="outline" disabled={busy} onClick={() => decide('decline')}>
                                        {t('applications.decline')}
                                    </Button>
                                </div>
                            </div>
                        )}

                        <ul className="divide-border divide-y">
                            {requests.map((request) => (
                                <li key={request.id} className="flex gap-3 py-4 text-sm first:pt-0 last:pb-0">
                                    <Checkbox
                                        className="mt-1"
                                        checked={chosen.has(request.id)}
                                        disabled={busy}
                                        aria-label={t('applications.pick', { name: request.name ?? '' })}
                                        onCheckedChange={(on) => toggle(request.id, on === true)}
                                    />
                                    <div className="flex min-w-0 flex-col gap-2">
                                        <p className="text-muted-foreground">
                                            <span className="text-foreground font-medium">{request.name}</span>
                                            {' · '}
                                            {t('applications.sent', { date: day(request.sentAt) })}
                                            {request.changedAt && ` · ${t('applications.changed', { date: day(request.changedAt) })}`}
                                        </p>
                                        {request.before && (
                                            <p>
                                                {t(request.before.status === 'left' ? 'applications.before.left' : 'applications.before.removed', {
                                                    date: request.before.at ? day(request.before.at) : '',
                                                })}
                                            </p>
                                        )}
                                        {request.note && (
                                            <div>
                                                <p className="text-muted-foreground">{t('applications.note')}</p>
                                                <p className="break-words whitespace-pre-line">{request.note}</p>
                                            </div>
                                        )}
                                        {request.answers.length > 0 && (
                                            <dl className="flex flex-col gap-1">
                                                {request.answers.map((answer, index) => (
                                                    <div key={index}>
                                                        <dt className="text-muted-foreground">{answer.question}</dt>
                                                        <dd className="break-words whitespace-pre-line">{answer.answer}</dd>
                                                    </div>
                                                ))}
                                            </dl>
                                        )}
                                        {request.rulesAgreed && <p className="text-muted-foreground">{t('applications.rules')}</p>}
                                    </div>
                                </li>
                            ))}
                        </ul>

                        {page.last > 1 && (
                            <nav
                                className="flex items-center justify-between gap-3 text-sm"
                                aria-label={t('applications.page', { current: page.current, last: page.last })}
                            >
                                {page.current > 1 ? (
                                    <Link
                                        className="underline underline-offset-4"
                                        href={`${route('groups.applications.index', slug)}?page=${page.current - 1}`}
                                    >
                                        {t('applications.previous')}
                                    </Link>
                                ) : (
                                    <span />
                                )}
                                <span>{t('applications.page', { current: page.current, last: page.last })}</span>
                                {page.current < page.last ? (
                                    <Link
                                        className="underline underline-offset-4"
                                        href={`${route('groups.applications.index', slug)}?page=${page.current + 1}`}
                                    >
                                        {t('applications.next')}
                                    </Link>
                                ) : (
                                    <span />
                                )}
                            </nav>
                        )}
                    </div>
                </Panel>
            </GroupFrame>
        </MemberLayout>
    );
}
