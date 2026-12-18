import { type TextNode } from '@/blocks/rich-text';
import { Acceptance } from '@/components/groups/acceptance';
import { type Question } from '@/components/groups/event-questions';
import { GroupPicture } from '@/components/groups/group-picture';
import { GroupText } from '@/components/groups/group-text';
import { JoinLayout } from '@/components/groups/join-layout';
import { type Picture } from '@/components/groups/types';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { t } from '@/lib/i18n';
import { Link, router, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface ApplyProps {
    slug: string;
    needsTerms: boolean;
    group: { name: string; city: string | null; picture: Picture | null; rules: TextNode[]; hasRules: boolean };
    questions: Question[];
    /** The request this person has waiting, or null where they have not asked. */
    application: { sentAt: string; answers: Record<string, string>; note: string | null; rulesAgreed: boolean } | null;
    /** The last request of this person that was declined. */
    declined: { at: string; message: string | null } | null;
}

const day = (iso: string) => new Date(iso).toLocaleDateString('en-US', { dateStyle: 'long', timeZone: 'America/Los_Angeles' });

/** Asking to join a group that takes requests: its rules and questions, an optional note, and the request that waits. */
export default function Apply({ slug, needsTerms, group, questions, application, declined }: ApplyProps) {
    const form = useForm({
        answers: Object.fromEntries(questions.map((question) => [question.id ?? '', application?.answers[question.id ?? ''] ?? ''])) as Record<
            string,
            string
        >,
        note: application?.note ?? '',
        rules_agreed: application?.rulesAgreed ?? false,
        adult: false,
        terms: false,
    });
    const errors = form.errors as Record<string, string | undefined>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (application) {
            form.put(route('groups.apply.update', slug), { preserveScroll: true });
        } else {
            form.post(route('groups.apply.store', slug));
        }
    };

    const setAnswer = (id: string, value: string) => form.setData('answers', { ...form.data.answers, [id]: value });

    return (
        <JoinLayout title={t('apply.title', { group: group.name })} description={group.city ?? ''}>
            <div className="flex flex-col gap-3">
                <GroupPicture picture={group.picture} sizes="384px" className="rounded-md" />
                {group.rules.length > 0 && (
                    <div className="bg-muted rounded-lg p-3">
                        <h2 className="mb-2 text-sm font-medium">{t('group.rules')}</h2>
                        <GroupText nodes={group.rules} />
                    </div>
                )}
            </div>

            {application ? (
                <p className="text-center text-sm">{t('apply.sentOn', { date: day(application.sentAt) })}</p>
            ) : (
                <>
                    {declined && (
                        <div role="status" className="bg-muted rounded-lg p-3 text-sm">
                            <p>{t('apply.declined', { date: day(declined.at) })}</p>
                            {declined.message && <p className="mt-2">{t('apply.declinedMessage', { message: declined.message })}</p>}
                        </div>
                    )}
                    <p className="text-muted-foreground text-center text-sm">{t('apply.note')}</p>
                </>
            )}

            <form onSubmit={submit} className="grid gap-4">
                {questions.map((question, index) => {
                    const id = question.id ?? String(index);
                    return (
                        <div key={id} className="grid gap-2">
                            <Label htmlFor={`answer-${id}`}>
                                {question.label}
                                {!question.required && <span className="text-muted-foreground font-normal"> {t('apply.optional')}</span>}
                            </Label>
                            {question.kind === 'choice' ? (
                                <select
                                    id={`answer-${id}`}
                                    value={form.data.answers[id] ?? ''}
                                    onChange={(chosen) => setAnswer(id, chosen.target.value)}
                                    className="border-input bg-card h-9 rounded-md border px-3 text-sm"
                                >
                                    <option value="">{t('apply.chooseOne')}</option>
                                    {question.options.map((option) => (
                                        <option key={option} value={option}>
                                            {option}
                                        </option>
                                    ))}
                                </select>
                            ) : (
                                <Input
                                    id={`answer-${id}`}
                                    value={form.data.answers[id] ?? ''}
                                    maxLength={500}
                                    onChange={(typed) => setAnswer(id, typed.target.value)}
                                />
                            )}
                            <InputError message={errors[`answers.${id}`]} />
                        </div>
                    );
                })}

                <div className="grid gap-2">
                    <Label htmlFor="apply-note">{t('apply.noteLabel')}</Label>
                    <Textarea
                        id="apply-note"
                        rows={3}
                        maxLength={500}
                        value={form.data.note}
                        onChange={(typed) => form.setData('note', typed.target.value)}
                    />
                    <p className="text-muted-foreground text-xs">{t('apply.noteHelp')}</p>
                    <InputError message={errors.note} />
                </div>

                {group.hasRules && (
                    <div className="grid gap-1">
                        <div className="flex items-start gap-2 text-sm">
                            <Checkbox
                                id="apply-rules"
                                checked={form.data.rules_agreed}
                                onCheckedChange={(on) => form.setData('rules_agreed', on === true)}
                                className="mt-0.5"
                            />
                            <label htmlFor="apply-rules">{t('apply.rulesTick')}</label>
                        </div>
                        <InputError message={errors.rules_agreed} />
                    </div>
                )}

                {needsTerms && (
                    <Acceptance
                        adult={form.data.adult}
                        terms={form.data.terms}
                        onChange={(key, value) => form.setData((data) => ({ ...data, [key]: value }))}
                        errors={errors}
                        hasRules={false}
                    />
                )}

                <Button type="submit" disabled={form.processing}>
                    {t(application ? 'apply.change' : 'apply.send')}
                </Button>
                {application && (
                    <Button
                        type="button"
                        variant="outline"
                        disabled={form.processing}
                        onClick={() => router.delete(route('groups.apply.destroy', slug))}
                    >
                        {t('apply.withdraw')}
                    </Button>
                )}
                <p className="text-center text-sm">
                    <Link href={route('groups.show', slug)}>{t('common.cancel')}</Link>
                </p>
            </form>
        </JoinLayout>
    );
}
