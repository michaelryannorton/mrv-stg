import { ConfirmDialog } from '@/components/confirm-dialog';
import { ReportDialog } from '@/components/groups/report-dialog';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t, type MessageKey } from '@/lib/i18n';
import { classes } from '@/lib/mrv/classes';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

export interface Message {
    id: number;
    subject: string;
    body: string;
    author: string | null;
    made: string;
    delivery: { sent: number; waiting: number } | null;
    canRemove: boolean;
    pinned: boolean;
    canPin: boolean;
    canReport: boolean;
}

/** What the leaders wrote, newest first, as plain text. */
export function MessageList({ group, messages, categories }: { group: string; messages: Message[]; categories: Record<string, string> }) {
    const [reporting, setReporting] = useState<Message | null>(null);
    const [removing, setRemoving] = useState<Message | null>(null);

    return (
        <>
            <ul className="divide-border divide-y">
                {messages.map((message) => (
                    <li key={message.id} className="flex flex-col gap-1 py-3 first:pt-0 last:pb-0">
                        <h3 className="font-medium break-words">
                            {message.pinned && <span className="text-muted-foreground mr-2 text-xs font-normal">{t('message.pinned')}</span>}
                            {message.subject}
                        </h3>
                        <p className="text-muted-foreground text-xs">{[message.author, message.made].filter(Boolean).join(' · ')}</p>
                        <p className="text-sm break-words whitespace-pre-line">{message.body}</p>
                        {message.delivery && <p className="text-muted-foreground text-xs">{t('message.delivery', message.delivery)}</p>}
                        {(message.canReport || message.canRemove || message.canPin) && (
                            <div className="text-muted-foreground flex gap-3 text-xs">
                                {message.canPin && (
                                    <button
                                        type="button"
                                        className="underline underline-offset-4"
                                        onClick={() =>
                                            router.put(
                                                route('groups.messages.pin', [group, message.id]),
                                                { pinned: !message.pinned },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        {t(message.pinned ? 'message.unpin' : 'message.pin')}
                                        <span className="sr-only"> {message.subject}</span>
                                    </button>
                                )}
                                {message.canReport && (
                                    <button type="button" className="underline underline-offset-4" onClick={() => setReporting(message)}>
                                        {t('group.report')}
                                        <span className="sr-only"> {message.subject}</span>
                                    </button>
                                )}
                                {message.canRemove && (
                                    <button type="button" className="underline underline-offset-4" onClick={() => setRemoving(message)}>
                                        {t('message.remove')}
                                        <span className="sr-only"> {message.subject}</span>
                                    </button>
                                )}
                            </div>
                        )}
                    </li>
                ))}
            </ul>

            {reporting !== null && (
                <ReportDialog
                    title={t('message.reportTitle', { subject: reporting.subject })}
                    action={route('groups.messages.report', [group, reporting.id])}
                    categories={categories}
                    hides
                    onClose={() => setReporting(null)}
                />
            )}
            <ConfirmDialog
                open={removing !== null}
                title={t('message.removeTitle')}
                description={removing ? t('message.removeWarning', { subject: removing.subject }) : ''}
                confirmLabel={t('message.remove')}
                destructive
                onCancel={() => setRemoving(null)}
                onConfirm={() => {
                    if (removing) {
                        router.delete(route('groups.messages.destroy', [group, removing.id]), { preserveScroll: true });
                    }
                    setRemoving(null);
                }}
            />
        </>
    );
}

export interface ScheduledMessage {
    id: number;
    subject: string;
    body: string;
    author: string | null;
    when: string;
}

export interface CancelledMessage extends ScheduledMessage {
    cancelled: string;
    reason: string;
    canResume: boolean;
}

const cancelReasons: Record<string, MessageKey> = {
    author: 'message.cancelledAuthor',
    paused: 'message.cancelledPaused',
    cannot_go: 'message.cancelledCannotGo',
};

/** What leaders have put off to a later time: shown to them only, each with a way to cancel it. */
export function ScheduledList({
    group,
    messages,
    cancelled,
    putOff,
}: {
    group: string;
    messages: ScheduledMessage[];
    cancelled: CancelledMessage[];
    putOff: { from: string; to: string };
}) {
    const [cancelling, setCancelling] = useState<ScheduledMessage | null>(null);
    const [puttingBack, setPuttingBack] = useState<CancelledMessage | null>(null);
    const [clearing, setClearing] = useState<CancelledMessage | null>(null);
    const [sendAt, setSendAt] = useState('');
    const [error, setError] = useState<string | undefined>();

    return (
        <>
            <ul className="divide-border divide-y">
                {messages.map((message) => (
                    <li key={message.id} className="flex flex-col gap-1 py-3 first:pt-0 last:pb-0">
                        <h3 className="font-medium break-words">{message.subject}</h3>
                        <p className="text-muted-foreground text-xs">
                            {[message.author, t('message.scheduledFor', { when: message.when })].filter(Boolean).join(' · ')}
                        </p>
                        <p className="text-sm break-words whitespace-pre-line">{message.body}</p>
                        <div className="text-muted-foreground flex gap-3 text-xs">
                            <button type="button" className="underline underline-offset-4" onClick={() => setCancelling(message)}>
                                {t('message.cancel')}
                                <span className="sr-only"> {message.subject}</span>
                            </button>
                        </div>
                    </li>
                ))}
            </ul>
            {cancelled.length > 0 && (
                <ul
                    className={classes('divide-border divide-y', messages.length > 0 && 'border-border mt-4 border-t pt-4')}
                    aria-label={t('message.cancelled')}
                >
                    {cancelled.map((message) => (
                        <li key={message.id} className="flex flex-col gap-1 py-3 first:pt-0 last:pb-0">
                            <h3 className="font-medium break-words">
                                {message.subject}{' '}
                                <span className="bg-muted text-muted-foreground rounded px-1.5 py-0.5 text-xs">{t('message.cancelled')}</span>
                            </h3>
                            <p className="text-muted-foreground text-xs">
                                {[
                                    message.author,
                                    t('message.cancelledOn', { when: message.cancelled }),
                                    cancelReasons[message.reason] ? t(cancelReasons[message.reason]) : null,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                            <p className="text-sm break-words whitespace-pre-line">{message.body}</p>
                            <div className="text-muted-foreground flex gap-3 text-xs">
                                {message.canResume && (
                                    <button
                                        type="button"
                                        className="underline underline-offset-4"
                                        onClick={() => {
                                            setSendAt('');
                                            setError(undefined);
                                            setPuttingBack(message);
                                        }}
                                    >
                                        {t('message.putBack')}
                                        <span className="sr-only"> {message.subject}</span>
                                    </button>
                                )}
                                <Link className="underline underline-offset-4" href={route('groups.messages.create', { group, copy: message.id })}>
                                    {t('message.copy')}
                                    <span className="sr-only"> {message.subject}</span>
                                </Link>
                                <button type="button" className="underline underline-offset-4" onClick={() => setClearing(message)}>
                                    {t('message.remove')}
                                    <span className="sr-only"> {message.subject}</span>
                                </button>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            <Dialog open={puttingBack !== null} onOpenChange={(open) => !open && setPuttingBack(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('message.putBackTitle')}</DialogTitle>
                        <DialogDescription>{puttingBack?.subject}</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="put-back-at">{t('message.putBackAt')}</Label>
                        <Input
                            id="put-back-at"
                            type="datetime-local"
                            required
                            min={putOff.from}
                            max={putOff.to}
                            aria-describedby="put-back-help"
                            className="max-w-xs"
                            value={sendAt}
                            onChange={(e) => setSendAt(e.target.value)}
                        />
                        <p id="put-back-help" className="text-muted-foreground text-xs">
                            {t('message.putBackHelp')}
                        </p>
                        {error && <p className="text-destructive text-sm">{error}</p>}
                    </div>
                    <DialogFooter className="gap-2 sm:gap-2">
                        <Button type="button" variant="outline" onClick={() => setPuttingBack(null)}>
                            {t('common.cancel')}
                        </Button>
                        <Button
                            type="button"
                            disabled={sendAt === ''}
                            onClick={() => {
                                if (puttingBack) {
                                    router.post(
                                        route('groups.messages.resume', [group, puttingBack.id]),
                                        { send_at: sendAt },
                                        {
                                            preserveScroll: true,
                                            onError: (errors) => setError(errors.send_at),
                                            onSuccess: () => setPuttingBack(null),
                                        },
                                    );
                                }
                            }}
                        >
                            {t('message.putBack')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
            <ConfirmDialog
                open={clearing !== null}
                title={t('message.removeTitle')}
                description={clearing ? t('message.clearWarning', { subject: clearing.subject }) : ''}
                confirmLabel={t('message.remove')}
                destructive
                onCancel={() => setClearing(null)}
                onConfirm={() => {
                    if (clearing) {
                        router.delete(route('groups.messages.destroy', [group, clearing.id]), { preserveScroll: true });
                    }
                    setClearing(null);
                }}
            />
            <ConfirmDialog
                open={cancelling !== null}
                title={t('message.cancelTitle')}
                description={cancelling ? t('message.cancelWarning', { subject: cancelling.subject }) : ''}
                confirmLabel={t('message.cancel')}
                destructive
                onCancel={() => setCancelling(null)}
                onConfirm={() => {
                    if (cancelling) {
                        router.delete(route('groups.messages.destroy', [group, cancelling.id]), { preserveScroll: true });
                    }
                    setCancelling(null);
                }}
            />
        </>
    );
}
