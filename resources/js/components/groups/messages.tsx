import { ConfirmDialog } from '@/components/confirm-dialog';
import { ReportDialog } from '@/components/groups/report-dialog';
import { t } from '@/lib/i18n';
import { router } from '@inertiajs/react';
import { useState } from 'react';

export interface Message {
    id: number;
    subject: string;
    body: string;
    author: string | null;
    made: string;
    delivery: { sent: number; waiting: number } | null;
    canRemove: boolean;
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
                        <h3 className="font-medium break-words">{message.subject}</h3>
                        <p className="text-muted-foreground text-xs">{[message.author, message.made].filter(Boolean).join(' · ')}</p>
                        <p className="text-sm break-words whitespace-pre-line">{message.body}</p>
                        {message.delivery && <p className="text-muted-foreground text-xs">{t('message.delivery', message.delivery)}</p>}
                        {(message.canReport || message.canRemove) && (
                            <div className="text-muted-foreground flex gap-3 text-xs">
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

/** What leaders have put off to a later time: shown to them only, each with a way to cancel it. */
export function ScheduledList({ group, messages }: { group: string; messages: ScheduledMessage[] }) {
    const [cancelling, setCancelling] = useState<ScheduledMessage | null>(null);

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
