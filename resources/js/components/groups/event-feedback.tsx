import { ConfirmDialog } from '@/components/confirm-dialog';
import { ReportDialog } from '@/components/groups/report-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { t } from '@/lib/i18n';
import { router, useForm } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

interface Entry {
    uuid: string;
    name: string | null;
    rating: number | null;
    comment: string | null;
    own: boolean;
}

export interface FeedbackData {
    canGive: boolean;
    until: string;
    mine: { rating: number | null; comment: string; anonymous: boolean } | null;
    removed: boolean;
    received: { count: number; average: number | null; entries: Entry[] } | null;
}

function Write({ at, feedback }: { at: string[]; feedback: FeedbackData }) {
    const form = useForm<{ rating: number | null; comment: string; anonymous: boolean }>(
        feedback.mine ?? { rating: null, comment: '', anonymous: false },
    );

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('groups.events.feedback.store', at), { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="border-sidebar-border/70 flex flex-col gap-3 rounded-lg border p-4">
            <p className="text-muted-foreground text-sm">{t('feedback.intro', { date: feedback.until })}</p>
            <fieldset className="flex flex-col gap-2">
                <legend className="mb-2 text-sm font-medium">{t('feedback.rating')}</legend>
                <div className="flex flex-wrap gap-4">
                    {[1, 2, 3, 4, 5].map((n) => (
                        <label key={n} className="flex items-center gap-1 text-sm">
                            <input type="radio" name="rating" checked={form.data.rating === n} onChange={() => form.setData('rating', n)} />
                            {n}
                        </label>
                    ))}
                </div>
                <p className="text-muted-foreground text-xs">{t('feedback.scale')}</p>
                <InputError message={form.errors.rating} />
            </fieldset>
            <div className="grid gap-2">
                <Label htmlFor="feedback-comment">{t('feedback.comment')}</Label>
                <Textarea
                    id="feedback-comment"
                    rows={4}
                    maxLength={2000}
                    value={form.data.comment}
                    onChange={(e) => form.setData('comment', e.target.value)}
                />
                <InputError message={form.errors.comment} />
            </div>
            <label className="flex items-start gap-2 text-sm">
                <Checkbox checked={form.data.anonymous} onCheckedChange={(on) => form.setData('anonymous', on === true)} />
                <span className="leading-snug">{t('feedback.anonymous')}</span>
            </label>
            <p className="text-muted-foreground text-xs">{t('feedback.whoSees')}</p>
            <div className="flex flex-wrap gap-2">
                <Button type="submit" size="sm" disabled={form.processing}>
                    {t(feedback.mine ? 'feedback.change' : 'feedback.send')}
                </Button>
                {feedback.mine && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            router.delete(route('groups.events.feedback.destroy', at), {
                                preserveScroll: true,
                                onSuccess: () => form.setData({ rating: null, comment: '', anonymous: false }),
                            })
                        }
                    >
                        {t('feedback.withdraw')}
                    </Button>
                )}
            </div>
        </form>
    );
}

/** Writing feedback, for those who were there; reading it, for those who run the event. */
export function EventFeedback({ at, feedback, categories }: { at: string[]; feedback: FeedbackData; categories: Record<string, string> }) {
    const [reporting, setReporting] = useState<Entry | null>(null);
    const [removing, setRemoving] = useState<Entry | null>(null);
    const received = feedback.received;

    return (
        <section className="flex flex-col gap-2">
            <h2 className="text-lg font-medium">{t('feedback.heading')}</h2>
            {feedback.removed && <p className="text-muted-foreground text-sm">{t('feedback.wasRemoved')}</p>}
            {feedback.canGive && <Write at={at} feedback={feedback} />}
            {received && (
                <>
                    <p className="text-sm">
                        {received.count === 0
                            ? t('feedback.none')
                            : t(received.average === null ? 'feedback.count' : 'feedback.countAverage', {
                                  count: received.count,
                                  average: received.average ?? '',
                              })}
                    </p>
                    <ul className="flex flex-col gap-2">
                        {received.entries.map((entry) => (
                            <li key={entry.uuid} className="border-sidebar-border/70 flex flex-col gap-1 rounded-lg border p-3 text-sm">
                                <p className="text-muted-foreground text-xs">
                                    {[entry.name ?? t('feedback.noName'), entry.rating === null ? null : t('feedback.of5', { rating: entry.rating })]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </p>
                                {entry.comment && <p className="break-words whitespace-pre-line">{entry.comment}</p>}
                                <div className="text-muted-foreground flex gap-3 text-xs">
                                    {!entry.own && (
                                        <button type="button" className="underline underline-offset-4" onClick={() => setReporting(entry)}>
                                            {t('group.report')}
                                        </button>
                                    )}
                                    <button type="button" className="underline underline-offset-4" onClick={() => setRemoving(entry)}>
                                        {t('common.remove')}
                                    </button>
                                </div>
                            </li>
                        ))}
                    </ul>
                </>
            )}
            {reporting && (
                <ReportDialog
                    title={t('feedback.report')}
                    action={route('groups.events.feedback.report', [...at, reporting.uuid])}
                    categories={categories}
                    hides
                    onClose={() => setReporting(null)}
                />
            )}
            <ConfirmDialog
                open={removing !== null}
                title={t('feedback.removeTitle')}
                description={t('feedback.removeWarning')}
                confirmLabel={t('common.remove')}
                destructive
                onCancel={() => setRemoving(null)}
                onConfirm={() => {
                    if (removing) {
                        router.delete(route('groups.events.feedback.remove', [...at, removing.uuid]), { preserveScroll: true });
                    }
                    setRemoving(null);
                }}
            />
        </section>
    );
}
