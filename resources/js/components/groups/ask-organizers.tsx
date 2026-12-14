import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { Link, useForm } from '@inertiajs/react';

export interface Contact {
    sent: { id: number; body: string; reply: string | null }[];
    needsTerms: boolean;
}

/** "Contact the organizer", for a signed-in person who is not in the group. */
export function AskOrganizers({ group, event, contact }: { group: string; event?: string; contact: Contact }) {
    const form = useForm({ body: '', event: event ?? null });

    return (
        <>
            <div className="section-heading" style={{ marginTop: '28px' }}>
                <h2>{t('ask.title')}</h2>
            </div>
            <div className="card" style={{ maxWidth: '720px' }}>
                {contact.sent.map((question) => (
                    <div key={question.id} className="mb-4 text-sm">
                        <p className="card-note">{t('ask.youAsked')}</p>
                        <p className="whitespace-pre-line">{question.body}</p>
                        <p className="card-note mt-2">{t(question.reply ? 'ask.theyWrote' : 'ask.waiting')}</p>
                        {question.reply && <p className="whitespace-pre-line">{question.reply}</p>}
                    </div>
                ))}
                {contact.needsTerms ? (
                    <p className="text-sm">
                        <Link href={route('groups.accept')}>{t('ask.terms')}</Link>
                    </p>
                ) : (
                    <form
                        onSubmit={(submitted) => {
                            submitted.preventDefault();
                            form.post(route('groups.questions.store', group), { preserveScroll: true, onSuccess: () => form.reset('body') });
                        }}
                        className="flex flex-col gap-2"
                    >
                        <label htmlFor="ask-body" className="text-sm">
                            {t('ask.label')}
                        </label>
                        <textarea
                            id="ask-body"
                            rows={4}
                            maxLength={1000}
                            required
                            value={form.data.body}
                            onChange={(typed) => form.setData('body', typed.target.value)}
                            className="border-input bg-background rounded-md border px-3 py-2 text-sm"
                        />
                        <InputError message={form.errors.body} />
                        <p className="card-note">{t('ask.note')}</p>
                        <div>
                            <Button type="submit" size="sm" disabled={form.processing}>
                                {t('ask.send')}
                            </Button>
                        </div>
                    </form>
                )}
            </div>
        </>
    );
}
